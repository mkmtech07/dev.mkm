<?php

namespace App\Services\Erp;

use App\Services\Accounting\FinancialReports;
use App\Services\BusinessDataContext;
use App\Services\Crm\CrmAccess;
use App\Services\Ecommerce\StoreAccess;
use App\Services\Inventory\InventoryAccess;
use App\Services\Payroll\PayrollReports;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EnterpriseReports
{
    // Label, source permission (when required), and calculation policy.
    public const CATALOG = [
        'branches' => ['Branch performance', 'billing', 'Issued value excluding tax, less credits in the date window. Each Billing invoice counts once.'],
        'sales' => ['Sales trends', 'billing', 'Issued Billing invoices and credits by document date, excluding tax.'],
        'products' => ['Product profitability', 'inventory_costs', 'Issued product lines less Billing credits and recorded stock cost. Physical returns restore recorded stock cost on their movement date. Missing sale costs leave margin unavailable.'],
        'turnover' => ['Inventory turnover', 'inventory_costs', 'Recorded net inventory sale cost divided by average stock value at the window endpoints.'],
        'slow' => ['Slow-moving inventory', 'inventory', 'Positive current stock with no recorded sale movement in the selected window.'],
        'procurement' => ['Procurement trends', 'purchases', 'Orders by order date and current status. Amounts require purchase finance access.'],
        'suppliers' => ['Supplier performance', 'purchases', 'Orders with a target date, completed receipts, and orders fully received by target.'],
        'customers' => ['Customer purchasing trends', 'billing', 'Existing customers grouped by issued orders and credits dated in the window.'],
        'receivables' => ['Customer receivable aging', 'billing', 'Current outstanding Billing balances for invoices issued in the window, aged as of today.'],
        'payables' => ['Supplier payable aging', 'purchase_costs', 'Current outstanding purchase balances for invoices issued in the window, aged from invoice date.'],
        'expenses' => ['Expense trends', 'accounting', 'Visible posted expense and cost-of-sales lines, including signed reversals.'],
        'budgets' => ['Budget versus actual', null, 'Active budgets. A partial month includes its full plan and uses the actuals in the selected days.'],
        'centers' => ['Cost center utilization', 'accounting', 'Visible posted expenditure assigned explicitly to a cost center, with a separate unallocated group.'],
        'cost-lines' => ['Posted cost allocations', 'accounting', 'Visible posted expense lines and their explicit cost center assignment.'],
        'project-finances' => ['Project financial summary', null, 'Invoices, credits and explicitly attributed journal lines. Cost coverage may be incomplete.'],
        'projects' => ['Project progress', null, 'Mean progress of non-cancelled tasks for projects with target dates in the window.'],
        'tasks' => ['Task progress', null, 'Current task progress for tasks with due dates in the window.'],
        'assets' => ['Asset register', null, 'Current register for assets acquired in the window. Financial values require ERP finance access.'],
        'maintenance' => ['Asset maintenance', null, 'Recorded maintenance events dated in the window.'],
        'depreciation' => ['Depreciation and net book value', null, 'Calculated straight-line charge during the window and calculated book value at its end.'],
        'payroll' => ['Payroll cost summary', 'payroll', 'Employer cost from active finalized statements by payroll period, excluding reversals.'],
        'crm' => ['CRM conversion performance', 'crm', 'Closed opportunities by pipeline, with a win rate over won and lost opportunities.'],
        'fulfillment' => ['E-commerce fulfillment', 'ecommerce', 'Current fulfillment states for online orders created in the window.'],
    ];

    public function __construct(
        private readonly EnterpriseAccess $enterprise,
        private readonly OperationsAccess $operations,
        private readonly InventoryAccess $inventory,
        private readonly FinancialReports $accounting,
        private readonly PostedCosts $costs,
        private readonly Budgets $budgets,
        private readonly FixedAssets $assets,
        private readonly ProjectFinances $projectFinances,
        private readonly PayrollReports $payroll,
        private readonly CrmAccess $crm,
        private readonly StoreAccess $store,
    ) {}

    public function available(BusinessDataContext $context): array
    {
        $sources = $this->enterprise->sources($context);

        return array_filter(self::CATALOG, function (array $report, string $key) use ($sources, $context): bool {
            return ($report[1] === null || $sources[$report[1]])
                && ($key !== 'products' || $sources['billing'])
                && (! in_array($key, ['project-finances', 'depreciation'], true) || $this->operations->allows($context, 'finance'));
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** The query sets explicit output columns. The optional projection completes per-record measures. */
    public function report(BusinessDataContext $context, string $key, ReportingWindow $window, array $filters): array
    {
        abort_unless(isset($this->available($context)[$key]), 403);
        $table = fn (string $name) => $this->operations->records($context, $name);
        $date = function (Builder $query, string $column) use ($window): Builder {
            $window->filterDates($query, $column);

            return $query;
        };
        $scoped = fn (Builder $query, string $column) => $query->when($filters['warehouse'] ?? null, fn ($rows, $id) => $rows->where($column, $id));
        $project = fn (Builder $query, string $column) => $query->when($filters['project'] ?? null, fn ($rows, $id) => $rows->where($column, $id));
        $status = fn (Builder $query, string $column) => $query->when($filters['status'] ?? null, fn ($rows, $value) => $rows->where($column, $value));
        $category = fn (Builder $query, string $column) => $query->when($filters['category'] ?? null, fn ($rows, $id) => $rows->where($column, $id));
        $assetRows = fn () => $status($category($table('erp_assets'), 'category_id'), 'status');
        $projectRows = fn () => $status($project($table('erp_projects'), 'id'), 'status');

        return match ($key) {
            'branches', 'sales', 'customers' => [$this->sales($context, $window, $key)],
            'products' => [$this->products($context, $window, $filters), fn ($row) => $this->productMargin($row)],
            'turnover' => [$this->turnover($context, $window, $filters), fn ($row) => $this->turnoverRatio($row)],
            'slow' => [$this->slow($context, $window, $filters)],
            'procurement' => [$status($scoped($date($this->inventory->records($context, 'purchase_orders'), 'ordered_on'), 'warehouse_id'), 'status')
                ->groupBy('ordered_on', 'status')->orderBy('ordered_on')->orderBy('status')->select('ordered_on', 'status')
                ->selectRaw('COUNT(*) AS orders')->when($this->enterprise->sources($context)['purchase_costs'], fn ($query) => $query->selectRaw('SUM(taxable_minor) AS order_ex_tax_minor'))],
            'suppliers' => [$this->suppliers($context, $window, $filters)],
            'receivables', 'payables' => [$this->accounting->outstanding($context, $key === 'receivables' ? 'customer' : 'supplier', ['from' => $window->from, 'to' => $window->to])],
            'expenses' => [$this->budgets->actuals($context, $window)->groupBy('accounting_journals.journal_date', 'account.id', 'account.name')
                ->orderBy('accounting_journals.journal_date')->orderBy('account.id')->select('accounting_journals.journal_date', 'account.name as account')
                ->selectRaw('SUM(line.amount_minor) AS posted_minor')],
            'cost-lines' => [$this->budgets->actuals($context, $window)->orderBy('line.id')->select('line.id as line_id', 'accounting_journals.journal_date',
                'accounting_journals.number as journal', 'account.name as account', 'line.amount_minor', 'allocation.cost_center_id')],
            'centers' => [$this->budgets->actuals($context, $window)->leftJoin('erp_cost_centers as center', 'center.id', '=', 'allocation.cost_center_id')
                ->groupBy('center.id', 'center.name')->orderBy('center.id')->selectRaw("COALESCE(center.name, 'Unallocated') AS cost_center,
                    COUNT(*) AS posted_lines, SUM(line.amount_minor) AS posted_minor")],
            'budgets' => [$this->budgets->revisions($context)->where('erp_budget_revisions.status', 'active')
                ->where('budget.starts_on', '<=', $window->to)->where('budget.ends_on', '>=', $window->from)->orderBy('erp_budget_revisions.id'),
                fn ($row) => ['revision_id' => $row->id, 'cost_center' => $row->center_name, ...$this->budgets->utilization($context, $row, $window)]],
            'project-finances' => [$project($table('erp_projects'), 'id')->orderBy('id'),
                fn ($row) => ['code' => $row->code, 'project' => $row->name, ...$this->projectFinances->summary($context, $row, $window)]],
            'projects' => [$date($projectRows(), 'target_on')->orderBy('erp_projects.id')
                ->leftJoinSub($this->operations->business($context, 'erp_tasks')->where('status', '!=', 'cancelled')
                    ->groupBy('project_id')->selectRaw('project_id, COUNT(*) AS tasks, AVG(progress) AS progress'), 'stats', 'stats.project_id', '=', 'erp_projects.id')
                ->select('erp_projects.code', 'erp_projects.name', 'erp_projects.status', 'erp_projects.target_on')
                ->selectRaw('COALESCE(stats.tasks, 0) AS tasks, ROUND(COALESCE(stats.progress, 0)) AS progress_percent')],
            'tasks' => [$date($status($project($this->operations->business($context, 'erp_tasks')
                ->joinSub($table('erp_projects')->select('id', 'code'), 'project', 'project.id', '=', 'erp_tasks.project_id'), 'project.id'), 'erp_tasks.status'), 'erp_tasks.due_on')
                ->orderBy('erp_tasks.id')->select('project.code as project', 'erp_tasks.title', 'erp_tasks.status', 'erp_tasks.due_on', 'erp_tasks.progress')],
            'assets' => [$date($assetRows(), 'acquired_on')->orderBy('id')->select('code', 'name', 'branch_id', 'location', 'status', 'condition', 'acquired_on', 'warranty_until')
                ->when($this->operations->allows($context, 'finance'), fn ($rows) => $rows->addSelect('cost_minor', 'residual_minor'))],
            'maintenance' => [$date($this->operations->business($context, 'erp_asset_events')->where('action', 'maintenance')
                ->joinSub($assetRows()->select('id', 'code', 'name'), 'asset', 'asset.id', '=', 'erp_asset_events.asset_id'), 'erp_asset_events.event_on')
                ->orderBy('erp_asset_events.event_on')->orderBy('erp_asset_events.id')->select('asset.code', 'asset.name', 'erp_asset_events.event_on')],
            'depreciation' => [$assetRows()->where('acquired_on', '<=', $window->to)->orderBy('id'), fn ($asset) => $this->depreciation($asset, $window)],
            'payroll' => [$date(DB::query()->fromSub($this->payroll->statements($context, active: true), 'payroll'), 'period')
                ->when($filters['department'] ?? null, fn ($query, $id) => $query->where('department_id', $id))
                ->groupBy('period', 'branch_id')->orderBy('period')->orderBy('branch_id')
                ->select('period', 'branch_id')->selectRaw('COUNT(*) AS statements, SUM(cost_minor) AS employer_cost_minor')],
            'crm' => [$this->crm($context, $window)],
            'fulfillment' => [$this->store->orders($context)->where('created_at', '>=', $window->timestamps()[0])->where('created_at', '<', $window->timestamps()[1])
                ->groupBy('fulfillment_status')->orderBy('fulfillment_status')->select('fulfillment_status')->selectRaw('COUNT(*) AS orders')],
        };
    }

    public function projectRow(?Closure $projection, object $row): array
    {
        return $projection ? $projection($row) : (array) $row;
    }

    private function sales(BusinessDataContext $context, ReportingWindow $window, string $kind): Builder
    {
        $invoices = $this->operations->records($context, 'sales_invoices')->where('sales_invoices.status', 'issued');
        $credits = $this->operations->records($context, 'sales_credit_notes')->join('sales_invoices as invoice', function ($join): void {
            $join->on('invoice.id', '=', 'sales_credit_notes.invoice_id')->on('invoice.tenant_id', '=', 'sales_credit_notes.tenant_id')
                ->on('invoice.branch_id', '=', 'sales_credit_notes.branch_id')->where('invoice.status', 'issued');
        });
        $window->filterDates($invoices, 'sales_invoices.invoice_date');
        $window->filterDates($credits, 'sales_credit_notes.credit_date');
        [$saleKey, $creditKey] = match ($kind) {
            'branches' => ['sales_invoices.branch_id', 'sales_credit_notes.branch_id'],
            'customers' => ['sales_invoices.customer_id', 'invoice.customer_id'],
            'sales' => ['sales_invoices.invoice_date', 'sales_credit_notes.credit_date'],
        };
        $events = $invoices->selectRaw("$saleKey AS scope_key, 1 AS issued, sales_invoices.taxable_minor AS issued_minor, 0 AS credit_minor")
            ->unionAll($credits->selectRaw("$creditKey AS scope_key, 0 AS issued, 0 AS issued_minor, sales_credit_notes.taxable_minor AS credit_minor"));
        $rows = DB::query()->fromSub($events, 'events')->groupBy('scope_key')->orderBy('scope_key')->select('scope_key')
            ->selectRaw('SUM(issued) AS invoices, SUM(issued_minor) AS issued_ex_tax_minor, SUM(credit_minor) AS credit_ex_tax_minor,
                SUM(issued_minor) - SUM(credit_minor) AS net_issued_minor');
        $names = match ($kind) {'branches' => 'tenant_branches', 'customers' => 'tenant_customers', default => null};

        return $names ? $rows->leftJoin($names.' as names', function ($join) use ($context): void {
            $join->on('names.id', '=', 'events.scope_key')->where('names.tenant_id', $context->tenant()->id);
        })->addSelect('names.name')->groupBy('names.name') : $rows;
    }

    private function products(BusinessDataContext $context, ReportingWindow $window, array $filters): Builder
    {
        $invoice = $this->operations->records($context, 'sales_invoices')->where('sales_invoices.status', 'issued')
            ->join('sales_invoice_lines as line', 'line.invoice_id', '=', 'sales_invoices.id');
        $credit = $this->operations->records($context, 'sales_credit_notes')->join('sales_credit_lines as credit', 'credit.credit_note_id', '=', 'sales_credit_notes.id')
            ->join('sales_invoice_lines as line', 'line.id', '=', 'credit.invoice_line_id');
        $window->filterDates($invoice, 'sales_invoices.invoice_date');
        $window->filterDates($credit, 'sales_credit_notes.credit_date');
        $movements = $this->inventory->records($context, 'inventory_movements')
            ->when($filters['warehouse'] ?? null, fn ($rows, $id) => $rows->where('warehouse_id', $id));
        $sales = (clone $movements)->where('kind', 'sale')->where('reference_type', 'sales_invoice')
            ->groupBy('reference_id', 'reference_line_id')->selectRaw('reference_id, reference_line_id, SUM(value_minor) AS cost');
        $returns = $movements->where('kind', 'sales_return')->where('reference_type', 'sales_return');
        $window->filterDates($returns, 'movement_date');
        $invoice->leftJoinSub(clone $sales, 'movement', fn ($join) => $join->on('movement.reference_id', '=', 'line.invoice_id')
            ->on('movement.reference_line_id', '=', 'line.id'));
        if (isset($filters['warehouse'])) {
            $invoice->whereNotNull('movement.cost');
            $credit->joinSub($sales, 'movement', fn ($join) => $join->on('movement.reference_id', '=', 'line.invoice_id')
                ->on('movement.reference_line_id', '=', 'line.id'));
        }
        $events = $invoice->selectRaw('line.item_id, line.taxable_minor AS value, COALESCE(movement.cost, 0) AS cost,
                CASE WHEN movement.cost IS NULL THEN 1 ELSE 0 END AS missing_cost')
            ->unionAll($credit->selectRaw('line.item_id, -credit.taxable_minor AS value, 0 AS cost, 0 AS missing_cost'))
            ->unionAll($returns->selectRaw('item_id, 0 AS value, value_minor AS cost, 0 AS missing_cost'));

        return DB::query()->fromSub($events, 'events')->join('billing_items as item', 'item.id', '=', 'events.item_id')
            ->where('item.tenant_id', $context->tenant()->id)->where('item.type', 'product')->groupBy('item.id', 'item.code', 'item.name')
            ->orderBy('item.code')->orderBy('item.id')->select('item.code', 'item.name')
            ->selectRaw('SUM(events.value) AS net_issued_minor, -SUM(events.cost) AS recorded_cost_minor,
                SUM(events.missing_cost) AS missing_cost_events');
    }

    private function productMargin(object $row): array
    {
        return [...(array) $row, 'recorded_margin_minor' => $row->missing_cost_events ? null : (int) $row->net_issued_minor - (int) $row->recorded_cost_minor];
    }

    private function turnover(BusinessDataContext $context, ReportingWindow $window, array $filters): Builder
    {
        return $this->inventory->records($context, 'inventory_movements')->where('movement_date', '<=', $window->to)
            ->when($filters['warehouse'] ?? null, fn ($q, $warehouse) => $q->where('warehouse_id', $warehouse))
            ->groupBy('branch_id', 'warehouse_id')->orderBy('branch_id')->orderBy('warehouse_id')->select('branch_id', 'warehouse_id')
            ->selectRaw("SUM(CASE WHEN movement_date < ? THEN value_minor ELSE 0 END) AS opening_minor, SUM(value_minor) AS closing_minor,
                -SUM(CASE WHEN movement_date >= ? AND kind IN ('sale', 'sales_return') THEN value_minor ELSE 0 END) AS net_stock_cost_minor", [$window->from, $window->from]);
    }

    private function turnoverRatio(object $row): array
    {
        $denominator = (int) $row->opening_minor + (int) $row->closing_minor;

        return [...(array) $row, 'turnover' => $denominator > 0 ? round(2 * (int) $row->net_stock_cost_minor / $denominator, 4) : null];
    }

    private function slow(BusinessDataContext $context, ReportingWindow $window, array $filters): Builder
    {
        $sales = $this->inventory->records($context, 'inventory_movements')->where('kind', 'sale')->selectRaw('1')
            ->whereColumn('item_id', 'inventory_balances.item_id')->whereColumn('warehouse_id', 'inventory_balances.warehouse_id');
        $window->filterDates($sales, 'movement_date');

        return $this->inventory->records($context, 'inventory_balances')->where('quantity_milli', '>', 0)->whereNotExists($sales)
            ->when($filters['warehouse'] ?? null, fn ($q, $warehouse) => $q->where('inventory_balances.warehouse_id', $warehouse))
            ->join('billing_items as item', 'item.id', '=', 'inventory_balances.item_id')
            ->select('item.code', 'item.name', 'inventory_balances.branch_id', 'inventory_balances.warehouse_id', 'inventory_balances.quantity_milli')
            ->orderBy('item.code')->orderBy('inventory_balances.warehouse_id')->orderBy('inventory_balances.item_id');
    }

    private function suppliers(BusinessDataContext $context, ReportingWindow $window, array $filters): Builder
    {
        $receipts = $this->inventory->records($context, 'purchase_receipts')->groupBy('order_id')->selectRaw('order_id, MAX(received_on) AS last_receipt');
        $orders = $this->inventory->records($context, 'purchase_orders')->whereIn('purchase_orders.status', ['confirmed', 'partially_received', 'received'])
            ->whereNotNull('purchase_orders.expected_on')->when($filters['warehouse'] ?? null, fn ($q, $warehouse) => $q->where('purchase_orders.warehouse_id', $warehouse))
            ->join('purchase_suppliers as supplier', 'supplier.id', '=', 'purchase_orders.supplier_id')
            ->leftJoinSub($receipts, 'receipts', 'receipts.order_id', '=', 'purchase_orders.id');
        $window->filterDates($orders, 'purchase_orders.ordered_on');

        return $orders->groupBy('supplier.id', 'supplier.code', 'supplier.name')->orderBy('supplier.code')->orderBy('supplier.id')->select('supplier.code', 'supplier.name')
            ->selectRaw("COUNT(*) AS orders_with_target, COUNT(CASE WHEN purchase_orders.status = 'received' THEN 1 END) AS fully_received,
                COUNT(CASE WHEN purchase_orders.status = 'received' AND last_receipt <= purchase_orders.expected_on THEN 1 END) AS received_on_time");
    }

    private function depreciation(object $asset, ReportingWindow $window): array
    {
        $schedule = $this->assets->schedule($asset, $window->to);
        $ending = end($schedule);
        $inPeriod = array_filter($schedule, fn ($month) => substr($month, 0, 7) >= substr($window->from, 0, 7), ARRAY_FILTER_USE_KEY);

        return ['code' => $asset->code, 'name' => $asset->name, 'charge_minor' => array_sum(array_column($inPeriod, 'amount_minor')),
            'accumulated_minor' => $ending['accumulated_minor'] ?? 0, 'book_minor' => $ending['book_minor'] ?? $asset->cost_minor];
    }

    private function crm(BusinessDataContext $context, ReportingWindow $window): Builder
    {
        [$from, $until] = $window->timestamps();

        return $this->crm->records($context, 'crm_opportunities')->where('crm_opportunities.closed_at', '>=', $from)->where('crm_opportunities.closed_at', '<', $until)
            ->join('crm_stages as stage', 'stage.id', '=', 'crm_opportunities.stage_id')->whereIn('stage.kind', ['won', 'lost'])
            ->join('crm_pipelines as pipeline', 'pipeline.id', '=', 'crm_opportunities.pipeline_id')
            ->groupBy('pipeline.id', 'pipeline.name')->orderBy('pipeline.name')->orderBy('pipeline.id')->select('pipeline.name as pipeline')
            ->selectRaw("COUNT(*) AS closed, COUNT(CASE WHEN stage.kind = 'won' THEN 1 END) AS won,
                ROUND(100.0 * COUNT(CASE WHEN stage.kind = 'won' THEN 1 END) / NULLIF(COUNT(*), 0), 2) AS win_percent");
    }
}
