<?php

namespace App\Services;

use App\Models\ClientProject;
use App\Models\ClientProjectNote;
use App\Models\ClientProjectTask;
use App\Models\ClientRequirement;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\ServicePackage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ClientProjectService
{
    public function generateProjectNo(): string
    {
        $prefix = 'PRJ-'.now()->format('Ym');
        $latest = ClientProject::withoutTenant()
            ->withTrashed()
            ->where('project_no', 'like', $prefix.'-%')
            ->lockForUpdate()
            ->orderByDesc('project_no')
            ->value('project_no');

        $next = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches)) {
            $next = ((int) $matches[1]) + 1;
        }

        return $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createProject(array $data): ClientProject
    {
        return DB::transaction(function () use ($data): ClientProject {
            $createDefaultTasks = (bool) data_get($data, 'create_default_tasks', true);
            $payload = $this->prepareProjectData(collect($data)->except('create_default_tasks')->all());

            $project = ClientProject::create([
                ...$payload,
                'project_no' => $this->generateProjectNo(),
                'current_stage' => data_get($payload, 'current_stage') ?: 'lead_received',
                'priority' => data_get($payload, 'priority') ?: 'medium',
                'payment_status' => data_get($payload, 'payment_status') ?: 'unpaid',
                'status' => data_get($payload, 'status') ?: 'active',
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData(new ClientProject(), (string) (data_get($payload, 'status') ?: 'active'), (string) (data_get($payload, 'current_stage') ?: 'lead_received')),
            ]);

            $project->stageLogs()->create([
                'from_stage' => null,
                'to_stage' => $project->current_stage,
                'note' => 'Project created.',
                'changed_by' => Auth::id(),
                'created_at' => now(),
            ]);

            if ($createDefaultTasks) {
                $this->createDefaultTasks($project);
            }

            app(ActivityLogger::class)->log('create', 'client_projects', 'Created project '.$project->project_no.'.', $project, null, $project->getAttributes());
            app(AdminNotificationService::class)->notifyAllAdmins(
                'Project created',
                ($project->project_no ?: 'Project').' was created for '.$project->client_name.'.',
                'info',
                'client_projects',
                route('admin.client-projects.show', $project, false),
                ['project_no' => $project->project_no, 'client_name' => $project->client_name],
            );

            return $project->fresh(['tasks', 'stageLogs']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateProject(ClientProject $project, array $data): ClientProject
    {
        return DB::transaction(function () use ($project, $data): ClientProject {
            $oldValues = $project->getAttributes();
            $payload = $this->prepareProjectData(collect($data)->except('create_default_tasks')->all(), $project);
            $newStage = (string) (data_get($payload, 'current_stage') ?: $project->current_stage);
            $stageChanged = $newStage !== $project->current_stage;

            $project->update([
                ...$payload,
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData($project, (string) (data_get($payload, 'status') ?: $project->status), $newStage),
            ]);

            if ($stageChanged) {
                $this->recordStageChange($project, (string) $oldValues['current_stage'], $newStage, 'Stage changed while editing project.');
            }

            app(ActivityLogger::class)->log('update', 'client_projects', 'Updated project '.$project->project_no.'.', $project, $oldValues, $project->fresh()->getAttributes());

            return $project->fresh(['tasks', 'stageLogs']);
        });
    }

    public function createFromLead(Lead $lead): ClientProject
    {
        return new ClientProject($this->dataFromLead($lead));
    }

    public function createFromProposal(Proposal $proposal): ClientProject
    {
        return new ClientProject($this->dataFromProposal($proposal));
    }

    public function createFromRequirement(ClientRequirement $requirement): ClientProject
    {
        return new ClientProject($this->dataFromRequirement($requirement));
    }

    public function changeStage(ClientProject $project, string $stage, ?string $note = null): ClientProject
    {
        if (! in_array($stage, ClientProject::STAGES, true)) {
            throw new InvalidArgumentException('Invalid project stage.');
        }

        return DB::transaction(function () use ($project, $stage, $note): ClientProject {
            $oldStage = $project->current_stage;
            $oldValues = $project->getAttributes();
            $project->update([
                'current_stage' => $stage,
                'status' => $stage === 'cancelled' ? 'cancelled' : ($stage === 'completed' ? 'completed' : $project->status),
                'updated_by' => Auth::id(),
                ...$this->statusTimestampData($project, $project->status, $stage),
            ]);

            $this->recordStageChange($project, $oldStage, $stage, $note);

            app(ActivityLogger::class)->log('stage_changed', 'client_projects', 'Changed project stage for '.$project->project_no.' to '.ClientProject::label($stage).'.', $project, $oldValues, $project->fresh()->getAttributes());

            if (in_array($stage, ['demo_sent', 'final_delivery'], true)) {
                app(AdminNotificationService::class)->notifyAllAdmins(
                    'Project stage updated',
                    ($project->project_no ?: 'Project').' moved to '.ClientProject::label($stage).'.',
                    $stage === 'final_delivery' ? 'success' : 'info',
                    'client_projects',
                    route('admin.client-projects.show', $project, false),
                    ['project_no' => $project->project_no, 'stage' => $stage],
                );
            }

            return $project->fresh(['stageLogs']);
        });
    }

    public function calculatePaymentStatus(?float $total, ?float $paid, ?string $fallback = null): string
    {
        $total = max(0, (float) ($total ?? 0));
        $paid = max(0, (float) ($paid ?? 0));

        if ($total > 0 && $paid >= $total) {
            return 'paid';
        }

        if ($paid > 0) {
            return $fallback === 'advance_paid' ? 'advance_paid' : 'partial_paid';
        }

        return $fallback && in_array($fallback, ClientProject::PAYMENT_STATUSES, true) ? $fallback : 'unpaid';
    }

    public function calculateDueAmount(?float $total, ?float $advance, ?float $paid): float
    {
        $total = max(0, (float) ($total ?? 0));
        $paidValue = max(0, (float) ($paid ?? 0));

        if ($paidValue <= 0) {
            $paidValue = max(0, (float) ($advance ?? 0));
        }

        return round(max(0, $total - $paidValue), 2);
    }

    public function createDefaultTasks(ClientProject $project): void
    {
        $tasks = [
            'Confirm proposal acceptance',
            'Receive advance payment',
            'Collect client requirements',
            'Collect logo/images/content',
            'Setup project/demo tenant',
            'Create website settings',
            'Setup menu/footer',
            'Build homepage',
            'Build required pages',
            'Upload services/products/gallery',
            'Setup contact form',
            'Setup SEO',
            'Test mobile responsiveness',
            'Send demo to client',
            'Collect client feedback',
            'Complete revisions',
            'Final testing',
            'Backup before delivery',
            'Collect final payment',
            'Final delivery',
            'Start maintenance if applicable',
        ];

        foreach ($tasks as $index => $title) {
            $project->tasks()->firstOrCreate(
                ['title' => $title],
                [
                    'status' => 'pending',
                    'sort_order' => $index,
                    'created_by' => Auth::id(),
                ],
            );
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function addTask(ClientProject $project, array $data): ClientProjectTask
    {
        $task = $project->tasks()->create([
            ...$data,
            'status' => data_get($data, 'status') ?: 'pending',
            'created_by' => Auth::id(),
            ...$this->taskCompletedData(data_get($data, 'status')),
        ]);

        app(ActivityLogger::class)->log('task_added', 'client_projects', 'Added task to project '.$project->project_no.'.', $project, null, $task->getAttributes());

        return $task;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateTaskStatus(ClientProjectTask $task, array $data): ClientProjectTask
    {
        $oldValues = $task->getAttributes();
        $task->update([
            ...$data,
            ...$this->taskCompletedData(data_get($data, 'status')),
        ]);

        if (($data['status'] ?? null) === 'completed') {
            app(ActivityLogger::class)->log('task_completed', 'client_projects', 'Completed project task '.$task->title.'.', $task->project, $oldValues, $task->fresh()->getAttributes());
        }

        return $task->fresh();
    }

    public function addNote(ClientProject $project, string $note, string $noteType = 'internal'): ClientProjectNote
    {
        if (! in_array($noteType, ClientProjectNote::TYPES, true)) {
            $noteType = 'internal';
        }

        $projectNote = $project->notes()->create([
            'note' => $note,
            'note_type' => $noteType,
            'created_by' => Auth::id(),
        ]);

        app(ActivityLogger::class)->log('note_added', 'client_projects', 'Added '.$noteType.' note to project '.$project->project_no.'.', $project, null, $projectNote->getAttributes());

        return $projectNote;
    }

    /**
     * @return array<string, mixed>
     */
    public function getProjectStats(): array
    {
        return [
            'active' => ClientProject::query()->where('status', 'active')->count(),
            'due_soon' => ClientProject::query()->where('status', 'active')->whereBetween('expected_delivery_date', [today(), today()->addDays(7)])->count(),
            'completed' => ClientProject::query()->where('status', 'completed')->count(),
            'pending_final_payment' => ClientProject::query()->where('due_amount', '>', 0)->whereIn('payment_status', ['advance_paid', 'partial_paid', 'unpaid'])->count(),
            'total_due' => (float) ClientProject::query()->where('due_amount', '>', 0)->sum('due_amount'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dataFromLead(Lead $lead): array
    {
        $lead->loadMissing(['package:id,name,type,price_label,timeline,starting_price', 'service:id,title']);

        return [
            'lead_id' => $lead->id,
            'tenant_id' => $lead->tenant_id,
            'service_package_id' => $lead->package_id,
            'client_name' => $lead->name,
            'client_business_name' => $lead->company_name,
            'client_phone' => $lead->phone ?: $lead->whatsapp,
            'client_email' => $lead->email,
            'project_title' => $lead->subject ?: 'Project for '.$lead->name,
            'project_type' => $lead->service?->title ?: ($lead->package?->type ? ServicePackage::label($lead->package->type) : null),
            'package_name' => $lead->package?->name,
            'project_summary' => $lead->message,
            'total_amount' => $lead->package?->starting_price,
            'current_stage' => 'lead_received',
            'priority' => $lead->priority ?: 'medium',
            'payment_status' => 'unpaid',
            'status' => 'active',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dataFromProposal(Proposal $proposal): array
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
            'project_title' => $proposal->title ?: 'Project for '.$proposal->client_name,
            'project_type' => $proposal->project_type,
            'package_name' => $package?->name,
            'project_summary' => $proposal->short_summary,
            'total_amount' => $proposal->total_amount,
            'advance_amount' => $proposal->advance_amount,
            'paid_amount' => $proposal->advance_amount,
            'expected_delivery_date' => $proposal->timeline ? null : null,
            'current_stage' => $proposal->status === 'accepted' ? 'proposal_accepted' : 'proposal_sent',
            'payment_status' => $proposal->advance_amount ? 'advance_paid' : 'unpaid',
            'status' => 'active',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dataFromRequirement(ClientRequirement $requirement): array
    {
        $requirement->loadMissing(['lead', 'proposal', 'servicePackage', 'tenant']);

        return [
            'lead_id' => $requirement->lead_id,
            'proposal_id' => $requirement->proposal_id,
            'client_requirement_id' => $requirement->id,
            'tenant_id' => $requirement->tenant_id,
            'service_package_id' => $requirement->service_package_id,
            'client_name' => $requirement->client_name,
            'client_business_name' => $requirement->business_name ?: $requirement->client_business_name,
            'client_phone' => $requirement->client_phone ?: $requirement->business_phone,
            'client_email' => $requirement->client_email ?: $requirement->business_email,
            'project_title' => ($requirement->project_type ?: 'Project').' for '.$requirement->client_name,
            'project_type' => $requirement->project_type,
            'package_name' => $requirement->package_name ?: $requirement->servicePackage?->name,
            'project_summary' => $requirement->business_description ?: $requirement->additional_notes,
            'domain_name' => $requirement->domain_name,
            'hosting_provider' => $requirement->hosting_provider,
            'current_stage' => 'requirement_collected',
            'payment_status' => 'unpaid',
            'status' => 'active',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepareProjectData(array $data, ?ClientProject $project = null): array
    {
        if (filled(data_get($data, 'service_package_id')) && blank(data_get($data, 'package_name'))) {
            $package = ServicePackage::query()->find((int) data_get($data, 'service_package_id'));
            if ($package) {
                $data['package_name'] = $package->name;
            }
        }

        $total = filled(data_get($data, 'total_amount')) ? (float) data_get($data, 'total_amount') : null;
        $advance = filled(data_get($data, 'advance_amount')) ? (float) data_get($data, 'advance_amount') : null;
        $paid = filled(data_get($data, 'paid_amount')) ? (float) data_get($data, 'paid_amount') : null;

        $data['due_amount'] = $this->calculateDueAmount($total, $advance, $paid);

        if (blank(data_get($data, 'payment_status'))) {
            $data['payment_status'] = $this->calculatePaymentStatus($total, $paid ?: $advance, $project?->payment_status);
        }

        return $data;
    }

    private function recordStageChange(ClientProject $project, ?string $fromStage, string $toStage, ?string $note): void
    {
        $project->stageLogs()->create([
            'from_stage' => $fromStage,
            'to_stage' => $toStage,
            'note' => $note,
            'changed_by' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusTimestampData(ClientProject $project, string $status, string $stage): array
    {
        return [
            ...($status === 'completed' || $stage === 'completed' ? ['completed_at' => $project->completed_at ?: now(), 'actual_delivery_date' => $project->actual_delivery_date ?: today()] : []),
            ...($status === 'cancelled' || $stage === 'cancelled' ? ['cancelled_at' => $project->cancelled_at ?: now()] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function taskCompletedData(mixed $status): array
    {
        return $status === 'completed' ? ['completed_at' => now()] : ['completed_at' => null];
    }
}
