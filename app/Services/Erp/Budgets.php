<?php

namespace App\Services\Erp;

use App\Services\Accounting\AccountingPeriods;
use App\Services\Billing\BillingAmounts;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use stdClass;

final class Budgets
{
    public function __construct(
        private readonly OperationsAccess $access,
        private readonly EnterpriseAccess $enterprise,
        private readonly EnterpriseSettings $settings,
        private readonly AccountingPeriods $periods,
        private readonly PostedCosts $costs,
    ) {}

    public function centers(BusinessDataContext $context): Builder
    {
        return $this->access->records($context, 'erp_cost_centers');
    }

    public function revisions(BusinessDataContext $context): Builder
    {
        return $this->access->business($context, 'erp_budget_revisions')
            ->join('erp_budgets as budget', 'budget.id', '=', 'erp_budget_revisions.budget_id')
            ->join('erp_cost_centers as center', 'center.id', '=', 'budget.cost_center_id')
            ->when($context->branch, fn (Builder $rows) => $rows->where('budget.branch_id', $context->branch->id))
            ->select('erp_budget_revisions.*', 'center.name as center_name', 'budget.cost_center_id', 'budget.branch_id',
                'budget.starts_on', 'budget.ends_on');
    }

    public function center(BusinessDataContext $context, ?int $id, array $input): int
    {
        abort_unless($this->access->allows($context, 'operate'), 403);
        $existing = $id ? $this->centers($context)->find($id) ?? abort(404) : null;
        $tenant = $context->tenant()->id;
        $data = validator($input, [
            'code' => ['required', 'alpha_dash:ascii', 'max:40', Rule::unique('erp_cost_centers')->where('tenant_id', $tenant)->ignore($id)],
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:5000',
            'operator_id' => 'nullable|integer|min:1', 'parent_id' => 'nullable|integer|min:1', 'active' => 'required|boolean',
        ])->validate();
        $branch = $existing ? $existing->branch_id : $context->branch?->id;
        if ($operator = $data['operator_id'] ?? null) {
            $this->access->member($context, (int) $operator, $branch, 'operator_id');
        }
        for ($parent = $data['parent_id'] ?? null; $parent !== null; $parent = $ancestor->parent_id) {
            $ancestor = $this->centers($context)->where('branch_id', $branch)->find($parent);
            $this->access->ensure($ancestor && (int) $ancestor->id !== $id, 'parent_id', 'Choose a parent in the same scope without a circular hierarchy.');
        }

        $values = [...$data, 'branch_id' => $branch, 'operator_id' => $data['operator_id'] ?? null, 'parent_id' => $data['parent_id'] ?? null];
        if ($existing) {
            $this->centers($context)->where('id', $id)->update([...$values, 'updated_at' => now()]);
        } else {
            $id = $this->access->saveNew($context, 'erp_cost_centers', $values);
        }
        $this->access->audit($context, 'cost_center', $id, $existing ? 'updated' : 'created', $values);

        return $id;
    }

    public function prepare(BusinessDataContext $context, array $input, ?int $budgetId = null): int
    {
        abort_unless($this->access->allows($context, 'enterprise'), 403);
        $data = validator($input, [
            'center_id' => 'required|integer|min:1', 'year' => 'required|integer|between:1900,9998',
            'allocations' => 'required|array|min:1|max:100',
            'allocations.*.category' => 'required|string|max:100',
            'allocations.*.interval' => 'required|in:annual,quarter,month',
            'allocations.*.period' => 'nullable|integer|between:1,12',
            'allocations.*.amount_minor' => 'required|integer|between:1,999999999999',
            'allocations.*.account_id' => 'nullable|integer|min:1',
            'allocations.*.expense_category_id' => 'nullable|integer|min:1',
        ])->validate();
        $center = $this->centers($context)->where('active', true)->find($data['center_id']) ?? abort(404);
        $scopes = $this->access->records($context, 'erp_budgets')->where('cost_center_id', $center->id);
        $budget = $budgetId ? (clone $scopes)->find($budgetId) ?? abort(404) : null;
        if ($budget) {
            $this->access->ensure((int) substr($budget->starts_on, 0, 4) === (int) $data['year'], 'year', 'Use the original budget financial year.');
        } else {
            $sources = $this->enterprise->sources($context);
            $month = $sources['accounting'] ? $this->periods->settings($context->tenant()->id)?->year_start_month : null;
            $start = Carbon::create((int) $data['year'], (int) ($month ?? $this->settings->get($context)['budget_fiscal_month']), 1)->startOfDay();
            $end = $start->copy()->addYear()->subDay();
            $this->access->ensure(! (clone $scopes)->where('starts_on', '<=', $end->toDateString())
                ->where('ends_on', '>=', $start->toDateString())->exists(), 'year', 'This cost center already has a budget overlapping the selected year.');
            $budgetId = $this->access->saveNew($context, 'erp_budgets', [
                'branch_id' => $center->branch_id, 'cost_center_id' => $center->id,
                'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(),
            ]);
        }
        $revisions = $this->access->business($context, 'erp_budget_revisions')->where('budget_id', $budgetId);
        $this->access->ensure(! (clone $revisions)->whereIn('status', ['draft', 'in_review', 'approved'])->exists(), 'budget',
            'Complete or withdraw the existing open revision first.');
        $version = (int) $revisions->max('version') + 1;
        $revision = $this->access->saveNew($context, 'erp_budget_revisions', [
            'budget_id' => $budgetId, 'version' => $version, 'prepared_by' => $context->membership->user_id,
        ]);

        DB::table('erp_budget_allocations')->insert($this->allocations($context, $center->branch_id, $revision, $data['allocations']));
        $this->access->audit($context, 'budget', $revision, 'prepared');

        return $revision;
    }

