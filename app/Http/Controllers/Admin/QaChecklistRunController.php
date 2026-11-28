<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\QaChecklistRunRequest;
use App\Models\ClientProject;
use App\Models\QaChecklistRun;
use App\Models\QaChecklistRunItem;
use App\Models\QaChecklistTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\ActivityLogger;
use App\Services\QaChecklistService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QaChecklistRunController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $runs = $this->applyFilters(
            QaChecklistRun::query()
                ->with(['template:id,name,project_type', 'clientProject:id,project_no,project_title', 'tenant:id,name']),
            $filters,
        )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.qa-checklist-runs.index', [
            'runs' => $runs,
            'projectTypes' => $this->projectTypes(),
            ...$filters,
        ]);
    }

    public function create(Request $request, QaChecklistService $service): View
    {
        $request->validate([
            'tenant_id' => ['nullable', 'integer', Rule::exists('tenants', 'id')->whereNull('deleted_at')],
            'client_project_id' => ['nullable', 'integer', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
            'qa_checklist_template_id' => ['nullable', 'integer', Rule::exists('qa_checklist_templates', 'id')->whereNull('deleted_at')],
        ]);
        $run = new QaChecklistRun([
            'status' => 'draft',
            'qa_checklist_template_id' => $request->integer('qa_checklist_template_id') ?: null,
        ]);

        if ($request->integer('client_project_id') > 0 && Schema::hasTable('client_projects')) {
            $project = ClientProject::withoutTenant()->find($request->integer('client_project_id'));
            if ($project) {
                $run->fill($service->dataFromProject($project));
            }
        } elseif ($request->integer('tenant_id') > 0 && Schema::hasTable('tenants')) {
            $tenant = Tenant::query()->find($request->integer('tenant_id'));
            if ($tenant) {
                $run->fill($service->dataFromTenant($tenant));
            }
        }

        return view('admin.qa-checklist-runs.create', $this->formData($run));
    }

    public function store(QaChecklistRunRequest $request, QaChecklistService $service): RedirectResponse
    {
        $data = $request->validated();
        $template = $data['qa_checklist_template_id']
            ? QaChecklistTemplate::query()->with('items')->find($data['qa_checklist_template_id'])
            : null;

        if (($data['client_project_id'] ?? null) && Schema::hasTable('client_projects')) {
            $project = ClientProject::withoutTenant()->find($data['client_project_id']);
            $run = $project
                ? $service->createRunFromProject($project, $template, $data)
                : $service->createRunFromTemplate($template, $data);
        } else {
            $run = $service->createRunFromTemplate($template, $data);
        }

        return to_route('admin.qa-checklist-runs.show', $run)
            ->with('success', 'QA checklist run created successfully.');
    }

    public function show(QaChecklistRun $qaChecklistRun): View
    {
        $qaChecklistRun->load([
            'items.tester:id,name',
            'template:id,name,project_type',
            'clientProject:id,project_no,project_title,status',
            'tenant:id,name,client_email,client_phone',
            'tester:id,name',
            'approver:id,name',
            'creator:id,name',
            'updater:id,name',
        ]);

        return view('admin.qa-checklist-runs.show', [
            'run' => $qaChecklistRun,
            'groupedItems' => $qaChecklistRun->items->groupBy(fn (QaChecklistRunItem $item) => $item->category ?: 'General'),
            'healthRoute' => route('admin.system-health.dashboard'),
        ]);
    }

    public function edit(QaChecklistRun $qaChecklistRun): View
    {
        return view('admin.qa-checklist-runs.edit', $this->formData($qaChecklistRun));
    }

    public function update(
        QaChecklistRunRequest $request,
        QaChecklistRun $qaChecklistRun,
        QaChecklistService $service,
    ): RedirectResponse {
        $run = $service->updateRun($qaChecklistRun, $request->validated());

        return to_route('admin.qa-checklist-runs.show', $run)
            ->with('success', 'QA checklist run updated successfully.');
    }

    public function destroy(QaChecklistRun $qaChecklistRun, ActivityLogger $logger): RedirectResponse
    {
        $qaChecklistRun->delete();
        $logger->deleted('qa_runs', $qaChecklistRun, 'Deleted QA checklist run '.$qaChecklistRun->run_no.'.');

        return to_route('admin.qa-checklist-runs.index')
            ->with('success', 'QA checklist run deleted successfully.');
    }

    public function print(QaChecklistRun $qaChecklistRun, ActivityLogger $logger): View
    {
        $qaChecklistRun->load([
            'items',
            'template:id,name,project_type',
            'clientProject:id,project_no,project_title',
            'tenant:id,name',
            'tester:id,name',
            'approver:id,name',
        ]);
        $logger->log('print', 'qa_runs', 'Opened print view for QA run '.$qaChecklistRun->run_no.'.', $qaChecklistRun);

        return view('admin.qa-checklist-runs.print', [
            'run' => $qaChecklistRun,
            'groupedItems' => $qaChecklistRun->items->groupBy(fn (QaChecklistRunItem $item) => $item->category ?: 'General'),
            'websiteSettings' => WebsiteSetting::query()->first(),
        ]);
    }

    public function updateItem(
        Request $request,
        QaChecklistRun $qaChecklistRun,
        QaChecklistRunItem $item,
        QaChecklistService $service,
    ): RedirectResponse {
        abort_unless((int) $item->qa_checklist_run_id === (int) $qaChecklistRun->id, 404);

        $validated = $request->validate([
            'status' => ['required', 'in:pending,pass,fail,needs_fix,not_applicable'],
            'note' => ['nullable', 'string'],
            'fix_note' => ['nullable', 'string'],
        ]);

        $service->updateRunItemStatus($item, $validated);

        return back()->with('success', 'QA checklist item updated successfully.');
    }

    public function markPassed(QaChecklistRun $qaChecklistRun, QaChecklistService $service): RedirectResponse
    {
        $run = $service->markRunPassed($qaChecklistRun);

        return back()->with('success', 'QA run marked '.QaChecklistRun::label($run->status).'.');
    }

    public function markNeedsFix(QaChecklistRun $qaChecklistRun, QaChecklistService $service): RedirectResponse
    {
        $service->markRunNeedsFix($qaChecklistRun);

        return back()->with('success', 'QA run marked needs fix.');
    }

    public function approve(QaChecklistRun $qaChecklistRun, QaChecklistService $service): RedirectResponse
    {
        $service->approveRun($qaChecklistRun);

        return back()->with('success', 'QA run approved successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'status' => in_array($request->query('status'), QaChecklistRun::STATUSES, true) ? $request->query('status') : '',
            'projectType' => trim((string) $request->query('project_type')),
            'dateFrom' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_from')) ? $request->query('date_from') : '',
            'dateTo' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_to')) ? $request->query('date_to') : '',
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('run_no', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('project_name', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('business_name', 'like', "%{$search}%")
                    ->orWhere('website_url', 'like', "%{$search}%");
            }))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['projectType'] !== '', fn (Builder $query) => $query->whereHas('template', fn (Builder $query) => $query->where('project_type', $filters['projectType'])))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['dateTo']));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(QaChecklistRun $run): array
    {
        return [
            'run' => $run,
            'templates' => QaChecklistTemplate::query()
                ->where(fn (Builder $query) => $query->active()->when($run->qa_checklist_template_id, fn (Builder $query) => $query->orWhereKey($run->qa_checklist_template_id)))
                ->ordered()
                ->get(['id', 'name', 'project_type']),
            'clientProjects' => Schema::hasTable('client_projects')
                ? ClientProject::withoutTenant()->latest()->limit(200)->get(['id', 'project_no', 'project_title', 'client_name'])
                : collect(),
            'tenants' => Schema::hasTable('tenants')
                ? Tenant::query()->latest()->limit(200)->get(['id', 'name', 'client_name', 'client_email'])
                : collect(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function projectTypes(): array
    {
        return QaChecklistTemplate::query()
            ->whereNotNull('project_type')
            ->distinct()
            ->orderBy('project_type')
            ->pluck('project_type')
            ->filter()
            ->values()
            ->all();
    }
}
