<?php

namespace App\Services;

use App\Models\ClientHandoverNote;
use App\Models\ClientProject;
use App\Models\ClientRequirement;
use App\Models\Proposal;
use App\Models\ServicePackage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ClientHandoverNoteService
{
    private const SAFE_PASSWORD_NOTE = 'Password has been shared separately for security reasons. Please change your password after first login.';

    public function generateHandoverNo(): string
    {
        $prefix = 'HND-'.now()->format('Ym');
        $latest = ClientHandoverNote::withoutTenant()
            ->withTrashed()
            ->where('handover_no', 'like', $prefix.'-%')
            ->lockForUpdate()
            ->orderByDesc('handover_no')
            ->value('handover_no');

        $next = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches)) {
            $next = ((int) $matches[1]) + 1;
        }

        return $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createHandoverNote(array $data): ClientHandoverNote
    {
        return DB::transaction(function () use ($data): ClientHandoverNote {
            $payload = $this->prepareHandoverData($data);
            $note = ClientHandoverNote::create([
                ...$payload,
                'handover_no' => $this->generateHandoverNo(),
                'status' => data_get($payload, 'status') ?: 'draft',
                'public_token' => data_get($payload, 'is_public_enabled') ? $this->generatePublicToken() : null,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData(new ClientHandoverNote(), (string) (data_get($payload, 'status') ?: 'draft')),
            ]);

            app(ActivityLogger::class)->log('create', 'client_handover_notes', 'Created handover note '.$note->handover_no.'.', $note, null, $note->getAttributes());

            return $note->fresh();
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateHandoverNote(ClientHandoverNote $note, array $data): ClientHandoverNote
    {
        return DB::transaction(function () use ($note, $data): ClientHandoverNote {
            $oldValues = $note->getAttributes();
            $payload = $this->prepareHandoverData($data, $note);
            $publicEnabled = (bool) data_get($payload, 'is_public_enabled');

            $note->update([
                ...$payload,
                'public_token' => $publicEnabled ? ($note->public_token ?: $this->generatePublicToken()) : null,
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData($note, (string) (data_get($payload, 'status') ?: $note->status)),
            ]);

            app(ActivityLogger::class)->log('update', 'client_handover_notes', 'Updated handover note '.$note->handover_no.'.', $note, $oldValues, $note->fresh()->getAttributes());

            return $note->fresh();
        });
    }

    public function duplicateHandoverNote(ClientHandoverNote $note): ClientHandoverNote
    {
        return DB::transaction(function () use ($note): ClientHandoverNote {
            $copy = $note->replicate([
                'handover_no',
                'status',
                'delivered_at',
                'accepted_at',
                'public_token',
                'is_public_enabled',
                'created_by',
                'updated_by',
            ]);

            $copy->handover_no = $this->generateHandoverNo();
            $copy->project_title = Str::limit($note->project_title.' Copy', 255, '');
            $copy->status = 'draft';
            $copy->delivered_at = null;
            $copy->accepted_at = null;
            $copy->is_public_enabled = false;
            $copy->public_token = null;
            $copy->created_by = Auth::id();
            $copy->updated_by = Auth::id();
            $copy->save();

            app(ActivityLogger::class)->log('duplicate', 'client_handover_notes', 'Duplicated handover note '.$note->handover_no.' as '.$copy->handover_no.'.', $copy, $note->getAttributes(), $copy->getAttributes());

            return $copy->fresh();
        });
    }

    public function createFromProject(ClientProject $project): ClientHandoverNote
    {
        $project->loadMissing(['proposal', 'clientRequirement', 'servicePackage', 'tenant']);

        return $this->newNote($this->dataFromProject($project));
    }

    public function createFromProposal(Proposal $proposal): ClientHandoverNote
    {
        $proposal->loadMissing(['items.package', 'lead.package', 'tenant']);
        $package = $proposal->items->first(fn ($item) => $item->package)?->package ?: $proposal->lead?->package;

        return $this->newNote([
            'proposal_id' => $proposal->id,
            'tenant_id' => $proposal->tenant_id,
            'service_package_id' => $package?->id,
            'client_name' => $proposal->client_name,
            'client_business_name' => $proposal->client_business_name ?: $proposal->tenant?->name,
            'client_phone' => $proposal->client_phone ?: ($proposal->lead?->phone ?: $proposal->tenant?->client_phone),
            'client_email' => $proposal->client_email ?: ($proposal->lead?->email ?: $proposal->tenant?->client_email),
            'project_title' => $proposal->title ?: 'Project for '.$proposal->client_name,
            'project_type' => $proposal->project_type,
            'support_period' => $proposal->support_terms ? null : $package?->support_period,
            'maintenance_terms' => $proposal->support_terms ?: $this->prepareDefaultInstructions()['maintenance_terms'],
            'payment_summary' => implode("\n", array_filter([
                'Proposal: '.$proposal->proposal_no,
                'Total amount: '.$this->formatMoney((float) $proposal->total_amount, $proposal->currency ?: 'INR'),
                $proposal->advance_amount !== null ? 'Advance paid/required: '.$this->formatMoney((float) $proposal->advance_amount, $proposal->currency ?: 'INR') : null,
                'Due amount: '.$this->formatMoney((float) $proposal->due_amount, $proposal->currency ?: 'INR'),
                $proposal->payment_terms ? 'Payment terms: '.$proposal->payment_terms : null,
            ])),
            'delivered_features' => $this->featuresFromProposal($proposal),
        ]);
    }

    public function createFromRequirement(ClientRequirement $requirement): ClientHandoverNote
    {
        $requirement->loadMissing(['proposal', 'servicePackage', 'tenant']);

        return $this->newNote([
            'proposal_id' => $requirement->proposal_id,
            'client_requirement_id' => $requirement->id,
            'service_package_id' => $requirement->service_package_id,
            'tenant_id' => $requirement->tenant_id,
            'client_name' => $requirement->client_name,
            'client_business_name' => $requirement->business_name ?: $requirement->client_business_name,
            'client_phone' => $requirement->client_phone ?: $requirement->business_phone,
            'client_email' => $requirement->client_email ?: $requirement->business_email,
            'project_title' => ($requirement->project_type ?: 'Project').' for '.$requirement->client_name,
            'project_type' => $requirement->project_type,
            'domain_name' => $requirement->domain_name,
            'hosting_provider' => $requirement->hosting_provider,
            'delivered_pages' => $this->normalizeList($requirement->required_pages ?: $this->defaultDeliveredPages()),
            'delivered_features' => $this->featuresFromRequirement($requirement),
        ]);
    }

    public function createFromServicePackage(ServicePackage $package): ClientHandoverNote
    {
        return $this->newNote([
            'service_package_id' => $package->id,
            'project_type' => ServicePackage::label($package->type),
            'support_period' => $package->support_period,
            'maintenance_plan' => $package->name,
            'delivered_features' => $this->featuresFromPackage($package),
        ]);
    }

    public function markStatus(ClientHandoverNote $note, string $status): ClientHandoverNote
    {
        if (! in_array($status, ClientHandoverNote::STATUSES, true)) {
            throw new InvalidArgumentException('Invalid handover status.');
        }

        return DB::transaction(function () use ($note, $status): ClientHandoverNote {
            $oldValues = $note->getAttributes();
            $note->update([
                'status' => $status,
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData($note, $status),
            ]);

            app(ActivityLogger::class)->log('status', 'client_handover_notes', 'Marked handover note '.$note->handover_no.' as '.ClientHandoverNote::label($status).'.', $note, $oldValues, $note->fresh()->getAttributes());

            if (in_array($status, ['delivered', 'accepted'], true)) {
                app(AdminNotificationService::class)->notifyAllAdmins(
                    'Handover '.ClientHandoverNote::label($status),
                    ($note->handover_no ?: 'Handover note').' for '.$note->client_name.' was marked '.ClientHandoverNote::label($status).'.',
                    $status === 'accepted' ? 'success' : 'info',
                    'client_handover_notes',
                    route('admin.client-handover-notes.show', $note, false),
                    ['handover_no' => $note->handover_no, 'client_name' => $note->client_name, 'status' => $status],
                );
            }

            return $note->fresh();
        });
    }

    /**
     * @return array{login_instructions: string, content_update_instructions: string, backup_instructions: string, maintenance_terms: string}
     */
    public function prepareDefaultInstructions(): array
    {
        return [
            'login_instructions' => implode("\n", [
                'Open the admin URL.',
                'Login using the admin email/username provided.',
                'Change your password after first login.',
                'Do not share your login details publicly.',
            ]),
            'content_update_instructions' => implode("\n", [
                'Use admin panel to update pages, services, gallery, FAQ, testimonials, menu, footer, and contact information.',
                'Take backup before major changes.',
            ]),
            'backup_instructions' => implode("\n", [
                'Take backup before editing important content.',
                'Store backup safely.',
                'Do not share backup publicly.',
            ]),
            'maintenance_terms' => implode("\n", [
                'Minor bug fixing is included during support period.',
                'New features/design changes may be charged separately.',
                'Domain, hosting, SMS, email, payment gateway, and third-party charges are separate unless mentioned.',
            ]),
        ];
    }

    public function prepareDefaultSecurityNotes(): string
    {
        return implode("\n", [
            'Change password after first login.',
            'Do not share admin password with unknown people.',
            'Use strong password.',
            'Keep domain/hosting login secure.',
            'Contact developer before deleting important content.',
            'Take backup before major changes.',
        ]);
    }

    /**
     * @return array<int, string>
     */
    public function prepareDefaultClientResponsibilities(): array
    {
        return [
            'Keep login details safe',
            'Do not share admin access publicly',
            'Provide content updates on time',
            'Renew domain/hosting before expiry',
            'Report issues early',
            'Take backup before major changes',
        ];
    }

    /**
     * @return array<string, int>
     */
    public function getHandoverStats(): array
    {
        return [
            'draft' => ClientHandoverNote::query()->where('status', 'draft')->count(),
            'ready' => ClientHandoverNote::query()->where('status', 'ready')->count(),
            'delivered' => ClientHandoverNote::query()->where('status', 'delivered')->count(),
            'accepted' => ClientHandoverNote::query()->where('status', 'accepted')->count(),
        ];
    }

    public function generatePublicToken(): string
    {
        do {
            $token = Str::random(48);
        } while (ClientHandoverNote::withoutTenant()->where('public_token', $token)->exists());

        return $token;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function newNote(array $data): ClientHandoverNote
    {
        return new ClientHandoverNote($this->prepareHandoverData([
            ...$this->blankDefaults(),
            ...$data,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function dataFromProject(ClientProject $project): array
    {
        return [
            'client_project_id' => $project->id,
            'proposal_id' => $project->proposal_id,
            'client_requirement_id' => $project->client_requirement_id,
            'service_package_id' => $project->service_package_id,
            'tenant_id' => $project->tenant_id,
            'client_name' => $project->client_name,
            'client_business_name' => $project->client_business_name ?: $project->tenant?->name,
            'client_phone' => $project->client_phone ?: $project->tenant?->client_phone,
            'client_email' => $project->client_email ?: $project->tenant?->client_email,
            'project_title' => $project->project_title,
            'project_type' => $project->project_type,
            'website_url' => $project->final_url ?: $project->demo_url,
            'demo_url' => $project->demo_url,
            'final_url' => $project->final_url,
            'admin_url' => $project->admin_url,
            'domain_name' => $project->domain_name,
            'hosting_provider' => $project->hosting_provider,
            'support_start_date' => $project->maintenance_start_date,
            'support_end_date' => $project->maintenance_end_date,
            'support_period' => $this->supportPeriodFromProject($project),
            'maintenance_plan' => $project->package_name ?: $project->servicePackage?->name,
            'payment_summary' => $this->paymentSummaryFromProject($project),
            'delivered_features' => $this->featuresFromProject($project),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepareHandoverData(array $data, ?ClientHandoverNote $note = null): array
    {
        $defaults = $this->blankDefaults();
        $data = [...$defaults, ...$data];

        $data['password_sent_separately'] = (bool) data_get($data, 'password_sent_separately', true);
        $data['is_public_enabled'] = (bool) data_get($data, 'is_public_enabled', false);
        $data['password_note'] = $this->safePasswordNote(data_get($data, 'password_note'));
        $data['delivered_features'] = $this->normalizeFeatures(data_get($data, 'delivered_features'));
        $data['delivered_pages'] = $this->normalizeList(data_get($data, 'delivered_pages')) ?: $this->defaultDeliveredPages();
        $data['pending_items'] = $this->normalizeList(data_get($data, 'pending_items'));
        $data['client_responsibilities'] = $this->normalizeList(data_get($data, 'client_responsibilities')) ?: $this->prepareDefaultClientResponsibilities();
        $data['status'] = in_array(data_get($data, 'status'), ClientHandoverNote::STATUSES, true)
            ? (string) data_get($data, 'status')
            : ($note?->status ?: 'draft');

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function blankDefaults(): array
    {
        $instructions = $this->prepareDefaultInstructions();

        return [
            'client_name' => '',
            'project_title' => '',
            'password_sent_separately' => true,
            'password_note' => self::SAFE_PASSWORD_NOTE,
            'delivered_features' => $this->defaultDeliveredFeatures(),
            'delivered_pages' => $this->defaultDeliveredPages(),
            'login_instructions' => $instructions['login_instructions'],
            'content_update_instructions' => $instructions['content_update_instructions'],
            'backup_instructions' => $instructions['backup_instructions'],
            'maintenance_terms' => $instructions['maintenance_terms'],
            'client_responsibilities' => $this->prepareDefaultClientResponsibilities(),
            'security_notes' => $this->prepareDefaultSecurityNotes(),
            'status' => 'draft',
            'is_public_enabled' => false,
        ];
    }

    /**
     * @return array<int, array{name: string, note: string|null}>
     */
    private function defaultDeliveredFeatures(): array
    {
        return collect([
            'Dynamic website pages',
            'Admin dashboard',
            'Website settings',
            'Menu/footer management',
            'Media library',
            'Contact form',
            'Lead management',
            'SEO setup',
            'Backup/export',
            'Legal pages',
            'Redirect manager',
            'QA checklist completed',
        ])->map(fn (string $name) => ['name' => $name, 'note' => null])->all();
    }

    /**
     * @return array<int, string>
     */
    private function defaultDeliveredPages(): array
    {
        return ['Home', 'About', 'Services', 'Gallery', 'Blog', 'Contact', 'Privacy Policy', 'Terms & Conditions'];
    }

    private function safePasswordNote(mixed $value): string
    {
        $note = trim(strip_tags((string) ($value ?: self::SAFE_PASSWORD_NOTE)));

        if ($note === '' || preg_match('/(?:password|pass|pwd)\s*[:=]\s*\S+/i', $note) || (str_word_count($note) <= 1 && preg_match('/(?=.*[A-Za-z])(?=.*\d).{6,}/', $note))) {
            return self::SAFE_PASSWORD_NOTE;
        }

        return Str::limit($note, 1000, '');
    }

    /**
     * @return array<int, array{name: string, note: string|null}>
     */
    private function normalizeFeatures(mixed $features): array
    {
        if (! is_array($features)) {
            return [];
        }

        return collect($features)
            ->map(function ($feature): ?array {
                if (is_array($feature)) {
                    $name = trim(strip_tags((string) data_get($feature, 'name')));
                    $note = trim(strip_tags((string) data_get($feature, 'note')));
                } else {
                    $name = trim(strip_tags((string) $feature));
                    $note = '';
                }

                if ($name === '' && $note === '') {
                    return null;
                }

                return ['name' => $name ?: 'Feature', 'note' => $note ?: null];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function normalizeList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return collect($items)
            ->map(fn ($item) => trim(strip_tags(is_array($item) ? (string) data_get($item, 'name') : (string) $item)))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{name: string, note: string|null}>
     */
    private function featuresFromProject(ClientProject $project): array
    {
        $tasks = $project->exists
            ? $project->tasks()->where('status', 'completed')->orderBy('sort_order')->pluck('title')->all()
            : [];

        if ($tasks === []) {
            return $this->defaultDeliveredFeatures();
        }

        return collect($tasks)->map(fn (string $title) => ['name' => $title, 'note' => 'Completed'])->values()->all();
    }

    /**
     * @return array<int, array{name: string, note: string|null}>
     */
    private function featuresFromProposal(Proposal $proposal): array
    {
        $features = $proposal->items
            ->flatMap(fn ($item) => $item->features ?: [$item->title])
            ->filter()
            ->values()
            ->all();

        return $features === [] ? $this->defaultDeliveredFeatures() : collect($features)->map(fn ($feature) => ['name' => (string) $feature, 'note' => null])->all();
    }

    /**
     * @return array<int, array{name: string, note: string|null}>
     */
    private function featuresFromRequirement(ClientRequirement $requirement): array
    {
        $features = collect($requirement->special_features ?: [])
            ->merge($requirement->services_list ?: [])
            ->filter()
            ->values()
            ->all();

        return $features === [] ? $this->defaultDeliveredFeatures() : collect($features)->map(fn ($feature) => ['name' => (string) $feature, 'note' => null])->all();
    }

    /**
     * @return array<int, array{name: string, note: string|null}>
     */
    private function featuresFromPackage(ServicePackage $package): array
    {
        $features = collect($package->deliverables ?: [])->merge($package->featureTexts())->filter()->values()->all();

        return $features === [] ? $this->defaultDeliveredFeatures() : collect($features)->map(fn ($feature) => ['name' => (string) $feature, 'note' => null])->all();
    }

    private function supportPeriodFromProject(ClientProject $project): ?string
    {
        if ($project->maintenance_start_date && $project->maintenance_end_date) {
            return $project->maintenance_start_date->format('d M Y').' to '.$project->maintenance_end_date->format('d M Y');
        }

        return $project->maintenance_start_date ? 'From '.$project->maintenance_start_date->format('d M Y') : null;
    }

    private function paymentSummaryFromProject(ClientProject $project): string
    {
        return implode("\n", array_filter([
            $project->total_amount !== null ? 'Total amount: '.$this->formatMoney((float) $project->total_amount) : null,
            $project->advance_amount !== null ? 'Advance amount: '.$this->formatMoney((float) $project->advance_amount) : null,
            $project->paid_amount !== null ? 'Paid amount: '.$this->formatMoney((float) $project->paid_amount) : null,
            $project->due_amount !== null ? 'Due amount: '.$this->formatMoney((float) $project->due_amount) : null,
            'Payment status: '.ClientProject::label($project->payment_status),
        ]));
    }

    private function formatMoney(float $value, string $currency = 'INR'): string
    {
        return $currency.' '.number_format($value, 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusTimestampData(ClientHandoverNote $note, string $status): array
    {
        return match ($status) {
            'delivered' => ['delivered_at' => $note->delivered_at ?: now()],
            'accepted' => [
                'delivered_at' => $note->delivered_at ?: now(),
                'accepted_at' => $note->accepted_at ?: now(),
            ],
            default => [],
        };
    }
}