    public function transition(BusinessDataContext $context, int $id, string $action, ?string $reason = null): void
    {
        $revision = $this->revisions($context)->where('erp_budget_revisions.id', $id)->first() ?? abort(404);
        $actor = $context->membership->user_id;
        $finance = $this->access->allows($context, 'finance');
        $preparer = (int) $revision->prepared_by === $actor;
        $status = match ($action) {
            'submit' => $preparer && $revision->status === 'draft' ? 'in_review' : null,
            'withdraw' => ($preparer || $finance) && in_array($revision->status, ['draft', 'in_review', 'approved'], true) ? 'withdrawn' : null,
            'approved', 'rejected' => $finance && ! $preparer && $revision->status === 'in_review' ? $action : null,
            'activate' => $finance && $revision->status === 'approved' ? 'active' : null,
            default => null,
        };
        abort_unless($status, 409, 'This action is unavailable for the current revision.');
        $rows = $this->access->business($context, 'erp_budget_revisions');
        $values = ['status' => $status, 'updated_at' => now()];
        if ($status === 'in_review') {
            $values['submitted_at'] = now();
        }
        if (in_array($status, ['approved', 'rejected'], true)) {
            $this->access->ensure(filled($reason), 'reason', 'Record a decision reason.');
            $values = [...$values, 'decided_at' => now(), 'decided_by' => $actor, 'decision_reason' => $reason];
        }
        if ($status === 'active') {
            $active = (clone $rows)->where('budget_id', $revision->budget_id)->where('status', 'active');
            if ($previous = (clone $active)->value('id')) {
                $active->update(['status' => 'superseded', 'updated_at' => now()]);
                $this->access->audit($context, 'budget', $previous, 'superseded', ['successor_id' => $id]);
            }
            $values['activated_at'] = now();
        }
        $rows->where('id', $id)->update($values);
        $this->access->audit($context, 'budget', $id, $status, ['previous' => $revision->status, 'reason' => $reason]);
    }

    public function allocate(BusinessDataContext $context, int $centerId, int $lineId): void
    {
        abort_unless($this->access->allows($context, 'finance'), 403);
        $center = $this->centers($context)->where('active', true)->find($centerId) ?? abort(404);
        $line = $this->costs->lines($context)->where('line.id', $lineId)
            ->where('accounting_journals.branch_id', $center->branch_id)->first(['line.id']);
        abort_unless($line, 404);
        $existing = $this->access->business($context, 'erp_cost_allocations')->where('line_id', $lineId)->first();
        abort_if($existing && (int) $existing->cost_center_id !== $centerId, 409, 'This posted line is already allocated.');
        if (! $existing) {
            $this->access->saveNew($context, 'erp_cost_allocations', [
                'cost_center_id' => $centerId, 'line_id' => $lineId, 'actor_id' => $context->membership->user_id,
            ]);
            $this->access->audit($context, 'cost_center', $centerId, 'allocated', ['line_id' => $lineId]);
        }
    }

    public function actuals(BusinessDataContext $context, ReportingWindow $window): Builder
    {
        $rows = $this->costs->lines($context)->leftJoin('erp_cost_allocations as allocation', fn ($join) => $join
            ->on('allocation.line_id', '=', 'line.id')->on('allocation.tenant_id', '=', 'line.tenant_id'));
        $window->filterDates($rows, 'accounting_journals.journal_date');

        return $rows;
    }

