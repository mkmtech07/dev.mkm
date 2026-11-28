<?php

namespace App\Services\Erp;

use App\Enums\BusinessRole;
use App\Services\Accounting\AccountingAccess;
use App\Services\Accounting\AccountingPeriods;
use App\Services\BusinessDataContext;
use App\Services\Hr\Attendance;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Leave;
use App\Services\Inventory\InventoryAccess;
use App\Services\Payroll\PayrollAccess;
use App\Services\Pos\PosAccess;
use App\Services\Pos\PosCheckout;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ApprovalInbox
{
    public const LABELS = [
        'leave' => 'HR leave requests',
        'attendance' => 'HR attendance corrections',
        'expense' => 'Expense drafts',
        'payroll' => 'Reviewed payroll runs',
        'financing' => 'Employee financing requests',
        'budget' => 'Budget revisions',
        'depreciation' => 'Reviewed depreciation',
        'purchase' => 'Purchase order drafts',
        'requisition' => 'Purchase requisitions',
        'pos_discount' => 'POS discount requests',
    ];

    private const HR_TABLES = ['leave' => 'hr_leave_requests', 'attendance' => 'hr_attendance_corrections'];

    public function __construct(
        private readonly HrAccess $hr,
        private readonly Leave $leave,
        private readonly Attendance $attendance,
        private readonly AccountingAccess $accounting,
        private readonly AccountingPeriods $periods,
        private readonly PayrollAccess $payroll,
        private readonly Budgets $budgets,
        private readonly OperationsAccess $operations,
        private readonly InventoryAccess $inventory,
        private readonly PosAccess $pos,
        private readonly PosCheckout $checkout,
    ) {}

    public function available(BusinessDataContext $context, array $sources): array
    {
        $kinds = [];
        if ($sources['hr']) {
            $kinds = array_keys(self::HR_TABLES);
        }
        if ($sources['expenses']) {
            $kinds[] = 'expense';
        }
        if ($sources['payroll'] && $context->membership->hasBusinessWideAccess()) {
            $kinds[] = 'payroll';
            $kinds[] = 'financing';
        }
        if (Schema::hasTable('erp_budget_revisions') && $this->operations->allows($context, 'finance')) {
            if ($this->budgets->revisions($context)->whereNotNull('submitted_at')->exists()) {
                $kinds[] = 'budget';
            }
            if ($sources['accounting'] && $this->operations->records($context, 'erp_depreciation_periods')->exists()) {
                $kinds[] = 'depreciation';
            }
        }
        if ($sources['purchases'] && $sources['inventory'] && $context->branch && $this->inventory->allows($context, 'orders')) {
            $kinds[] = 'purchase';
            if (Schema::hasTable('erp_purchase_requisitions')) {
                $kinds[] = 'requisition';
            }
        }
        if ($sources['pos'] && $this->pos->allows($context, 'manage')) {
            $kinds[] = 'pos_discount';
        }

        return array_intersect_key(self::LABELS, array_flip($kinds));
    }

    public function queue(BusinessDataContext $context, array $kinds, bool $history): ?Builder
    {
        $union = null;
        foreach ($kinds as $kind) {
            $rows = match ($kind) {
                'leave', 'attendance' => $this->hrRows($context, $kind, $history),
                'expense' => $this->expenseRows($context, $history),
                'financing' => $this->financingRows($context, $history),
                'payroll' => $this->payrollRows($context, $history),
                'budget' => $this->budgetRows($context, $history),
                'depreciation' => $this->depreciationRows($context, $history),
                'purchase', 'requisition' => $this->procurementRows($context, $kind, $history),
                'pos_discount' => $this->posRows($context, $history),
            };
            $rows->selectRaw('? AS kind', [$kind]);
            $union = $union ? $union->unionAll($rows) : $rows;
        }

        return $union ? DB::query()->fromSub($union, 'approval')
            ->leftJoin('tenant_branches as branch', fn ($join) => $join->on('branch.id', '=', 'approval.branch_id')
                ->where('branch.tenant_id', $context->tenant()->id))
            ->select('approval.*', 'branch.name as branch_name') : null;
    }

    public function decide(BusinessDataContext $context, array $sources, string $kind, int $id, string $decision, string $reason): void
    {
        if ($kind === 'pos_discount') {
            abort_unless($sources['pos'] && $this->pos->allows($context, 'manage') && $context->branch, 403);
            abort_unless($decision === 'approved', 422, 'Use the native POS approval action.');
            $approval = $this->pos->records($context, 'pos_discount_approvals')->lockForUpdate()->find($id) ?? abort(404);
            abort_if($approval->approved_at || (int) $approval->requested_by === $context->membership->user_id, 409);
            $this->checkout->approve($context, $id);

            return;
        }
        if ($kind === 'budget') {
            abort_unless($this->operations->allows($context, 'finance'), 403);
            $this->budgets->transition($context, $id, $decision, $reason);

            return;
        }
        abort_unless($sources['hr'] && isset(self::HR_TABLES[$kind]), 403);
        match ($kind) {
            'leave' => $this->leave->decide($context, $id, $decision, $reason),
            'attendance' => $this->attendance->decide($context, $id, $decision, $reason),
        };
    }

    private function posRows(BusinessDataContext $context, bool $history): Builder
    {
        $rows = $this->pos->records($context, 'pos_discount_approvals')
            ->selectRaw("pos_discount_approvals.id, pos_discount_approvals.branch_id,
                CASE WHEN approved_at IS NULL THEN 'pending' ELSE 'approved' END AS status,
                pos_discount_approvals.created_at AS opened_at, approved_at AS decided_at, NULL AS note, NULL AS due_on");
        if ($history) {
            return $rows->whereNotNull('approved_at');
        }

        return $rows->join('pos_shifts as shift', fn ($join) => $join->on('shift.id', '=', 'pos_discount_approvals.shift_id')
            ->on('shift.tenant_id', '=', 'pos_discount_approvals.tenant_id')->on('shift.branch_id', '=', 'pos_discount_approvals.branch_id'))
            ->whereNull('shift.closed_at')->whereNull('approved_at')->where('requested_by', '!=', $context->membership->user_id);
    }

    private function budgetRows(BusinessDataContext $context, bool $history): Builder
    {
        $rows = $this->budgets->revisions($context)->select([])
            ->selectRaw('erp_budget_revisions.id, budget.branch_id, erp_budget_revisions.status, submitted_at AS opened_at,
                decided_at, decision_reason AS note, NULL AS due_on');

        return $history ? $rows->whereNotNull('decided_at') : $rows->where('erp_budget_revisions.status', 'in_review')
            ->where('prepared_by', '!=', $context->membership->user_id);
    }

    private function depreciationRows(BusinessDataContext $context, bool $history): Builder
    {
        $rows = $this->operations->records($context, 'erp_depreciation_periods')->selectRaw(
            "id, branch_id, CASE WHEN journal_id IS NULL THEN 'reviewed' ELSE 'posted' END AS status, created_at AS opened_at,
            posted_at AS decided_at, NULL AS note, NULL AS due_on"
        );

        return $history ? $rows->whereNotNull('journal_id') : $rows->whereNull('journal_id')
            ->where('reviewed_by', '!=', $context->membership->user_id);
    }

    private function procurementRows(BusinessDataContext $context, string $kind, bool $history): Builder
    {
        if ($kind === 'requisition') {
            $rows = $this->operations->records($context, 'erp_purchase_requisitions')
                ->selectRaw("id, branch_id, CASE WHEN purchase_order_id IS NULL THEN 'requested' ELSE 'converted' END AS status,
                    created_at AS opened_at, converted_at AS decided_at, NULL AS note, NULL AS due_on");

            return $history ? $rows->whereNotNull('purchase_order_id') : $rows->whereNull('purchase_order_id');
        }

        $rows = $this->inventory->records($context, 'purchase_orders')->where('status', 'draft')
            ->selectRaw('id, branch_id, status, created_at AS opened_at, NULL AS decided_at, NULL AS note, NULL AS due_on');

        return $history ? $rows->whereRaw('1 = 0') : $rows;
    }

    private function hrRows(BusinessDataContext $context, string $kind, bool $history): Builder
    {
        $table = self::HR_TABLES[$kind];
        $rows = $this->hr->records($context, $table);
        if ($history) {
            $rows->whereNotNull('decided_at');
        } else {
            $ownEmployee = $this->hr->business($context, 'hr_employee_memberships')
                ->where('membership_id', $context->membership->id)->select('employee_id');
            $rows->where('status', 'pending')->where('requested_by', '!=', $context->membership->user_id)
                ->whereNotIn('employee_id', $ownEmployee);
        }

        return $rows->selectRaw('id, branch_id, status, created_at AS opened_at, decided_at, decision_reason AS note, NULL AS due_on');
    }

    private function expenseRows(BusinessDataContext $context, bool $history): Builder
    {
        $rows = $this->accounting->records($context, 'accounting_documents')->where('kind', 'expense');
        if ($history) {
            $rows->whereNotNull('approved_at');
        } else {
            $settings = $this->periods->settings($context->tenant()->id);
            $rows->where('status', 'draft')->whereNotNull('branch_id');
            if (! $settings?->initialized_at) {
                $rows->whereRaw('1 = 0');
            } elseif ($context->membership->role === BusinessRole::Manager) {
                $rows->where('total_minor', '<=', $settings->manager_approval_minor)->where('created_by', '!=', $context->membership->user_id);
            }
        }

        return $rows->selectRaw('id, branch_id, status, created_at AS opened_at, approved_at AS decided_at, NULL AS note, due_on');
    }

    private function financingRows(BusinessDataContext $context, bool $history): Builder
    {
        $rows = $this->payroll->scoped($context, 'payroll_financing');
        $rows->selectRaw('id, branch_id, status, created_at AS opened_at');
        if ($history) {
            $audit = $this->payroll->business($context, 'payroll_audit')->where('subject', 'financing')
                ->whereIn('action', ['approved', 'rejected', 'cancelled'])->whereColumn('subject_id', 'payroll_financing.id');
            $rows->whereExists((clone $audit)->selectRaw('1'))
                ->selectSub($audit->latest('id')->select('created_at')->limit(1), 'decided_at');
        } else {
            $rows->where('status', 'requested')->where('requested_by', '!=', $context->membership->user_id)->selectRaw('NULL AS decided_at');
        }

        return $rows->selectRaw('NULL AS note, NULL AS due_on');
    }

    private function payrollRows(BusinessDataContext $context, bool $history): Builder
    {
        $rows = $this->payroll->scoped($context, 'payroll_runs');
        $audit = $this->payroll->business($context, 'payroll_audit')->where('subject', 'run')
            ->whereColumn('subject_id', 'payroll_runs.id');
        $rows->selectRaw('id, branch_id, status')
            ->selectSub((clone $audit)->where('action', 'reviewed')->latest('id')->select('created_at')->limit(1), 'opened_at');
        if ($history) {
            $approved = (clone $audit)->where('action', 'approved');
            $rows->whereExists((clone $approved)->selectRaw('1'))->selectSub($approved->latest('id')->select('created_at')->limit(1), 'decided_at');
        } else {
            $rows->where('status', 'reviewed')->selectRaw('NULL AS decided_at');
        }

        return $rows->selectRaw('NULL AS note, NULL AS due_on');
    }
}
