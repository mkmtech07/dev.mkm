<?php

namespace App\Services\Erp;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Services\AdminNotificationService;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class EnterpriseReminders
{
    public const LABELS = [
        'project' => 'Project target date',
        'task' => 'Overdue task',
        'maintenance' => 'Asset maintenance due',
        'warranty' => 'Asset warranty expiry',
        'depreciation' => 'Depreciation needs review',
        'depreciation_post' => 'Reviewed depreciation awaits posting',
        'procurement' => 'Warehouse replenishment suggested',
        'budget' => 'Budget utilization warning',
        'reconciliation' => 'Integration differences need review',
    ];

    public function __construct(
        private readonly BusinessWorkspace $workspace,
        private readonly ModuleEntitlements $modules,
        private readonly OperationsAccess $access,
        private readonly EnterpriseAccess $enterprise,
        private readonly EnterpriseSettings $settings,
        private readonly Projects $projects,
        private readonly Budgets $budgets,
        private readonly ApprovalInbox $approvals,
        private readonly ProcurementPlanning $procurement,
        private readonly IntegrationHealth $health,
        private readonly AdminNotificationService $notifications,
        private readonly FixedAssets $assets,
    ) {}

    public function dispatch(): int
    {
        $total = 0;
        foreach (Tenant::query()->active()->lazyById(100) as $tenant) {
            $total += DB::transaction(function () use ($tenant): int {
                $fresh = Tenant::query()->active()->lockForUpdate()->find($tenant->id);
                if (! $fresh || ! ($this->modules->forBusiness($fresh)['modules']['erp']['enabled'] ?? false)) {
                    return 0;
                }

                $count = 0;
                foreach ($fresh->memberships()->active()->lazyById(100) as $member) {
                    $branches = $this->workspace->visibleBranches($member)->active()->orderBy('id')->get();
                    if ($member->hasBusinessWideAccess()) {
                        $count += $this->dispatchScope(new BusinessDataContext($member, null));
                    }
                    foreach ($branches as $branch) {
                        $count += $this->dispatchScope(new BusinessDataContext($member, $branch));
                    }
                }

                return $count;
            }, 3);
        }

        return $total;
    }

    public function inbox(BusinessDataContext $context): Builder
    {
        $preferences = $this->settings->get($context);
        $sources = $this->enterprise->allows($context) ? $this->enterprise->sources($context) : [];
        $finance = $this->access->allows($context, 'finance');
        [$today, $until] = $this->dates($preferences);
        $visibleBranch = $this->workspace->visibleBranches($context->membership)->active()->select('tenant_branches.id');
        $projectRows = $this->projects->records($context);
        $assetRows = $this->access->records($context, 'erp_assets')->where('status', '!=', 'disposed');
        $rows = $this->access->records($context, 'erp_reminders')->where('membership_id', $context->membership->id)
            ->where(fn (Builder $query) => $query->whereNull('erp_reminders.branch_id')->orWhereIn('erp_reminders.branch_id', $visibleBranch))
            ->join('admin_notifications as notification', 'notification.id', '=', 'erp_reminders.notification_id')
            ->where('notification.user_id', $context->membership->user_id)->where('notification.module', 'erp')->whereNull('notification.deleted_at')
            ->select('erp_reminders.id', 'erp_reminders.kind', 'erp_reminders.subject_id', 'notification.is_read', 'erp_reminders.created_at');
        if (! $preferences['reminders_enabled']) {
            return $rows->whereRaw('1 = 0');
        }

        // Revalidate before rendering, including notifications written in an earlier subscription term.
        return $rows->where(function (Builder $rows) use ($context, $sources, $finance, $projectRows, $assetRows, $today, $until): void {
            $rows->where(fn (Builder $query) => $query->where('erp_reminders.kind', 'project')->whereIn('erp_reminders.subject_id', (clone $projectRows)
                ->where('manager_id', $context->membership->id)->whereNotIn('status', ['completed', 'cancelled'])
                ->where('target_on', '<=', $until)->select('erp_projects.id')));
            $rows->orWhere(fn (Builder $query) => $query->where('erp_reminders.kind', 'task')->whereIn('erp_reminders.subject_id', $this->projects->tasks($context)
                ->where('assignee_id', $context->membership->id)->whereNotIn('status', ['done', 'cancelled'])->where('due_on', '<', $today)
                ->whereIn('project_id', (clone $projectRows)->whereNotIn('status', ['completed', 'cancelled'])->select('erp_projects.id'))->select('id')));
            if ($sources) {
                $kinds = array_keys($this->approvals->available($context, $sources));
                foreach ($kinds as $kind) {
                    $rows->orWhere(fn (Builder $query) => $query->where('erp_reminders.kind', 'approval_'.$kind)
                        ->whereIn('erp_reminders.subject_id', $this->approvals->queue($context, [$kind], false)->select('approval.id')));
                }
                foreach (['maintenance' => 'maintenance_on', 'warranty' => 'warranty_until'] as $kind => $column) {
                    $rows->orWhere(fn (Builder $query) => $query->where('erp_reminders.kind', $kind)
                        ->whereIn('erp_reminders.subject_id', (clone $assetRows)->whereBetween($column, [$today, $until])->select('id')));
                }
                if ($this->enterprise->procurementAvailable($sources)) {
                    $rows->orWhere('erp_reminders.kind', 'procurement');
                }
                if ($finance) {
                    $rows->orWhere(fn (Builder $query) => $query->where('erp_reminders.kind', 'depreciation')->whereIn('erp_reminders.subject_id',
                        (clone $assetRows)->select('id')));
                }
                if ($finance && $sources['accounting']) {
                    $rows->orWhere(fn (Builder $query) => $query->where('erp_reminders.kind', 'depreciation_post')->whereIn('erp_reminders.subject_id',
                        $this->access->records($context, 'erp_depreciation_periods')->whereNull('journal_id')->select('id')));
                    $rows->orWhere(fn (Builder $query) => $query->where('erp_reminders.kind', 'budget')->whereIn('erp_reminders.subject_id',
                        $this->budgets->revisions($context)->where('erp_budget_revisions.status', 'active')->select('erp_budget_revisions.id')));
                }
                if ($sources['accounting'] || $sources['purchases'] || $sources['inventory'] || $sources['billing']) {
                    // Reconciliation reminders retain the authorized component in the kind.
                    foreach ($this->reconciliationKinds($sources) as $kind) {
                        $rows->orWhere('erp_reminders.kind', $kind);
                    }
                }
            }
        });
    }

