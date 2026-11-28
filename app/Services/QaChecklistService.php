<?php

namespace App\Services;

use App\Models\ClientProject;
use App\Models\QaChecklistRun;
use App\Models\QaChecklistRunItem;
use App\Models\QaChecklistTemplate;
use App\Models\QaChecklistTemplateItem;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class QaChecklistService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly AdminNotificationService $notifications,
    ) {
    }

    public function generateRunNo(): string
    {
        $this->requirePlatformAdmin();
        $prefix = 'QA-'.now()->format('Ym').'-';
        $latest = QaChecklistRun::withTrashed()
            ->where('run_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('run_no')
            ->value('run_no');

        $next = $latest && preg_match('/-(\d+)$/', $latest, $matches)
            ? ((int) $matches[1]) + 1
            : 1;

        do {
            $runNo = $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (QaChecklistRun::withTrashed()->where('run_no', $runNo)->exists());

        return $runNo;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createTemplate(array $data): QaChecklistTemplate
    {
        $this->requirePlatformAdmin();
        return DB::transaction(function () use ($data): QaChecklistTemplate {
            $items = $data['items'] ?? [];
            unset($data['items']);

            $template = QaChecklistTemplate::create([
                ...$this->cleanTemplateData($data),
                'slug' => $this->generateTemplateSlug((string) ($data['slug'] ?: $data['name'])),
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            $this->syncTemplateItems($template, $items);
            $this->logger->created('qa_templates', $template, 'Created QA checklist template '.$template->name.'.');

            return $template->fresh(['items']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateTemplate(QaChecklistTemplate $template, array $data): QaChecklistTemplate
    {
        $this->requirePlatformAdmin();
        return DB::transaction(function () use ($template, $data): QaChecklistTemplate {
            $oldValues = $template->getAttributes();
            $items = $data['items'] ?? [];
            unset($data['items']);

            $template->update([
                ...$this->cleanTemplateData($data),
                'slug' => $this->generateTemplateSlug((string) ($data['slug'] ?: $data['name']), $template),
                'updated_by' => Auth::id(),
            ]);

            $this->syncTemplateItems($template, $items);
            $this->logger->updated('qa_templates', $template, $oldValues, $template->fresh()->getAttributes(), 'Updated QA checklist template '.$template->name.'.');

            return $template->fresh(['items']);
        });
    }

    public function duplicateTemplate(QaChecklistTemplate $template): QaChecklistTemplate
    {
        $this->requirePlatformAdmin();
        return DB::transaction(function () use ($template): QaChecklistTemplate {
            $template->load('items');
            $copy = $template->replicate(['slug', 'created_by', 'updated_by']);
            $copy->name = $template->name.' Copy';
            $copy->slug = $this->generateTemplateSlug($copy->name);
            $copy->status = false;
            $copy->created_by = Auth::id();
            $copy->updated_by = Auth::id();
            $copy->save();

            foreach ($template->items as $item) {
                $copy->items()->create($item->only([
                    'category',
                    'title',
                    'description',
                    'priority',
                    'sort_order',
                    'is_required',
                ]));
            }

            $this->logger->log('duplicate', 'qa_templates', 'Duplicated QA checklist template '.$template->name.'.', $copy);

            return $copy->fresh(['items']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createRunFromTemplate(?QaChecklistTemplate $template, array $data): QaChecklistRun
    {
        return $this->createRun($data, $template);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createRunFromProject(ClientProject $project, ?QaChecklistTemplate $template, array $data = []): QaChecklistRun
    {
        $this->requirePlatformAdmin();
        $prefill = [
            'client_project_id' => $project->id,
            'tenant_id' => $project->tenant_id,
            'title' => 'Final QA - '.$project->project_title,
            'project_name' => $project->project_title,
            'website_url' => $project->final_url ?: $project->demo_url,
            'admin_url' => $project->admin_url,
            'client_name' => $project->client_name,
            'business_name' => $project->client_business_name,
        ];

        return $this->createRun([...$prefill, ...array_filter($data, fn ($value) => $value !== null && $value !== '')], $template);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createRun(array $data, ?QaChecklistTemplate $template = null): QaChecklistRun
    {
        $this->requirePlatformAdmin();
        $data = $this->validateRunTenant($data);
        return DB::transaction(function () use ($data, $template): QaChecklistRun {
            $templateId = $data['qa_checklist_template_id'] ?? null;
            $template = $template ?: ($templateId ? QaChecklistTemplate::query()->with('items')->find($templateId) : null);
            $run = QaChecklistRun::create([
                ...$this->cleanRunData($data),
                'run_no' => $this->generateRunNo(),
                'qa_checklist_template_id' => $template?->id,
                'status' => $data['status'] ?? 'draft',
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            $sourceItems = $template?->items ?: collect($this->getDefaultTemplateItems())->map(fn (array $item) => new QaChecklistTemplateItem($item));
            foreach ($sourceItems as $item) {
                $run->items()->create([
                    'category' => $item->category,
                    'title' => $item->title,
                    'description' => $item->description,
                    'priority' => $item->priority ?: 'medium',
                    'status' => 'pending',
                    'sort_order' => $item->sort_order ?? 0,
                    'is_required' => (bool) ($item->is_required ?? true),
                ]);
            }

            $this->recalculateRunStats($run);
            $this->logger->created('qa_runs', $run, 'Created QA checklist run '.$run->run_no.'.');

            return $run->fresh(['items', 'template']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateRun(QaChecklistRun $run, array $data): QaChecklistRun
    {
        $this->requirePlatformAdmin();
        $data = $this->validateRunTenant($data);
        $oldValues = $run->getAttributes();
        $run->update([
            ...$this->cleanRunData($data),
            'status' => $data['status'] ?? $run->status,
            'updated_by' => Auth::id(),
        ]);

        $this->logger->updated('qa_runs', $run, $oldValues, $run->fresh()->getAttributes(), 'Updated QA checklist run '.$run->run_no.'.');

        return $run->fresh(['items', 'template']);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateRunItemStatus(QaChecklistRunItem $item, array $data): QaChecklistRunItem
    {
        $this->requirePlatformAdmin();
        return DB::transaction(function () use ($item, $data): QaChecklistRunItem {
            $oldValues = $item->getAttributes();
            $status = $data['status'];
            $item->update([
                'status' => $status,
                'note' => $data['note'] ?? null,
                'fix_note' => $data['fix_note'] ?? null,
                'tested_at' => $status === 'pending' ? null : now(),
                'tested_by' => $status === 'pending' ? null : Auth::id(),
            ]);

            $run = $item->run()->firstOrFail();
            if ($run->status === 'draft' && $status !== 'pending') {
                $run->update([
                    'status' => 'in_progress',
                    'started_at' => $run->started_at ?: now(),
                    'tested_by' => $run->tested_by ?: Auth::id(),
                    'updated_by' => Auth::id(),
                ]);
            }

            $this->recalculateRunStats($run);
            $this->logger->statusChanged('qa_runs', $item, $oldValues, $item->fresh()->getAttributes(), 'Updated QA checklist item status for '.$run->run_no.'.');

            if (in_array($status, ['fail', 'needs_fix'], true)) {
                $this->notifyRun($run->fresh(), 'QA item needs attention', 'Item "'.$item->title.'" was marked '.QaChecklistRunItem::label($status).'.', 'warning');
            }

            return $item->fresh();
        });
    }

    public function recalculateRunStats(QaChecklistRun $run): QaChecklistRun
    {
        $this->requirePlatformAdmin();
        $counts = $run->items()
            ->select('status', DB::raw('count(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $run->forceFill([
            'total_items' => (int) $counts->sum(),
            'passed_items' => (int) ($counts['pass'] ?? 0),
            'failed_items' => (int) ($counts['fail'] ?? 0),
            'needs_fix_items' => (int) ($counts['needs_fix'] ?? 0),
            'pending_items' => (int) ($counts['pending'] ?? 0),
            'not_applicable_items' => (int) ($counts['not_applicable'] ?? 0),
        ])->save();

        return $run->fresh();
    }

    public function markRunPassed(QaChecklistRun $run): QaChecklistRun
    {
        $this->requirePlatformAdmin();
        $oldValues = $run->getAttributes();
        $run = $this->recalculateRunStats($run);
        $status = ($run->failed_items > 0 || $run->needs_fix_items > 0) ? 'needs_fix' : 'passed';
        $run->update([
            'status' => $status,
            'completed_at' => now(),
            'tested_by' => $run->tested_by ?: Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        $this->logger->statusChanged('qa_runs', $run, $oldValues, $run->fresh()->getAttributes(), 'Marked QA run '.$run->run_no.' as '.QaChecklistRun::label($status).'.');
        $this->notifyRun($run->fresh(), 'QA run '.QaChecklistRun::label($status), 'QA run '.$run->run_no.' was marked '.QaChecklistRun::label($status).'.', $status === 'passed' ? 'success' : 'warning');

        return $run->fresh();
    }

    public function markRunNeedsFix(QaChecklistRun $run): QaChecklistRun
    {
        $this->requirePlatformAdmin();
        $oldValues = $run->getAttributes();
        $run->update([
            'status' => 'needs_fix',
            'updated_by' => Auth::id(),
        ]);

        $this->logger->statusChanged('qa_runs', $run, $oldValues, $run->fresh()->getAttributes(), 'Marked QA run '.$run->run_no.' as needs fix.');
        $this->notifyRun($run->fresh(), 'QA run needs fix', 'QA run '.$run->run_no.' needs fixes before approval.', 'warning');

        return $run->fresh();
    }

    public function approveRun(QaChecklistRun $run): QaChecklistRun
    {
        $this->requirePlatformAdmin();
        $oldValues = $run->getAttributes();
        $run->update([
            'status' => 'approved',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'completed_at' => $run->completed_at ?: now(),
            'updated_by' => Auth::id(),
        ]);

        $this->logger->statusChanged('qa_runs', $run, $oldValues, $run->fresh()->getAttributes(), 'Approved QA run '.$run->run_no.'.');
        $this->notifyRun($run->fresh(), 'QA run approved', 'QA run '.$run->run_no.' is approved for delivery.', 'success');

        return $run->fresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getDefaultTemplateItems(): array
    {
        $groups = [
            'Frontend Pages' => [
                'Home page opens properly',
                'About page opens properly',
                'Services page opens properly',
                'Gallery page opens properly',
                'Blog page opens properly if enabled',
                'Contact page opens properly',
                'No broken layout on main pages',
            ],
            'Header / Footer' => [
                'Logo loads correctly',
                'Menu links work correctly',
                'Active menu state works if available',
                'Footer content loads dynamically',
                'Social links work',
                'Copyright text is correct',
            ],
            'Forms / Leads' => [
                'Contact form submits successfully',
                'Demo request form works if available',
                'Lead/enquiry appears in admin',
                'Validation errors show properly',
                'Success message shows properly',
            ],
            'Admin Panel' => [
                'Login works',
                'Logout works',
                'Dashboard opens',
                'Sidebar links work',
                'Role/permission access works',
                'Website settings update works',
                'Media upload works',
            ],
            'Content Management' => [
                'Page create/edit works',
                'Hero slider works',
                'Services create/edit works',
                'Gallery image works',
                'FAQ works',
                'Testimonials work',
                'Blog works if enabled',
            ],
            'SEO' => [
                'Meta title works',
                'Meta description works',
                'Sitemap opens',
                'Robots.txt opens if available',
                'OG image/meta works if available',
            ],
            'Responsive Design' => [
                'Mobile view works',
                'Tablet view works',
                'Desktop view works',
                'Header/sidebar not broken',
                'Images scale properly',
            ],
            'Performance / Cache' => [
                'npm build works',
                'Cache clear works if cache tool exists',
                'No obvious console errors',
                'No missing assets',
            ],
            'Security Basics' => [
                'Admin routes protected',
                'Public pages do not show debug errors',
                'CSRF works on forms',
                'Sensitive data not exposed',
                'Public storage files are safe',
            ],
            'Backup / Delivery' => [
                'Backup/export works',
                'Import/restore safe module works if available',
                'Final demo URL works',
                'Final admin URL works',
                'Client handover notes ready',
            ],
        ];

        $sort = 0;

        return collect($groups)
            ->flatMap(function (array $titles, string $category) use (&$sort) {
                return collect($titles)->map(function (string $title) use ($category, &$sort) {
                    return [
                        'category' => $category,
                        'title' => $title,
                        'description' => null,
                        'priority' => str_contains(strtolower($title), 'security') || str_contains(strtolower($category), 'security') ? 'high' : 'medium',
                        'sort_order' => $sort++,
                        'is_required' => true,
                    ];
                });
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, int>
     */
    public function getQaStats(): array
    {
        $this->requirePlatformAdmin();
        if (! Schema::hasTable('qa_checklist_runs')) {
            return ['pending' => 0, 'failed' => 0, 'needs_fix' => 0, 'approved' => 0];
        }

        return [
            'pending' => QaChecklistRun::query()->whereIn('status', ['draft', 'in_progress'])->count(),
            'failed' => QaChecklistRun::query()->where('status', 'failed')->count(),
            'needs_fix' => QaChecklistRun::query()->where('status', 'needs_fix')->count(),
            'approved' => QaChecklistRun::query()->where('status', 'approved')->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dataFromProject(ClientProject $project): array
    {
        $this->requirePlatformAdmin();
        return [
            'client_project_id' => $project->id,
            'tenant_id' => $project->tenant_id,
            'title' => 'Final QA - '.$project->project_title,
            'project_name' => $project->project_title,
            'website_url' => $project->final_url ?: $project->demo_url,
            'admin_url' => $project->admin_url,
            'client_name' => $project->client_name,
            'business_name' => $project->client_business_name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dataFromTenant(Tenant $tenant): array
    {
        $this->requirePlatformAdmin();
        return [
            'tenant_id' => $tenant->id,
            'title' => 'Final QA - '.$tenant->name,
            'project_name' => $tenant->name,
            'website_url' => $tenant->publicUrl(),
            'client_name' => $tenant->client_name ?: $tenant->name,
            'business_name' => $tenant->name,
        ];
    }

    /**
     * @param array<string, mixed> $items
     */
    private function syncTemplateItems(QaChecklistTemplate $template, array $items): void
    {
        $template->items()->delete();
        foreach ($items as $index => $item) {
            $template->items()->create([
                'category' => $item['category'] ?: null,
                'title' => $item['title'],
                'description' => $item['description'] ?: null,
                'priority' => $item['priority'] ?: 'medium',
                'sort_order' => $item['sort_order'] ?? $index,
                'is_required' => (bool) ($item['is_required'] ?? true),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanTemplateData(array $data): array
    {
        return [
            'name' => trim(strip_tags((string) $data['name'])),
            'description' => $data['description'] ?? null,
            'project_type' => $data['project_type'] ?: null,
            'status' => (bool) ($data['status'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function requirePlatformAdmin(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function validateRunTenant(array $data): array
    {
        $tenantId = $data['tenant_id'] ?? null;
        if ($tenantId !== null && $tenantId !== '' &&
            (! ctype_digit((string) $tenantId) || (int) $tenantId < 1 || ! Tenant::query()->whereKey($tenantId)->exists())) {
            throw ValidationException::withMessages(['tenant_id' => 'Select an existing tenant.']);
        }

        if (! empty($data['client_project_id'])) {
            $project = ClientProject::withoutTenant()->find($data['client_project_id']);
            if (! $project) {
                throw ValidationException::withMessages(['client_project_id' => 'Select an existing project.']);
            }
            if ($tenantId !== null && $tenantId !== '' && (int) $project->tenant_id !== (int) $tenantId) {
                throw ValidationException::withMessages(['tenant_id' => 'The tenant must match the selected project.']);
            }
            if ($project->tenant_id && ! Tenant::query()->whereKey($project->tenant_id)->exists()) {
                throw ValidationException::withMessages(['tenant_id' => 'Select an existing tenant.']);
            }
            $data['tenant_id'] = $project->tenant_id;
        }

        return $data;
    }

    private function cleanRunData(array $data): array
    {
        return [
            'qa_checklist_template_id' => $data['qa_checklist_template_id'] ?? null,
            'client_project_id' => $data['client_project_id'] ?? null,
            'tenant_id' => $data['tenant_id'] ?? null,
            'title' => trim(strip_tags((string) $data['title'])),
            'project_name' => ($data['project_name'] ?? null) ?: null,
            'website_url' => ($data['website_url'] ?? null) ?: null,
            'admin_url' => ($data['admin_url'] ?? null) ?: null,
            'client_name' => ($data['client_name'] ?? null) ?: null,
            'business_name' => ($data['business_name'] ?? null) ?: null,
            'final_notes' => ($data['final_notes'] ?? null) ?: null,
        ];
    }

    private function generateTemplateSlug(string $source, ?QaChecklistTemplate $ignore = null): string
    {
        $base = Str::slug($source) ?: 'qa-template';
        $slug = $base;
        $counter = 2;

        while (QaChecklistTemplate::withTrashed()
            ->where('slug', $slug)
            ->when($ignore, fn (Builder $query) => $query->whereKeyNot($ignore->id))
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    private function notifyRun(QaChecklistRun $run, string $title, string $message, string $type): void
    {
        try {
            $this->notifications->notifyAllAdmins(
                $title,
                $message,
                $type,
                'qa_runs',
                route('admin.qa-checklist-runs.show', $run, false),
                [
                    'run_no' => $run->run_no,
                    'status' => $run->status,
                    'failed_items' => $run->failed_items,
                    'needs_fix_items' => $run->needs_fix_items,
                ],
            );
        } catch (Throwable) {
            // Notifications are helpful, but QA updates must not fail because alerts are unavailable.
        }
    }
}
