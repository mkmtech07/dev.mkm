<?php

namespace App\Services\Erp;

use App\Services\Accounting\AccountingAccess;
use App\Services\BusinessDataContext;
use App\Services\Crm\CrmAccess;
use App\Services\Ecommerce\OnlineOrderReports;
use App\Services\Ecommerce\StoreAccess;
use App\Services\Inventory\InventoryAccess;
use App\Services\Payroll\PayrollLedger;
use App\Services\Payroll\PayrollReports;
use App\Services\Pos\PosAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class IntegrationHealth
{
    public function __construct(
        private readonly EnterpriseAccess $access,
        private readonly AccountingAccess $accounting,
        private readonly AccountingSources $accountingSources,
        private readonly InventoryAccess $inventory,
        private readonly PosAccess $pos,
        private readonly StoreAccess $store,
        private readonly OnlineOrderReports $orders,
        private readonly PayrollReports $payroll,
        private readonly CrmAccess $crm,
        private readonly OperationsHealth $operations,
    ) {}

    public function checks(BusinessDataContext $context): array
    {
        $sources = $this->access->sources($context);
        $checks = $this->operations->checks($context, $sources);
        abort_unless($checks || $this->access->healthAvailable($sources), 403);
        if ($sources['billing'] && $sources['inventory']) {
            $checks['sales_stock'] = $this->salesStock($context);
        }
        if ($sources['billing'] && $sources['pos']) {
            $checks['pos'] = $this->posInvoices($context);
        }
        if ($sources['billing'] && $sources['ecommerce'] && $sources['inventory']) {
            $checks['ecommerce'] = $this->onlineOrders($context);
        }
        if ($sources['purchase_costs']) {
            $checks['purchases'] = $this->purchaseReceipts($context);
        }
        if ($sources['accounting']) {
            $checks['accounting'] = $this->accountingPostings($context, $sources);
            if ($sources['payroll']) {
                $checks['payroll'] = $this->payrollPostings($context);
            }
        }
        if ($sources['billing'] && $sources['crm'] && $sources['quotations']) {
            $checks['crm'] = $this->crmAttribution($context);
        }

        return $checks;
    }

    private function salesStock(BusinessDataContext $context): array
    {
        $rows = $this->inventory->records($context, 'inventory_movements')
            ->where('inventory_movements.kind', 'sale')->where('inventory_movements.reference_type', 'sales_invoice')
            ->leftJoin('sales_invoices as invoice', fn ($join) => $join
                ->on('invoice.id', '=', 'inventory_movements.reference_id')
                ->on('invoice.tenant_id', '=', 'inventory_movements.tenant_id')
                ->on('invoice.branch_id', '=', 'inventory_movements.branch_id'))
            ->leftJoin('sales_invoice_lines as line', fn ($join) => $join
                ->on('line.id', '=', 'inventory_movements.reference_line_id')->on('line.invoice_id', '=', 'invoice.id'));
        $summary = (array) (clone $rows)->selectRaw("COUNT(*) AS movements, COUNT(DISTINCT invoice.id) AS linked_invoices,
            COUNT(CASE WHEN invoice.id IS NULL OR invoice.status <> 'issued' OR line.id IS NULL
                OR line.item_id <> inventory_movements.item_id OR line.quantity_milli <> -inventory_movements.quantity_milli THEN 1 END) AS inconsistent_movements")->first();
        $duplicateLines = (clone $rows)->whereNotNull('line.id')->select('line.id')->groupBy('line.id')->havingRaw('COUNT(*) > 1');
        $summary['duplicate_invoice_lines'] = DB::query()->fromSub($duplicateLines, 'duplicates')->count();
        $summary['issued_invoices_with_balance'] = $this->inventory->records($context, 'sales_invoices')
            ->where('status', 'issued')->where('balance_minor', '>', 0)->count();

        return $summary;
    }

    private function posInvoices(BusinessDataContext $context): array
    {
        return (array) $this->pos->records($context, 'pos_transactions')
            ->leftJoin('sales_invoices as invoice', fn ($join) => $join->on('invoice.id', '=', 'pos_transactions.invoice_id')
                ->on('invoice.tenant_id', '=', 'pos_transactions.tenant_id')->on('invoice.branch_id', '=', 'pos_transactions.branch_id'))
            ->selectRaw("COUNT(*) AS transactions, COUNT(invoice.id) AS linked_invoices,
                COUNT(CASE WHEN invoice.id IS NULL OR invoice.status <> 'issued' OR DATE(invoice.invoice_date) <> DATE(pos_transactions.sale_date) THEN 1 END) AS invoice_differences")
            ->first();
    }

    private function onlineOrders(BusinessDataContext $context): array
    {
        $ledger = $this->orders->ledger($this->store->orders($context), $context->tenant()->id);
        $summary = $this->orders->summary(clone $ledger);
        $missing = DB::query()->fromSub($ledger, 'orders')->whereIn('fulfillment_status', ['shipped', 'delivered'])->whereNull('invoice_number')->count();

        return [
            'orders' => $summary->order_count,
            'linked_invoices' => $summary->linked_invoices,
            'invoice_differences' => $summary->invoice_differences,
            'missing_invoices_after_dispatch' => $missing,
            'reservation_or_stock_differences' => $summary->stock_differences,
            'active_reservations' => $summary->active_count,
            'payment_submissions_to_review' => $summary->pending_count,
        ];
    }

    private function purchaseReceipts(BusinessDataContext $context): array
    {
        $receipts = $this->inventory->records($context, 'purchase_receipts')
            ->leftJoin('purchase_invoices as invoice', fn ($join) => $join->on('invoice.receipt_id', '=', 'purchase_receipts.id')
                ->on('invoice.tenant_id', '=', 'purchase_receipts.tenant_id')->on('invoice.branch_id', '=', 'purchase_receipts.branch_id')
                ->on('invoice.order_id', '=', 'purchase_receipts.order_id'));

        return [
            ...(array) $receipts->selectRaw('COUNT(*) AS receipts, COUNT(invoice.id) AS invoiced_receipts,
                COUNT(CASE WHEN invoice.id IS NULL THEN 1 END) AS receipts_awaiting_invoice')->first(),
            'purchase_invoices_with_balance' => $this->inventory->records($context, 'purchase_invoices')->where('balance_minor', '>', 0)->count(),
        ];
    }

    private function accountingPostings(BusinessDataContext $context, array $sources): array
    {
        $records = $this->accounting->records($context, 'accounting_sources')
            ->whereIn('accounting_sources.source_type', array_diff($this->accountingSources->types($sources), [PayrollLedger::SOURCE]))
            ->leftJoin('accounting_journals as journal', fn ($join) => $join->on('journal.id', '=', 'accounting_sources.journal_id')
                ->on('journal.tenant_id', '=', 'accounting_sources.tenant_id')->on('journal.source_type', '=', 'accounting_sources.source_type')
                ->on('journal.source_id', '=', 'accounting_sources.source_id'));

        return (array) $records->selectRaw("COUNT(CASE WHEN accounting_sources.status = 'pending' THEN 1 END) AS pending_sources,
            COUNT(CASE WHEN accounting_sources.status = 'failed' THEN 1 END) AS failed_sources,
            COUNT(CASE WHEN accounting_sources.status = 'posted' THEN 1 END) AS posted_sources,
            COUNT(CASE WHEN accounting_sources.status = 'posted' AND (journal.id IS NULL OR journal.status <> 'posted') THEN 1 END) AS inconsistent_postings")->first();
    }

    private function payrollPostings(BusinessDataContext $context): array
    {
        $rows = $this->payroll->events($context)
            ->leftJoin('accounting_sources as source', fn ($join) => $join->on('source.tenant_id', '=', 'payroll_events.tenant_id')
                ->on('source.source_id', '=', 'payroll_events.id')->where('source.source_type', PayrollLedger::SOURCE))
            ->leftJoin('accounting_journals as journal', fn ($join) => $join->on('journal.id', '=', 'source.journal_id')
                ->on('journal.tenant_id', '=', 'source.tenant_id')->on('journal.source_type', '=', 'source.source_type')
                ->on('journal.source_id', '=', 'source.source_id'));

        return [
            ...(array) $rows->select([])->selectRaw("COUNT(*) AS payroll_events,
                COUNT(CASE WHEN source.status = 'posted' AND journal.status = 'posted' THEN 1 END) AS linked_postings,
                COUNT(CASE WHEN source.id IS NULL OR source.status IN ('pending', 'failed') THEN 1 END) AS events_to_review,
                COUNT(CASE WHEN source.status = 'posted' AND (journal.id IS NULL OR journal.status <> 'posted') THEN 1 END) AS inconsistent_postings")->first(),
            'outstanding_salary_statements' => DB::query()->fromSub($this->payroll->statements($context, active: true), 'statement')
                ->where('outstanding_minor', '>', 0)->count(),
        ];
    }

    private function crmAttribution(BusinessDataContext $context): array
    {
        $links = $this->crm->records($context, 'crm_opportunity_quotes')
            ->join('quotations as quote', 'quote.id', '=', 'crm_opportunity_quotes.quotation_id')
            ->leftJoin('sales_invoices as invoice', fn ($join) => $join->on('invoice.id', '=', 'quote.invoice_id')
                ->on('invoice.tenant_id', '=', 'quote.tenant_id')->on('invoice.branch_id', '=', 'quote.branch_id'));

        return (array) $links->selectRaw("COUNT(*) AS linked_quotations, COUNT(DISTINCT invoice.id) AS linked_invoices,
            COUNT(DISTINCT CASE WHEN invoice.status = 'issued' THEN invoice.id END) AS issued_invoices,
            COUNT(CASE WHEN quote.status = 'converted' AND invoice.id IS NULL THEN 1 END) AS missing_invoices_for_converted_quotations")->first();
    }
}