    public function label(string $kind): string
    {
        if (str_starts_with($kind, 'approval_')) {
            return ApprovalInbox::LABELS[substr($kind, 9)];
        }
        if (str_starts_with($kind, 'reconcile_')) {
            return self::LABELS['reconciliation'];
        }

        return self::LABELS[$kind];
    }

    public function mark(BusinessDataContext $context, int $id): void
    {
        $visible = $this->inbox($context)->where('erp_reminders.id', $id)->exists();
        abort_unless($visible, 404);
        $notification = $this->access->business($context, 'erp_reminders')->where('id', $id)->value('notification_id');
        $record = \App\Models\AdminNotification::query()->findOrFail($notification);
        $this->notifications->markAsRead($record);
    }

    private function dispatchScope(BusinessDataContext $context): int
    {
        if (! $this->access->allows($context, 'projects')) {
            return 0;
        }
        $prefs = $this->settings->get($context);
        if (! $prefs['reminders_enabled']) {
            return 0;
        }

        [$today, $until] = $this->dates($prefs);
        $count = 0;
        $record = function (string $kind, int $subject, string $occurrence) use ($context, &$count): void {
            $count += $this->notify($context, $kind, $subject, $occurrence);
        };
        if ($context->branch) {
            $projects = $this->projects->records($context)->whereNotIn('status', ['completed', 'cancelled']);
            $targets = (clone $projects)->where('manager_id', $context->membership->id)->where('target_on', '<=', $until);
            foreach ($targets->lazyById(100) as $item) {
                $record('project', $item->id, $item->target_on);
            }
            $tasks = $this->projects->tasks($context)->where('assignee_id', $context->membership->id)
                ->whereNotIn('status', ['done', 'cancelled'])->where('due_on', '<', $today)
                ->whereIn('project_id', $projects->select('erp_projects.id'));
            foreach ($tasks->lazyById(100) as $item) {
                $record('task', $item->id, $item->due_on);
            }
        }
        if (! $this->enterprise->allows($context)) {
            return $count;
        }
        $sources = $this->enterprise->sources($context);
        $finance = $this->access->allows($context, 'finance');
        foreach (array_keys($this->approvals->available($context, $sources)) as $kind) {
            $queue = $this->approvals->queue($context, [$kind], false)->when(! $context->branch, fn ($query) => $query->whereNull('approval.branch_id'));
            foreach ($queue->lazyById(100, 'approval.id', 'id') as $item) {
                $record('approval_'.$kind, $item->id, $today);
            }
        }
        if ($finance && $sources['accounting']) {
            $budgets = $this->budgets->revisions($context)->where('erp_budget_revisions.status', 'active')->where('budget.branch_id', $context->branch?->id)
                ->where('budget.starts_on', '<=', $today)->where('budget.ends_on', '>=', $today);
            foreach ($budgets->lazyById(100, 'erp_budget_revisions.id', 'id') as $budget) {
                if ($this->budgets->utilization($context, $budget)['warning']) {
                    $record('budget', $budget->id, $today);
                }
            }
        }
        if ($context->branch) {
            $this->operationalReminders($context, $sources, $finance, $today, $until, $record);
        }
        $reconciliation = $this->reconciliationKinds($sources);
        if ($context->branch && $reconciliation && $this->enterprise->healthAvailable($sources)) {
            $checks = $this->health->checks($context);
            foreach ($reconciliation as $card => $kind) {
                foreach ($checks[$card] ?? [] as $metric => $value) {
                    if ($value > 0 && preg_match('/differences|inconsistent|unmatched|failed|needs_reconciliation|needing_reconciliation|broken_/', $metric)) {
                        $record($kind, 0, $today);
                        break;
                    }
                }
            }
        }

        return $count;
    }

