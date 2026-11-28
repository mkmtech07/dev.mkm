<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClientProjectRequest;
use App\Http\Requests\ClientProjectTaskRequest;
use App\Models\ClientProject;
use App\Models\ClientHandoverNote;
use App\Models\ClientProjectNote;
use App\Models\ClientProjectTask;
use App\Models\ClientRequirement;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\QaChecklistRun;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\ActivityLogger;
use App\Services\ClientProjectService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ClientProjectController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $projects = $this->applyFilters(
            ClientProject::query()
                ->with(['lead:id,name,company_name', 'proposal:id,proposal_no,title', 'clientRequirement:id,requirement_no,client_name'])
                ->withCount([
                    'tasks',
                    'tasks as completed_tasks_count' => fn (Builder $query) => $query->where('status', 'completed'),
                ]),
            $filters,
        )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.client-projects.index', [
            'projects' => $projects,
            ...$filters,
        ]);
    }

    public function create(Request $request, ClientProjectService $service): View
    {
        $project = new ClientProject([
            'current_stage' => 'lead_received',
            'priority' => 'medium',
            'payment_status' => 'unpaid',
            'status' => 'active',
            'start_date' => today(),
        ]);

        if ($request->integer('client_requirement_id') > 0 && Schema::hasTable('client_requirements')) {
            $requirement = ClientRequirement::query()->find($request->integer('client_requirement_id'));
            if ($requirement) {
                $project->fill($service->dataFromRequirement($requirement));
            }
        } elseif ($request->integer('proposal_id') > 0) {
            $proposal = Proposal::query()->find($request->integer('proposal_id'));
            if ($proposal) {
                $project->fill($service->dataFromProposal($proposal));
            }
        } elseif ($request->integer('lead_id') > 0) {
            $lead = Lead::query()->find($request->integer('lead_id'));
            if ($lead) {
                $project->fill($service->dataFromLead($lead));
            }
        }

        if (! $project->start_date) {
            $project->start_date = today();
        }

        return view('admin.client-projects.create', $this->formData($project));
    }

    public function store(ClientProjectRequest $request, ClientProjectService $service): RedirectResponse
    {
        $project = $service->createProject($request->validated());

        return to_route('admin.client-projects.show', $project)
            ->with('success', 'Project delivery tracker created successfully.');
    }

    public function show(ClientProject $clientProject): View
    {
        $clientProject->load([
            'tasks.assignedUser:id,name',
            'tasks.creator:id,name',
            'notes.creator:id,name',
            'stageLogs.changer:id,name',
            'lead:id,name,email,phone,company_name,subject',
            'proposal:id,proposal_no,title,total_amount,status',
            'clientRequirement:id,requirement_no,client_name,status',
            'servicePackage:id,name,price_label',
            'tenant:id,name,client_email,client_phone',
            'creator:id,name',
            'updater:id,name',
        ]);

        return view('admin.client-projects.show', [
            'project' => $clientProject,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'latestQaRun' => auth()->user()?->isSuperAdmin() && Schema::hasTable('qa_checklist_runs')
                ? QaChecklistRun::query()->where('client_project_id', $clientProject->id)->latest()->first()
                : null,
            'latestHandoverNote' => Schema::hasTable('client_handover_notes')
                ? ClientHandoverNote::query()->where('client_project_id', $clientProject->id)->latest()->first()
                : null,
        ]);
    }

    public function edit(ClientProject $clientProject): View
    {
        return view('admin.client-projects.edit', $this->formData($clientProject));
    }

    public function update(
        ClientProjectRequest $request,
        ClientProject $clientProject,
        ClientProjectService $service,
    ): RedirectResponse {
        $project = $service->updateProject($clientProject, $request->validated());

        return to_route('admin.client-projects.show', $project)
            ->with('success', 'Project delivery tracker updated successfully.');
    }

    public function destroy(ClientProject $clientProject): RedirectResponse
    {
        $clientProject->delete();

        return to_route('admin.client-projects.index')
            ->with('success', 'Project delivery tracker deleted successfully.');
    }

    public function print(ClientProject $clientProject, ActivityLogger $logger): View
    {
        $clientProject->load([
            'tasks.assignedUser:id,name',
            'notes.creator:id,name',
            'stageLogs.changer:id,name',
            'lead:id,name',
            'proposal:id,proposal_no,title',
            'clientRequirement:id,requirement_no,client_name',
            'servicePackage:id,name',
            'tenant:id,name',
        ]);
        $logger->log('print', 'client_projects', 'Opened print view for '.$clientProject->project_no.'.', $clientProject);

        return view('admin.client-projects.print', [
            'project' => $clientProject,
            'websiteSettings' => $this->websiteSettingsFor($clientProject),
        ]);
    }

    public function changeStage(
        ClientProjectTaskRequest $request,
        ClientProject $clientProject,
        ClientProjectService $service,
    ): RedirectResponse {
        $service->changeStage($clientProject, (string) $request->validated('stage'), $request->validated('stage_note'));

        return back()->with('success', 'Project stage updated successfully.');
    }

    public function markCompleted(ClientProject $clientProject, ClientProjectService $service): RedirectResponse
    {
        $service->changeStage($clientProject, 'completed', 'Project marked completed.');

        return back()->with('success', 'Project marked as completed.');
    }

    public function cancel(ClientProject $clientProject, ClientProjectService $service): RedirectResponse
    {
        $service->changeStage($clientProject, 'cancelled', 'Project cancelled.');

        return back()->with('success', 'Project cancelled successfully.');
    }

    public function addTask(
        ClientProjectTaskRequest $request,
        ClientProject $clientProject,
        ClientProjectService $service,
    ): RedirectResponse {
        $service->addTask($clientProject, $request->validated());

        return back()->with('success', 'Project task added successfully.');
    }

    public function updateTask(
        ClientProjectTaskRequest $request,
        ClientProject $clientProject,
        ClientProjectTask $task,
        ClientProjectService $service,
    ): RedirectResponse {
        abort_unless((int) $task->client_project_id === (int) $clientProject->id, 404);

        $service->updateTaskStatus($task, $request->validated());

        return back()->with('success', 'Project task updated successfully.');
    }

    public function deleteTask(ClientProject $clientProject, ClientProjectTask $task): RedirectResponse
    {
        abort_unless((int) $task->client_project_id === (int) $clientProject->id, 404);
        $task->delete();

        return back()->with('success', 'Project task deleted successfully.');
    }

    public function addNote(
        ClientProjectTaskRequest $request,
        ClientProject $clientProject,
        ClientProjectService $service,
    ): RedirectResponse {
        $validated = $request->validated();
        $service->addNote($clientProject, (string) $validated['note'], (string) ($validated['note_type'] ?? 'internal'));

        return back()->with('success', 'Project note added successfully.');
    }

    public function deleteNote(ClientProject $clientProject, ClientProjectNote $note): RedirectResponse
    {
        abort_unless((int) $note->client_project_id === (int) $clientProject->id, 404);
        $note->delete();

        return back()->with('success', 'Project note deleted successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'status' => in_array($request->query('status'), ClientProject::STATUSES, true) ? $request->query('status') : '',
            'stage' => in_array($request->query('stage'), ClientProject::STAGES, true) ? $request->query('stage') : '',
            'priority' => in_array($request->query('priority'), ClientProject::PRIORITIES, true) ? $request->query('priority') : '',
            'paymentStatus' => in_array($request->query('payment_status'), ClientProject::PAYMENT_STATUSES, true) ? $request->query('payment_status') : '',
            'dateFrom' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_from')) ? $request->query('date_from') : '',
            'dateTo' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_to')) ? $request->query('date_to') : '',
            'dueFilter' => in_array($request->query('due'), ['due_soon', 'overdue', 'pending_payment'], true) ? $request->query('due') : '',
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
                $query->where('project_no', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('client_phone', 'like', "%{$search}%")
                    ->orWhere('client_email', 'like', "%{$search}%")
                    ->orWhere('client_business_name', 'like', "%{$search}%")
                    ->orWhere('project_title', 'like', "%{$search}%");
            }))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['stage'] !== '', fn (Builder $query) => $query->where('current_stage', $filters['stage']))
            ->when($filters['priority'] !== '', fn (Builder $query) => $query->where('priority', $filters['priority']))
            ->when($filters['paymentStatus'] !== '', fn (Builder $query) => $query->where('payment_status', $filters['paymentStatus']))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('expected_delivery_date', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('expected_delivery_date', '<=', $filters['dateTo']))
            ->when($filters['dueFilter'] === 'due_soon', fn (Builder $query) => $query->where('status', 'active')->whereBetween('expected_delivery_date', [today(), today()->addDays(7)]))
            ->when($filters['dueFilter'] === 'overdue', fn (Builder $query) => $query->where('status', 'active')->whereDate('expected_delivery_date', '<', today()))
            ->when($filters['dueFilter'] === 'pending_payment', fn (Builder $query) => $query->where('due_amount', '>', 0)->whereIn('payment_status', ['unpaid', 'advance_paid', 'partial_paid']));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(ClientProject $project): array
    {
        return [
            'project' => $project,
            'leads' => Lead::query()->latest()->limit(200)->get(['id', 'name', 'company_name', 'email', 'phone']),
            'proposals' => Schema::hasTable('proposals')
                ? Proposal::query()->latest()->limit(200)->get(['id', 'proposal_no', 'title', 'client_name', 'client_business_name'])
                : collect(),
            'requirements' => Schema::hasTable('client_requirements')
                ? ClientRequirement::query()->latest()->limit(200)->get(['id', 'requirement_no', 'client_name', 'client_business_name'])
                : collect(),
            'servicePackages' => Schema::hasTable('service_packages')
                ? ServicePackage::query()->active()->ordered()->get(['id', 'name', 'price_label'])
                : collect(),
            'tenants' => Schema::hasTable('tenants')
                ? Tenant::query()->orderBy('name')->get(['id', 'name', 'client_email', 'client_phone'])
                : collect(),
        ];
    }

    private function websiteSettingsFor(ClientProject $project): WebsiteSetting
    {
        $query = WebsiteSetting::withoutTenant();
        if ($project->tenant_id) {
            $tenantSettings = (clone $query)->where('tenant_id', $project->tenant_id)->first();
            if ($tenantSettings) {
                return $tenantSettings;
            }
        }

        return $query->oldest('id')->first() ?? new WebsiteSetting([
            'site_name' => config('app.name', 'CMS Website'),
        ]);
    }
}
