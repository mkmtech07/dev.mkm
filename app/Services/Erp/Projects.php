<?php

namespace App\Services\Erp;

use App\Models\TenantCustomer;
use App\Policies\TenantCustomerPolicy;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Crm\CrmAccess;
use App\Services\ModuleEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use stdClass;

final class Projects
{
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const PROJECT_STATES = [
        'planned' => ['in_progress', 'cancelled'],
        'in_progress' => ['on_hold', 'completed', 'cancelled'],
        'on_hold' => ['in_progress', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public const TASK_STATES = [
        'todo' => ['in_progress', 'cancelled'],
        'in_progress' => ['todo', 'blocked', 'done', 'cancelled'],
        'blocked' => ['in_progress', 'cancelled'],
        'done' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly OperationsAccess $access,
        private readonly EnterpriseSettings $settings,
        private readonly Budgets $budgets,
        private readonly TenantCustomerPolicy $customers,
        private readonly ModuleEntitlements $modules,
        private readonly CrmAccess $crm,
    ) {}

    public function records(BusinessDataContext $context): Builder
    {
        abort_unless($this->access->allows($context, 'projects'), 403);

        return $this->access->records($context, 'erp_projects')
            ->when(! $this->access->allows($context, 'operate'), fn (Builder $rows) => $rows->whereIn('erp_projects.id', $this->assigned($context)));
    }

    public function assigned(BusinessDataContext $context): Builder
    {
        return $this->access->business($context, 'erp_project_members')->where('membership_id', $context->membership->id)->select('project_id');
    }

    public function project(BusinessDataContext $context, int $id): stdClass
    {
        return $this->records($context)->find($id) ?? abort(404);
    }

    public function tasks(BusinessDataContext $context, ?int $project = null): Builder
    {
        return $this->access->business($context, 'erp_tasks')
            ->whereIn('project_id', $this->records($context)->select('erp_projects.id'))
            ->when($project, fn (Builder $rows) => $rows->where('project_id', $project));
    }

    public function create(BusinessDataContext $context, array $input): int
    {
        abort_unless($this->access->allows($context, 'operate'), 403);
        $branch = $context->requireBranch()->id;
        $data = validator($input, [
            'code' => ['nullable', 'alpha_dash:ascii', 'max:40', Rule::unique('erp_projects')->where('tenant_id', $context->tenant()->id)],
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:5000',
            'starts_on' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01', 'target_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
            'manager_id' => 'required|integer|min:1', 'priority' => ['required', Rule::in(self::PRIORITIES)],
            'customer_id' => 'nullable|integer|min:1', 'cost_center_id' => 'nullable|integer|min:1',
            'budget_revision_id' => 'nullable|integer|min:1',
        ])->validate();
        $this->access->member($context, (int) $data['manager_id'], $branch, 'manager_id');
        if ($customer = $data['customer_id'] ?? null) {
            abort_unless($this->canSeeCustomer($context) && $context->businessRecords(TenantCustomer::class)->where('status', 'active')->find($customer), 404);
        }
        if ($center = $data['cost_center_id'] ?? null) {
            abort_unless($this->budgets->centers($context)->where('active', true)->find($center), 404);
        }
        if ($budget = $data['budget_revision_id'] ?? null) {
            abort_unless($this->access->allows($context, 'finance'), 403);
            $revision = $this->budgets->revisions($context)->where('erp_budget_revisions.id', $budget)->whereIn('erp_budget_revisions.status', ['approved', 'active'])->first();
            $this->access->ensure($revision && $center && (int) $revision->cost_center_id === (int) $center, 'budget_revision_id',
                'Choose an approved budget revision for the selected cost center.');
        }
        $id = $this->access->saveNew($context, 'erp_projects', [
            ...$data, 'branch_id' => $branch, 'code' => $data['code'] ?? $this->settings->code($context, 'erp_projects', $this->settings->get($context)['project_prefix']),
        ]);
        $this->assign($context, $id, (int) $data['manager_id']);
        $this->access->audit($context, 'project', $id, 'created');

        return $id;
    }

    public function canSeeCustomer(BusinessDataContext $context): bool
    {
        return ($this->modules->forContext($context)['customers']['enabled'] ?? false)
            && $this->customers->viewFullDetails($context->membership->user, $context);
    }

    public function canManage(BusinessDataContext $context, stdClass $project): bool
    {
        return $this->access->allows($context, 'operate') || (int) $project->manager_id === $context->membership->id;
    }

    public function assign(BusinessDataContext $context, int $projectId, int $memberId): void
    {
        $project = $this->project($context, $projectId);
        $this->manage($context, $project);
        $this->access->member($context, $memberId, $project->branch_id, 'membership_id');
        if (DB::table('erp_project_members')->insertOrIgnore([
            'tenant_id' => $context->tenant()->id, 'project_id' => $projectId, 'membership_id' => $memberId,
        ])) {
            $this->access->audit($context, 'project', $projectId, 'assigned_member', ['membership_id' => $memberId]);
        }
    }

    public function removeMember(BusinessDataContext $context, stdClass $project, int $memberId): void
    {
        $this->manage($context, $project);
        abort_if((int) $project->manager_id === $memberId || $this->tasks($context, $project->id)->where('assignee_id', $memberId)
            ->whereNotIn('status', ['done', 'cancelled'])->exists(), 409, 'Reassign active work before removing this member.');
        if ($this->access->business($context, 'erp_project_members')->where('project_id', $project->id)->where('membership_id', $memberId)->delete()) {
            $this->access->audit($context, 'project', $project->id, 'removed_member', ['membership_id' => $memberId]);
        }
    }

    public function transition(BusinessDataContext $context, stdClass $project, string $status): void
    {
        $this->manage($context, $project);
        abort_unless(in_array($status, self::PROJECT_STATES[$project->status], true), 409);
        if ($status === 'completed' && $this->settings->get($context)['require_finished_tasks']) {
            abort_if($this->tasks($context, $project->id)->whereNotIn('status', ['done', 'cancelled'])->exists(), 409, 'Finish or cancel open tasks before completing the project.');
        }
        $this->records($context)->where('id', $project->id)->update([
            'status' => $status, 'completed_on' => $status === 'completed' ? today(Gst::TIMEZONE)->toDateString() : null, 'updated_at' => now(),
        ]);
        $this->access->audit($context, 'project', $project->id, $status, ['previous' => $project->status]);
    }

    public function milestone(BusinessDataContext $context, stdClass $project, array $input): void
    {
        $this->manage($context, $project);
        $data = validator($input, [
            'name' => 'required|string|max:150', 'due_on' => 'required|date_format:Y-m-d|after_or_equal:'.$project->starts_on,
        ])->validate();
        $id = $this->access->saveNew($context, 'erp_milestones', [...$data, 'project_id' => $project->id]);
        $this->access->audit($context, 'milestone', $id, 'created');
    }

    public function task(BusinessDataContext $context, stdClass $project, array $input): int
    {
        $this->manage($context, $project);
        $data = validator($input, [
            'title' => 'required|string|max:150', 'description' => 'nullable|string|max:5000',
            'assignee_id' => 'required|integer|min:1', 'milestone_id' => 'nullable|integer|min:1',
            'priority' => ['required', Rule::in(self::PRIORITIES)],
            'starts_on' => 'required|date_format:Y-m-d|after_or_equal:'.$project->starts_on,
            'due_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on', 'effort_minutes' => 'nullable|integer|between:1,1000000',
        ])->validate();
        $this->checkAssignee($context, $project, (int) $data['assignee_id']);
        if ($milestone = $data['milestone_id'] ?? null) {
            abort_unless($this->access->business($context, 'erp_milestones')->where('project_id', $project->id)->find($milestone), 404);
        }
        $id = $this->access->saveNew($context, 'erp_tasks', [...$data, 'project_id' => $project->id]);
        $this->access->audit($context, 'task', $id, 'created');

        return $id;
    }

    public function reassign(BusinessDataContext $context, stdClass $project, stdClass $task, int $assignee): void
    {
        $this->manage($context, $project);
        abort_if(in_array($task->status, ['done', 'cancelled'], true), 409);
        $this->checkAssignee($context, $project, $assignee);
        $this->tasks($context, $project->id)->where('id', $task->id)->update(['assignee_id' => $assignee, 'updated_at' => now()]);
        $this->access->audit($context, 'task', $task->id, 'reassigned', ['previous' => $task->assignee_id, 'assignee_id' => $assignee]);
    }

    public function canSeeActivity(BusinessDataContext $context): bool
    {
        return $this->crm->allows($context) && $this->crm->enabled($context);
    }

    public function linkActivity(BusinessDataContext $context, stdClass $project, stdClass $task, int $activityId): void
    {
        $this->manage($context, $project);
        abort_unless($this->canSeeActivity($context), 403);
        abort_unless($this->crm->records($context, 'crm_activities')->where('branch_id', $project->branch_id)->find($activityId), 404);
        $existing = $this->access->business($context, 'erp_tasks')->where('crm_activity_id', $activityId)->value('id');
        abort_if($existing && (int) $existing !== (int) $task->id, 409, 'This CRM activity is already linked to a task.');
        if ((int) $task->crm_activity_id !== $activityId) {
            $this->tasks($context, $project->id)->where('id', $task->id)->update(['crm_activity_id' => $activityId, 'updated_at' => now()]);
            $this->access->audit($context, 'task_crm', $task->id, 'linked', ['previous' => $task->crm_activity_id, 'activity_id' => $activityId]);
        }
    }

    public function dependency(BusinessDataContext $context, stdClass $project, stdClass $task, int $requires): void
    {
        $this->manage($context, $project);
        abort_if(in_array($task->status, ['done', 'cancelled'], true), 409);
        abort_unless($this->tasks($context, $project->id)->find($requires), 404);
        $edges = $this->access->business($context, 'erp_task_dependencies')->whereIn('task_id', $this->tasks($context, $project->id)->select('id'))
            ->get()->groupBy('task_id');
        $pending = [$requires];
        $visited = [];
        while ($pending) {
            $next = array_pop($pending);
            $this->access->ensure($next !== (int) $task->id, 'requires_id', 'The dependency would create a cycle.');
            if (isset($visited[$next])) {
                continue;
            }
            $visited[$next] = true;
            foreach ($edges->get($next, []) as $edge) {
                $pending[] = (int) $edge->requires_id;
            }
        }
        if (DB::table('erp_task_dependencies')->insertOrIgnore([
            'tenant_id' => $context->tenant()->id, 'project_id' => $project->id, 'task_id' => $task->id, 'requires_id' => $requires,
        ])) {
            $this->access->audit($context, 'task', $task->id, 'added_dependency', ['requires_id' => $requires]);
        }
    }

    public function updateTask(BusinessDataContext $context, stdClass $project, stdClass $task, string $status, int $progress): void
    {
        abort_unless($this->canManage($context, $project) || (int) $task->assignee_id === $context->membership->id, 403);
        abort_if(in_array($project->status, ['completed', 'cancelled'], true) || in_array($task->status, ['done', 'cancelled'], true), 409);
        abort_unless($status === $task->status || in_array($status, self::TASK_STATES[$task->status], true), 409);
        if ($status === 'done') {
            $unmet = $this->access->business($context, 'erp_task_dependencies')->where('task_id', $task->id)
                ->join('erp_tasks as prerequisite', 'prerequisite.id', '=', 'erp_task_dependencies.requires_id')->where('prerequisite.status', '!=', 'done')->exists();
            abort_if($unmet, 409, 'Complete all prerequisites first.');
        }
        $progress = match ($status) {
            'done' => 100,
            'todo', 'cancelled' => 0,
            default => min(99, $progress),
        };
        $this->tasks($context, $project->id)->where('id', $task->id)->update([
            'status' => $status, 'progress' => $progress, 'completed_on' => $status === 'done' ? today(Gst::TIMEZONE)->toDateString() : null,
            'updated_at' => now(),
        ]);
        $this->access->audit($context, 'task', $task->id, $status, ['previous' => $task->status, 'progress' => $progress]);
    }

    public function progress(Builder $tasks): int
    {
        return (int) round($tasks->where('status', '!=', 'cancelled')->avg('progress') ?? 0);
    }

    private function checkAssignee(BusinessDataContext $context, stdClass $project, int $assignee): void
    {
        $this->access->member($context, $assignee, $project->branch_id, 'assignee_id');
        $this->access->ensure($this->access->business($context, 'erp_project_members')->where('project_id', $project->id)
            ->where('membership_id', $assignee)->exists(), 'assignee_id', 'Add the assignee to the project team first.');
    }

    private function manage(BusinessDataContext $context, stdClass $project): void
    {
        abort_unless($this->canManage($context, $project), 403);
        abort_if(in_array($project->status, ['completed', 'cancelled'], true), 409, 'This project is closed.');
    }
}