    private function operationalReminders(BusinessDataContext $context, array $sources, bool $finance, string $today, string $until, callable $record): void
    {
        $assets = $this->assets->records($context)->where('status', '!=', 'disposed');
        foreach (['maintenance' => 'maintenance_on', 'warranty' => 'warranty_until'] as $kind => $column) {
            foreach ((clone $assets)->whereBetween($column, [$today, $until])->lazyById(100) as $asset) {
                $record($kind, $asset->id, $asset->{$column});
            }
        }
        if ($finance) {
            $cutoff = today(Gst::TIMEZONE)->startOfMonth()->subDay();
            $month = $cutoff->copy()->startOfMonth()->toDateString();
            $reviews = $this->access->records($context, 'erp_depreciation_periods')->where('period_on', $month);
            if ($sources['accounting']) {
                foreach ((clone $reviews)->whereNull('journal_id')->where('reviewed_by', '!=', $context->membership->user_id)->lazyById(100) as $review) {
                    $record('depreciation_post', $review->id, $month);
                }
            }
            foreach ((clone $assets)->where('depreciates_on', '<=', $month)->whereNotIn('id', $reviews->select('asset_id'))->lazyById(100) as $asset) {
                if (($this->assets->schedule($asset, $cutoff->toDateString())[$month]['amount_minor'] ?? 0) > 0) {
                    $record('depreciation', $asset->id, $month);
                }
            }
        }
        if ($this->enterprise->procurementAvailable($sources)) {
            foreach ($this->procurement->warehouses($context)->get() as $warehouse) {
                if ($this->procurement->rows($context, $warehouse)->whereColumn('projected_milli', '<', 'reorder_milli')->exists()) {
                    $record('procurement', 0, $today);
                    break;
                }
            }
        }
    }

    private function reconciliationKinds(array $sources): array
    {
        return array_filter([
            'depreciation' => $sources['accounting'] ? 'reconcile_depreciation' : null,
            'sales_stock' => $sources['billing'] && $sources['inventory'] ? 'reconcile_sales_stock' : null,
            'pos' => $sources['billing'] && $sources['pos'] ? 'reconcile_pos' : null,
            'ecommerce' => $sources['billing'] && $sources['inventory'] && $sources['ecommerce'] ? 'reconcile_ecommerce' : null,
            'requisitions' => $sources['purchases'] && $sources['inventory'] ? 'reconcile_requisitions' : null,
        ]);
    }

    private function notify(BusinessDataContext $context, string $kind, int $subject, string $occurrence): int
    {
        $key = hash('sha256', implode(':', [$context->membership->id, $context->branch?->id ?? 0, $kind, $subject, $occurrence]));
        if ($this->access->business($context, 'erp_reminders')->where('dedup_key', $key)->exists()) {
            return 0;
        }
        $notification = $this->notifications->create('ERP reminder', type: 'info', module: 'erp', userId: $context->membership->user_id);
        if (! $notification) {
            return 0;
        }
        $this->access->saveNew($context, 'erp_reminders', [
            'branch_id' => $context->branch?->id, 'membership_id' => $context->membership->id, 'notification_id' => $notification->id,
            'kind' => $kind, 'subject_id' => $subject, 'dedup_key' => $key,
        ]);

        return 1;
    }

    private function dates(array $preferences): array
    {
        $today = today(Gst::TIMEZONE);

        return [$today->toDateString(), $today->copy()->addDays((int) $preferences['reminder_lead_days'])->toDateString()];
    }
}
