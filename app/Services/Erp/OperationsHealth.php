<?php

namespace App\Services\Erp;

use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class OperationsHealth
{
    public function __construct(
        private readonly OperationsAccess $access,
        private readonly PostedCosts $costs,
        private readonly Budgets $budgets,
    ) {}

    public function checks(BusinessDataContext $context, array $sources): array
    {
        $result = [];
        if ($sources['purchases'] && $sources['inventory'] && Schema::hasTable('erp_purchase_requisitions')) {
            $result['requisitions'] = (array) $this->access->records($context, 'erp_purchase_requisitions')
                ->leftJoin('purchase_orders as purchase', fn ($join) => $join->on('purchase.id', '=', 'erp_purchase_requisitions.purchase_order_id')
                    ->on('purchase.tenant_id', '=', 'erp_purchase_requisitions.tenant_id')->on('purchase.branch_id', '=', 'erp_purchase_requisitions.branch_id'))
                ->selectRaw('COUNT(CASE WHEN purchase.id IS NOT NULL THEN 1 END) AS converted,
                    COUNT(CASE WHEN purchase_order_id IS NULL THEN 1 END) AS requests_awaiting_conversion,
                    COUNT(CASE WHEN purchase_order_id IS NOT NULL AND purchase.id IS NULL THEN 1 END) AS broken_order_links')->first();
        }
        if (! Schema::hasTable('erp_settings') || ! $this->access->allows($context, 'finance')) {
            return $result;
        }
        if ($sources['accounting']) {
            $rows = $this->budgets->actuals($context, new ReportingWindow('1900-01-01', today()->toDateString(), null));
            $result['cost_allocations'] = (array) $rows->selectRaw('COUNT(CASE WHEN allocation.id IS NOT NULL THEN 1 END) AS allocated_lines,
                COUNT(CASE WHEN allocation.id IS NULL THEN 1 END) AS unallocated_lines,
                COALESCE(SUM(CASE WHEN allocation.id IS NULL THEN line.amount_minor ELSE 0 END), 0) AS unallocated_minor')->first();
            $result['depreciation'] = $this->depreciation($context);
        }

        $projects = $this->access->records($context, 'erp_projects')->select('id', 'branch_id');
        $links = $this->access->business($context, 'erp_project_links')->joinSub($projects, 'project', 'project.id', '=', 'erp_project_links.project_id');
        $visible = [];
        foreach (['invoice' => 'billing', 'credit' => 'billing', 'quotation' => 'quotations', 'expense' => 'expenses', 'purchase' => 'purchase_costs'] as $type => $permission) {
            if (! $sources[$permission]) {
                continue;
            }
            $table = ProjectFinances::SOURCES[$type][1];
            $typed = (clone $links)->where('source_type', $type)->leftJoin($table.' as target', fn ($join) => $join
                ->on('target.id', '=', 'erp_project_links.source_id')->on('target.tenant_id', '=', 'erp_project_links.tenant_id')
                ->on('target.branch_id', '=', 'project.branch_id'));
            $result['project_links'][$type.'_links'] = (clone $typed)->count();
            $result['project_links'][$type.'_links_unmatched'] = (clone $typed)->whereNull('target.id')->count();
            $visible[] = $type;
        }
        if ($sources['accounting']) {
            $eligible = $this->costs->lines($context)->select('line.id');
            $result['project_links']['authorized_allocated_cost_lines'] = (clone $links)->where('source_type', 'cost_line')
                ->whereIn('source_id', $eligible)->count();
        }
        if ($visible) {
            $duplicate = (clone $links)->whereIn('source_type', $visible)->groupBy('source_type', 'source_id')
                ->select('source_type', 'source_id')->havingRaw('COUNT(*) > 1');
            $result['project_links']['duplicate_attributions'] = DB::query()->fromSub($duplicate, 'duplicates')->count();
        }
        $assets = $this->access->records($context, 'erp_assets');
        if ($sources['accounting']) {
            $result['asset_acquisitions']['authorized_posted_acquisition_links'] = (clone $assets)
                ->whereIn('acquisition_journal_id', $this->costs->journals($context)->select('accounting_journals.id'))->count();
        }
        if ($sources['purchase_costs']) {
            $result['asset_acquisitions']['purchase_invoice_links'] = (clone $assets)->whereNotNull('purchase_invoice_id')->count();
        }

        return $result;
    }

    private function depreciation(BusinessDataContext $context): array
    {
        $rows = $this->access->records($context, 'erp_depreciation_periods')
            ->leftJoin('accounting_journals as journal', fn ($join) => $join->on('journal.id', '=', 'erp_depreciation_periods.journal_id')
                ->on('journal.tenant_id', '=', 'erp_depreciation_periods.tenant_id')
                ->on('journal.branch_id', '=', 'erp_depreciation_periods.branch_id')
                ->on('journal.source_id', '=', 'erp_depreciation_periods.id')->where('journal.source_type', 'erp_depreciation'))
            ->leftJoin('accounting_journals as reversal', fn ($join) => $join->on('reversal.reverses_id', '=', 'journal.id')
                ->on('reversal.tenant_id', '=', 'journal.tenant_id')->where('reversal.status', 'posted'));

        return (array) $rows->selectRaw("COUNT(CASE WHEN erp_depreciation_periods.journal_id IS NULL THEN 1 END) AS reviewed_awaiting_posting,
            COUNT(CASE WHEN journal.status = 'posted' AND reversal.id IS NULL THEN 1 END) AS posted_periods,
            COUNT(CASE WHEN erp_depreciation_periods.journal_id IS NOT NULL
                AND (journal.id IS NULL OR journal.status <> 'posted' OR reversal.id IS NOT NULL) THEN 1 END) AS periods_needing_reconciliation")->first();
    }
}
