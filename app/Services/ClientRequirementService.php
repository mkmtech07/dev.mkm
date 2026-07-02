<?php

namespace App\Services;

use App\Models\ClientRequirement;
use App\Models\ClientRequirementFile;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\ServicePackage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ClientRequirementService
{
    public function generateRequirementNo(): string
    {
        $prefix = 'REQ-'.now()->format('Ym');
        $latest = ClientRequirement::withoutTenant()
            ->withTrashed()
            ->where('requirement_no', 'like', $prefix.'-%')
            ->lockForUpdate()
            ->orderByDesc('requirement_no')
            ->value('requirement_no');

        $next = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches)) {
            $next = ((int) $matches[1]) + 1;
        }

        return $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function generatePublicToken(): string
    {
        do {
            $token = Str::random(48);
        } while (ClientRequirement::withoutTenant()->where('public_token', $token)->exists());

        return $token;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createRequirement(array $data): ClientRequirement
    {
        return DB::transaction(function () use ($data): ClientRequirement {
            $data = $this->prepareAdminData($data);
            $requirement = ClientRequirement::create([
                ...$data,
                'requirement_no' => $this->generateRequirementNo(),
                'public_token' => data_get($data, 'public_token') ?: $this->generatePublicToken(),
                'status' => data_get($data, 'status') ?: 'draft',
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData(new ClientRequirement(), (string) (data_get($data, 'status') ?: 'draft')),
            ]);

            app(ActivityLogger::class)->log(
                'create',
                'client_requirements',
                'Created requirement form '.$requirement->requirement_no.'.',
                $requirement,
                null,
                $requirement->getAttributes(),
            );

            return $requirement->fresh(['lead', 'proposal', 'servicePackage', 'tenant']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateRequirement(ClientRequirement $requirement, array $data): ClientRequirement
    {
        return DB::transaction(function () use ($requirement, $data): ClientRequirement {
            $oldValues = $requirement->getAttributes();
            $data = $this->prepareAdminData($data, $requirement);
            $status = (string) (data_get($data, 'status') ?: $requirement->status);

            $requirement->update([
                ...$data,
                'public_token' => data_get($data, 'public_token') ?: ($requirement->public_token ?: $this->generatePublicToken()),
                'status' => $status,
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData($requirement, $status),
            ]);

            app(ActivityLogger::class)->log(
                'update',
                'client_requirements',
                'Updated requirement form '.$requirement->requirement_no.'.',
                $requirement,
                $oldValues,
                $requirement->fresh()->getAttributes(),
            );

            return $requirement->fresh(['lead', 'proposal', 'servicePackage', 'tenant']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function submitPublicRequirement(ClientRequirement $requirement, array $data): ClientRequirement
    {
        return DB::transaction(function () use ($requirement, $data): ClientRequirement {
            $payload = collect($data)
                ->except(['logo', 'files', 'confirmation'])
                ->map(fn ($value) => is_array($value) && $value === [] ? null : $value)
                ->all();

            $requirement->update([
                ...$payload,
                'status' => 'submitted',
                'submitted_at' => now(),
                'updated_by' => Auth::id(),
            ]);

            $this->handleFileUploads($requirement, [
                'logo' => data_get($data, 'logo'),
                'attachment' => data_get($data, 'files', []),
            ], true);

            app(ActivityLogger::class)->log(
                'submitted',
                'client_requirements',
                'Client submitted requirement form '.$requirement->requirement_no.'.',
                $requirement,
                null,
                ['status' => 'submitted'],
            );

            app(AdminNotificationService::class)->notifyAllAdmins(
                'Requirement form submitted',
                ($requirement->requirement_no ?: 'Requirement form').' was submitted by '.$requirement->client_name.'.',
                'success',
                'client_requirements',
                route('admin.client-requirements.show', $requirement, false),
                [
                    'requirement_no' => $requirement->requirement_no,
                    'client_name' => $requirement->client_name,
                    'business_name' => $requirement->business_name,
                ],
            );

            return $requirement->fresh(['files']);
        });
    }

    /**
     * @param array<string, UploadedFile|array<int, UploadedFile>|null> $uploadsByType
     * @return array<int, ClientRequirementFile>
     */
    public function handleFileUploads(ClientRequirement $requirement, array $uploadsByType, bool $uploadedByClient = false): array
    {
        $storedFiles = [];

        foreach ($uploadsByType as $fileType => $uploads) {
            foreach (Arr::wrap($uploads) as $upload) {
                if (! $upload instanceof UploadedFile) {
                    continue;
                }

                $storedFiles[] = $this->storeFile($requirement, $upload, (string) $fileType, $uploadedByClient);
            }
        }

        if ($storedFiles !== []) {
            $this->syncUploadedFilesSummary($requirement);
        }

        return $storedFiles;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRequirementDataFromLead(Lead $lead): array
    {
        $lead->loadMissing(['package:id,name,type,price_label,timeline', 'service:id,title']);

        return [
            'lead_id' => $lead->id,
            'tenant_id' => $lead->tenant_id,
            'service_package_id' => $lead->package_id,
            'client_name' => $lead->name,
            'client_business_name' => $lead->company_name,
            'client_phone' => $lead->phone ?: $lead->whatsapp,
            'client_email' => $lead->email,
            'business_type' => $lead->source ? Lead::label($lead->source) : null,
            'project_type' => $lead->service?->title ?: ($lead->package?->type ? ServicePackage::label($lead->package->type) : null),
            'package_name' => $lead->package?->name,
            'project_budget' => $lead->budget,
            'expected_timeline' => $lead->package?->timeline,
            'business_name' => $lead->company_name,
            'business_phone' => $lead->phone,
            'business_email' => $lead->email,
            'business_whatsapp' => $lead->whatsapp,
            'additional_notes' => $lead->message,
            'status' => 'draft',
            'is_public_enabled' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getRequirementDataFromProposal(Proposal $proposal): array
    {
        $proposal->loadMissing(['items.package', 'lead.package', 'tenant']);
        $package = $proposal->items->first(fn ($item) => $item->package)?->package ?: $proposal->lead?->package;

        return [
            'lead_id' => $proposal->lead_id,
            'proposal_id' => $proposal->id,
            'tenant_id' => $proposal->tenant_id,
            'service_package_id' => $package?->id,
            'client_name' => $proposal->client_name,
            'client_business_name' => $proposal->client_business_name ?: $proposal->tenant?->name,
            'client_phone' => $proposal->client_phone ?: ($proposal->lead?->phone ?: $proposal->tenant?->client_phone),
            'client_email' => $proposal->client_email ?: ($proposal->lead?->email ?: $proposal->tenant?->client_email),
            'business_type' => $proposal->business_type,
            'project_type' => $proposal->project_type,
            'package_name' => $package?->name,
            'project_budget' => $proposal->currency.' '.number_format((float) $proposal->total_amount, 2),
            'expected_timeline' => $proposal->timeline ?: $package?->timeline,
            'business_name' => $proposal->client_business_name ?: $proposal->tenant?->name,
            'additional_notes' => $proposal->short_summary,
            'status' => 'draft',
            'is_public_enabled' => true,
        ];
    }

    public function markStatus(ClientRequirement $requirement, string $status): ClientRequirement
    {
        if (! in_array($status, ClientRequirement::STATUSES, true)) {
            throw new InvalidArgumentException('Invalid requirement status.');
        }

        $oldValues = $requirement->getAttributes();
        $requirement->update([
            'status' => $status,
            'updated_by' => Auth::id(),
            ...$this->statusTimestampData($requirement, $status),
        ]);

        app(ActivityLogger::class)->log(
            'status',
            'client_requirements',
            'Marked requirement form '.$requirement->requirement_no.' as '.ClientRequirement::label($status).'.',
            $requirement,
            $oldValues,
            $requirement->fresh()->getAttributes(),
        );

        if ($status === 'completed') {
            app(AdminNotificationService::class)->notifyAllAdmins(
                'Requirement completed',
                ($requirement->requirement_no ?: 'Requirement form').' for '.$requirement->client_name.' was marked completed.',
                'success',
                'client_requirements',
                route('admin.client-requirements.show', $requirement, false),
                ['requirement_no' => $requirement->requirement_no, 'client_name' => $requirement->client_name],
            );
        }

        return $requirement->fresh();
    }

    public function disablePublicLink(ClientRequirement $requirement): ClientRequirement
    {
        $oldValues = $requirement->getAttributes();
        $requirement->update([
            'is_public_enabled' => false,
            'updated_by' => Auth::id(),
        ]);

        app(ActivityLogger::class)->log(
            'public_link_disabled',
            'client_requirements',
            'Disabled public requirement link for '.$requirement->requirement_no.'.',
            $requirement,
            $oldValues,
            $requirement->fresh()->getAttributes(),
        );

        return $requirement->fresh();
    }

    public function enablePublicLink(ClientRequirement $requirement): ClientRequirement
    {
        $oldValues = $requirement->getAttributes();
        $requirement->update([
            'is_public_enabled' => true,
            'public_token' => $requirement->public_token ?: $this->generatePublicToken(),
            'updated_by' => Auth::id(),
        ]);

        app(ActivityLogger::class)->log(
            'public_link_enabled',
            'client_requirements',
            'Generated public requirement link for '.$requirement->requirement_no.'.',
            $requirement,
            $oldValues,
            $requirement->fresh()->getAttributes(),
        );

        return $requirement->fresh();
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepareAdminData(array $data, ?ClientRequirement $requirement = null): array
    {
        if (filled(data_get($data, 'service_package_id')) && blank(data_get($data, 'package_name'))) {
            $package = ServicePackage::query()->find((int) data_get($data, 'service_package_id'));
            if ($package) {
                $data['package_name'] = $package->name;
            }
        }

        if (! array_key_exists('is_public_enabled', $data)) {
            $data['is_public_enabled'] = $requirement?->is_public_enabled ?? true;
        }

        return $data;
    }

    private function storeFile(
        ClientRequirement $requirement,
        UploadedFile $file,
        string $fileType,
        bool $uploadedByClient,
    ): ClientRequirementFile {
        $extension = strtolower($file->getClientOriginalExtension());
        $fileName = Str::uuid().($extension !== '' ? ".{$extension}" : '');
        $directory = 'client-requirements/'.$requirement->id;
        $path = $file->storeAs($directory, $fileName, 'local');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The requirement file could not be stored.');
        }

        return $requirement->files()->create([
            'file_type' => $fileType,
            'original_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 255, ''),
            'file_path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by_client' => $uploadedByClient,
            'created_by' => Auth::id(),
        ]);
    }

    private function syncUploadedFilesSummary(ClientRequirement $requirement): void
    {
        $summary = $requirement->files()
            ->get()
            ->map(fn (ClientRequirementFile $file) => [
                'id' => $file->id,
                'type' => $file->file_type,
                'name' => $file->original_name,
                'size' => $file->size,
            ])
            ->values()
            ->all();

        $requirement->forceFill(['uploaded_files' => $summary])->saveQuietly();
    }

    /**
     * @return array<string, mixed>
     */
    private function statusTimestampData(ClientRequirement $requirement, string $status): array
    {
        return match ($status) {
            'submitted' => ['submitted_at' => $requirement->submitted_at ?: now()],
            'reviewed' => ['reviewed_at' => $requirement->reviewed_at ?: now()],
            'completed' => ['completed_at' => $requirement->completed_at ?: now()],
            default => [],
        };
    }
}