    public function allocateCommitment(BusinessDataContext $context, int $centerId, int $lineId): void
    {
        abort_unless($this->access->allows($context, 'finance') && $this->enterprise->sources($context)['purchase_costs'], 403);
        $center = $this->centers($context)->where('active', true)->find($centerId) ?? abort(404);
        $line = $this->purchaseLines($context)->where('purchase_order_lines.id', $lineId)->where('orders.branch_id', $center->branch_id)
            ->whereIn('orders.status', ['confirmed', 'partially_received'])->first(['purchase_order_lines.order_id']);
        abort_unless($line, 404);
        $existing = $this->access->business($context, 'erp_commitment_allocations')->where('line_id', $lineId)->first();
        abort_if($existing && (int) $existing->cost_center_id !== $centerId, 409, 'This purchase line is already allocated.');
        if (! $existing) {
            $this->access->saveNew($context, 'erp_commitment_allocations', [
                'cost_center_id' => $centerId, 'order_id' => $line->order_id, 'line_id' => $lineId, 'actor_id' => $context->membership->user_id,
            ]);
            $this->access->audit($context, 'cost_center_commitment', $centerId, 'allocated', ['line_id' => $lineId]);
        }
    }

    private function commitments(BusinessDataContext $context, int $center, ReportingWindow $window): int
    {
        $rows = $this->purchaseLines($context)->join('erp_commitment_allocations as allocation', 'allocation.line_id', '=', 'purchase_order_lines.id')
            ->where('allocation.cost_center_id', $center)->whereIn('orders.status', ['confirmed', 'partially_received'])
            ->whereColumn('purchase_order_lines.quantity_milli', '>', 'purchase_order_lines.received_milli')
            ->select('purchase_order_lines.id', 'purchase_order_lines.quantity_milli', 'purchase_order_lines.received_milli', 'purchase_order_lines.taxable_minor');
        $window->filterDates($rows, 'orders.ordered_on');
        $total = 0;
        foreach ($rows->lazyById(250, 'purchase_order_lines.id', 'id') as $line) {
            $quantity = (int) $line->quantity_milli;
            $total += BillingAmounts::ratio((int) $line->taxable_minor, $quantity - (int) $line->received_milli, $quantity);
        }

        return $total;
    }

    private function purchaseLines(BusinessDataContext $context): Builder
    {
        return $this->access->business($context, 'purchase_order_lines')->join('purchase_orders as orders',
            fn ($join) => $join->on('orders.id', '=', 'purchase_order_lines.order_id')->on('orders.tenant_id', '=', 'purchase_order_lines.tenant_id'))
            ->when($context->branch, fn ($rows) => $rows->where('orders.branch_id', $context->branch->id));
    }

    public function allocationsFor(BusinessDataContext $context, stdClass $revision, bool $mappings = false): Builder
    {
        $columns = ['category', 'month', 'amount_minor'];
        if ($mappings) {
            $columns = [...$columns, 'account_id', 'expense_category_id'];
        }

        return $this->access->business($context, 'erp_budget_allocations')->where('revision_id', $revision->id)->select($columns);
    }

    public function utilization(BusinessDataContext $context, stdClass $revision, ?ReportingWindow $window = null): array
    {
        $from = max($revision->starts_on, $window?->from ?? $revision->starts_on);
        $to = min($revision->ends_on, $window?->to ?? $revision->ends_on);
        $window = new ReportingWindow($from, $to, null);
        $start = Carbon::parse($revision->starts_on);
        $startMonth = $from <= $to ? (int) $start->diffInMonths(Carbon::parse($from)->startOfMonth()) + 1 : 13;
        $endMonth = $startMonth === 13 ? 0 : (int) $start->diffInMonths(Carbon::parse($to)->startOfMonth()) + 1;
        $planned = (int) $this->allocationsFor($context, $revision)->whereBetween('month', [$startMonth, $endMonth])->sum('amount_minor');
        $sources = $this->enterprise->sources($context);
        $authorized = $sources['accounting'];
        $actual = $authorized ? (int) $this->actuals($context, $window)->where('allocation.cost_center_id', $revision->cost_center_id)->sum('line.amount_minor') : null;
        $committed = $sources['purchase_costs'] ? $this->commitments($context, (int) $revision->cost_center_id, $window) : null;
        $percent = $authorized && $planned > 0 ? round($actual / $planned * 100, 2) : null;

        return [
            'planned_minor' => $planned, 'actual_minor' => $actual, 'open_commitment_minor' => $committed,
            'remaining_minor' => $authorized ? $planned - $actual : null,
            'remaining_after_commitments_minor' => $authorized && $committed !== null ? $planned - $actual - $committed : null,
            'favorable_variance_minor' => $authorized ? max(0, $planned - $actual) : null,
            'unfavorable_variance_minor' => $authorized ? max(0, $actual - $planned) : null,
            'utilization_percent' => $percent,
            'warning' => $percent !== null && $percent >= $this->settings->get($context)['budget_warning_percent'],
        ];
    }

