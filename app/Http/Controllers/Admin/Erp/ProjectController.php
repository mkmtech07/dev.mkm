<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Erp\EnterpriseAccess;
use App\Services\Erp\OperationsAccess;
use App\Services\Erp\PrivateAttachments;
use App\Services\Erp\ProjectFinances;
use App\Services\Erp\Projects;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ProjectController extends Controller
{
    public function __construct(
        private readonly OperationsAccess $access,
        private readonly EnterpriseAccess $enterprise,
        private readonly Projects $projects,
        private readonly ProjectFinances $finances,
        private readonly PrivateAttachments $documents,
    ) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'projects');
        $mode = $request->validate(['view' => 'nullable|in:all,assigned,mine'])['view'] ?? 'all';
        $rows = $mode === 'mine'
            ? $this->projects->tasks($context)->where('assignee_id', $context->membership->id)->orderBy('due_on')->orderBy('id')
            : $this->projects->records($context)->when($mode === 'assigned', fn ($query) => $query->whereIn('id', $this->projects->assigned($context)))->orderByDesc('id');
        $rows = $rows->simplePaginate(25)->withQueryString();
        $canCreate = $context->branch && $this->access->allows($context, 'operate');
        $canUseBudget = $this->access->allows($context, 'finance');
        $canUseCustomer = $this->projects->canSeeCustomer($context);

        return response()->view('admin.business.erp.projects', compact('tenant', 'context', 'mode', 'rows', 'canCreate', 'canUseBudget', 'canUseCustomer'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, Tenant $tenant, int $record): Response
    {
        $context = $this->access->context($request, 'projects');
        $project = $this->projects->project($context, $record);
        $data = $request->validate(['view' => 'nullable|in:list,board', 'task' => 'nullable|integer|min:1']);
        $tasks = $this->projects->tasks($context, $record);
        $task = isset($data['task']) ? (clone $tasks)->find($data['task']) ?? abort(404) : null;
        $progress = $this->projects->progress(clone $tasks);
        $rows = ($data['view'] ?? 'list') === 'board'
            ? collect(array_keys(Projects::TASK_STATES))->mapWithKeys(fn ($status) => [$status => (clone $tasks)
                ->where('status', $status)->orderBy('due_on')->orderBy('id')->simplePaginate(10, ['*'], $status.'_page')->withQueryString()])
            : $tasks->orderBy('due_on')->orderBy('id')->simplePaginate(20)->withQueryString();
        $canManage = $this->projects->canManage($context, $project);
        $canFinance = $this->access->allows($context, 'finance');
        $financialSources = $canFinance ? array_filter(ProjectFinances::SOURCES, fn ($rule) => $this->enterprise->sources($context)[$rule[0]]) : [];
        $financial = $canFinance ? $this->finances->summary($context, $project) : [];
        $owned = fn (string $table) => $this->access->business($context, $table)->where('project_id', $record);
        $members = $owned('erp_project_members')->join('tenant_memberships as member', 'member.id', '=', 'erp_project_members.membership_id')
            ->join('users', 'users.id', '=', 'member.user_id')->orderBy('users.name')->get(['member.id', 'users.name']);
        $milestones = $owned('erp_milestones')->orderBy('due_on')->orderBy('id')->simplePaginate(10, ['*'], 'milestone_page')->withQueryString();
        $milestoneProgress = $this->projects->tasks($context, $record)->whereNotNull('milestone_id')->where('status', '!=', 'cancelled')
            ->whereIn('milestone_id', $milestones->pluck('id'))->groupBy('milestone_id')->selectRaw('milestone_id, AVG(progress) AS progress')->pluck('progress', 'milestone_id');
        $comments = $owned('erp_project_comments')->where('task_id', $task?->id)->orderByDesc('id')->simplePaginate(10, ['*'], 'comments_page')->withQueryString();
        $attachments = $owned('erp_attachments')->where('task_id', $task?->id)->orderByDesc('id')->simplePaginate(10, ['id', 'label'], 'documents_page')->withQueryString();
        $audit = $this->access->business($context, 'erp_audit_events')->where('subject', $task ? 'task' : 'project')
            ->where('subject_id', $task?->id ?? $record)->orderByDesc('id')->simplePaginate(10, ['*'], 'history_page')->withQueryString();
        $canSeeCustomer = $this->projects->canSeeCustomer($context);
        $canSeeActivity = $this->projects->canSeeActivity($context);

        return response()->view('admin.business.erp.project',
            compact('tenant', 'context', 'project', 'task', 'progress', 'rows', 'members', 'milestones', 'milestoneProgress', 'comments',
                'attachments', 'audit', 'canManage', 'canFinance', 'financialSources', 'financial', 'canSeeCustomer', 'canSeeActivity'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, Tenant $tenant): Response
    {
        $id = $this->access->write($request, 'operate', fn ($context) => $this->projects->create($context, $request->all()));

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : $this->saved($tenant, $id);
    }

    public function change(Request $request, Tenant $tenant, int $record, string $action): Response
    {
        $result = $this->access->write($request, 'projects', function ($context) use ($request, $record, $action) {
            $project = $this->projects->project($context, $record);
            $data = $request->validate(match ($action) {
                'assign', 'remove' => ['membership_id' => 'required|integer|min:1'],
                'status' => ['status' => ['required', Rule::in(array_keys(Projects::PROJECT_STATES))]],
                'link' => ['source_type' => ['required', Rule::in(array_keys(ProjectFinances::SOURCES))], 'source_id' => 'required|integer|min:1'],
                'comment' => ['body' => 'required|string|max:5000', 'task_id' => 'nullable|integer|min:1'],
                'attach' => ['label' => 'required|string|max:120', 'attachment' => 'required|'.SupportingDocuments::RULE, 'task_id' => 'nullable|integer|min:1'],
                default => [],
            });
            $task = (int) ($data['task_id'] ?? 0);
            if ($task) {
                abort_unless($this->projects->tasks($context, $record)->find($task), 404);
            }
            $subject = ['project_id' => $record, 'task_id' => $task ?: null];

            return match ($action) {
                'assign' => $this->projects->assign($context, $record, (int) $data['membership_id']),
                'remove' => $this->projects->removeMember($context, $project, (int) $data['membership_id']),
                'status' => $this->projects->transition($context, $project, $data['status']),
                'milestone' => $this->projects->milestone($context, $project, $request->all()),
                'task' => $this->projects->task($context, $project, $request->all()),
                'link' => $this->finances->link($context, $project, $data['source_type'], (int) $data['source_id']),
                'comment' => $this->access->saveNew($context, 'erp_project_comments', [
                    ...$subject, 'body' => $data['body'], 'actor_id' => $context->membership->user_id,
                ]),
                'attach' => $this->documents->store($context, $subject, $data['label'], $request->file('attachment')),
                default => abort(404),
            };
        });

        return $request->expectsJson() ? (is_int($result) ? response()->json(['id' => $result], 201) : response()->noContent())
            : $this->saved($tenant, $record, (int) $request->input('task_id') ?: null);
    }

    public function task(Request $request, Tenant $tenant, int $record, int $task, string $action): Response
    {
        $this->access->write($request, 'projects', function ($context) use ($request, $record, $task, $action): void {
            $project = $this->projects->project($context, $record);
            $current = $this->projects->tasks($context, $record)->find($task) ?? abort(404);
            $data = $request->validate(match ($action) {
                'dependency' => ['requires_id' => 'required|integer|min:1'],
                'reassign' => ['assignee_id' => 'required|integer|min:1'],
                'crm' => ['activity_id' => 'required|integer|min:1'],
                'status' => ['status' => ['required', Rule::in(array_keys(Projects::TASK_STATES))], 'progress' => 'required|integer|between:0,100'],
                default => abort(404),
            });
            match ($action) {
                'dependency' => $this->projects->dependency($context, $project, $current, (int) $data['requires_id']),
                'reassign' => $this->projects->reassign($context, $project, $current, (int) $data['assignee_id']),
                'crm' => $this->projects->linkActivity($context, $project, $current, (int) $data['activity_id']),
                'status' => $this->projects->updateTask($context, $project, $current, $data['status'], (int) $data['progress']),
            };
        });

        return $request->expectsJson() ? response()->noContent() : $this->saved($tenant, $record, $task);
    }

    private function saved(Tenant $tenant, int $id, ?int $task = null): Response
    {
        return to_route('admin.business.erp.projects.show', [$tenant, $id, 'task' => $task])->with('success', 'Project updated.');
    }
}