    public function categoryUtilization(BusinessDataContext $context, stdClass $revision): array
    {
        $sources = $this->enterprise->sources($context);
        $plan = $this->allocationsFor($context, $revision, $sources['accounting'])
            ->groupBy('category', ...($sources['accounting'] ? ['account_id', 'expense_category_id'] : []))
            ->select('category', ...($sources['accounting'] ? ['account_id', 'expense_category_id'] : []))
            ->selectRaw('SUM(amount_minor) AS planned_minor')->orderBy('category')->get();
        $rows = [];
        $mapped = [];
        foreach ($plan as $category) {
            $rows[$category->category] = ['planned_minor' => (int) $category->planned_minor, 'actual_minor' => $sources['accounting'] ? 0 : null];
            if (($category->account_id ?? null) && (! $category->expense_category_id || $sources['expenses'])) {
                $mapped[$category->account_id.':'.($category->expense_category_id ?? '')] = $category->category;
            }
        }
        if (! $sources['accounting']) {
            return $rows;
        }

        $rows['Unmapped posted costs'] = ['planned_minor' => 0, 'actual_minor' => 0];
        $actual = $this->actuals($context, new ReportingWindow($revision->starts_on, $revision->ends_on, null))
            ->where('allocation.cost_center_id', $revision->cost_center_id)
            ->groupBy('line.account_id')->select('line.account_id')->selectRaw('SUM(line.amount_minor) AS actual_minor');
        if ($sources['expenses']) {
            $actual->leftJoin('accounting_documents as document', fn ($join) => $join->on('document.tenant_id', '=', 'line.tenant_id')
                ->on('document.journal_id', '=', DB::raw('COALESCE(original.id, accounting_journals.id)'))->where('document.kind', 'expense'))
                ->groupBy('document.category_id')->addSelect('document.category_id');
        }
        foreach ($actual->get() as $line) {
            $category = $mapped[$line->account_id.':'.($line->category_id ?? '')] ?? $mapped[$line->account_id.':'] ?? 'Unmapped posted costs';
            $rows[$category]['actual_minor'] += (int) $line->actual_minor;
        }

        return $rows;
    }

    private function allocations(BusinessDataContext $context, ?int $branch, int $revision, array $input): array
    {
        $rows = [];
        $mappings = [];
        $categories = [];
        $sources = $this->enterprise->sources($context);
        foreach ($input as $allocation) {
            $category = trim($allocation['category']);
            $key = mb_strtolower($category);
            $this->access->ensure($key !== 'unmapped posted costs', 'allocations', 'Choose another category name.');
            $category = $categories[$key] ??= $category;
            $account = isset($allocation['account_id']) ? (int) $allocation['account_id'] : null;
            $expense = isset($allocation['expense_category_id']) ? (int) $allocation['expense_category_id'] : null;
            if ($expense) {
                abort_unless($sources['expenses'] && $sources['accounting'], 403);
                $expenseAccount = $this->access->business($context, 'accounting_categories')->where('kind', 'expense')->where('active', true)
                    ->where('id', $expense)->value('account_id');
                $this->access->ensure($expenseAccount && (! $account || $account === (int) $expenseAccount),
                    'allocations', 'Use the source expense category’s mapped expense account.');
                $account = (int) $expenseAccount;
            }
            if ($account) {
                abort_unless($sources['accounting'], 403);
                $exists = $this->access->business($context, 'accounting_accounts')->where('id', $account)->where('active', true)->where('postable', true)->whereIn('classification', ['expense', 'cost_of_sales'])
                    ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch))->exists();
                $this->access->ensure($exists, 'allocations', 'Select an active expense posting account in this business and branch.');
            }
            $mapping = [$account, $expense];
            $this->access->ensure(! isset($mappings[$key]) || $mappings[$key] === $mapping, 'allocations', 'Keep a single mapping per budget category.');
            $this->access->ensure(! $account || ! in_array($mapping, array_diff_key($mappings, [$key => true]), true),
                'allocations', 'Use each specific Accounting mapping in only one budget category.');
            $mappings[$key] = $mapping;
            $period = (int) ($allocation['period'] ?? 1);
            [$first, $months] = match ($allocation['interval']) {
                'annual' => [1, 12],
                'quarter' => [($period - 1) * 3 + 1, 3],
                'month' => [$period, 1],
            };
            $this->access->ensure($first + $months <= 13, 'allocations', 'Choose a valid fiscal month or quarter.');
            $amount = (int) $allocation['amount_minor'];
            for ($index = 0; $index < $months; $index++) {
                $month = $first + $index;
                $unique = $key.'|'.$month;
                $this->access->ensure(! isset($rows[$unique]), 'allocations', 'A category may have only one allocation per fiscal month.');
                $rows[$unique] = [
                    'tenant_id' => $context->tenant()->id, 'revision_id' => $revision, 'category' => $category,
                    'month' => $month, 'amount_minor' => intdiv($amount, $months) + (int) ($index < $amount % $months),
                    'account_id' => $account, 'expense_category_id' => $expense,
                ];
            }
        }

        return array_values($rows);
    }
}
