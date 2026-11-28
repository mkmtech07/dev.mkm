<?php

namespace App\Services\Crm;

use App\Models\Billing\SalesInvoice;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Quotations\QuotationAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CrmTransactionReports
{
    public function __construct(private readonly CrmAccess $crm, private readonly BillingAccess $billing, private readonly QuotationAccess $quotes) {}

    public function canReadSales(BusinessDataContext $context): bool
    {
        return $this->crm->enabled($context) && $this->billing->entitled($context) && $this->billing->allows($context, 'reports');
    }

    public function canAttribute(BusinessDataContext $context): bool
    {
        return $this->canReadSales($context) && $this->quotes->allows($context, 'reports');
    }

    public function attribution(BusinessDataContext $context, array $filters): array
    {
        abort_unless($this->canAttribute($context), 403);
        $tenant = $context->tenant()->id;
        $families = $this->crm->business($tenant, 'crm_opportunity_quotes')
            ->join('quotations as version', function ($join): void {
                $join->on('version.tenant_id', '=', 'crm_opportunity_quotes.tenant_id')->on('version.branch_id', '=', 'crm_opportunity_quotes.branch_id')
                    ->on(DB::raw('COALESCE(version.original_id, version.id)'), '=', 'crm_opportunity_quotes.quotation_id');
            });
        $current = (clone $families)->whereNotNull('version.number')->groupBy('crm_opportunity_quotes.quotation_id', 'crm_opportunity_quotes.opportunity_id')
            ->selectRaw('crm_opportunity_quotes.opportunity_id, MAX(version.revision_number) as revision, crm_opportunity_quotes.quotation_id');
        $quotes = DB::query()->fromSub($current, 'family')->join('quotations as quoted', fn ($join) => $join
            ->on(DB::raw('COALESCE(quoted.original_id, quoted.id)'), '=', 'family.quotation_id')->on('quoted.revision_number', '=', 'family.revision'))
            ->groupBy('family.opportunity_id')->selectRaw('family.opportunity_id, COUNT(*) as families, SUM(quoted.total_minor) as quoted_minor');
        $invoiceOwners = (clone $families)->whereNotNull('version.invoice_id')->groupBy('version.invoice_id')
            ->havingRaw('COUNT(DISTINCT crm_opportunity_quotes.opportunity_id) = 1')
            ->selectRaw('version.invoice_id, MIN(crm_opportunity_quotes.opportunity_id) as opportunity_id');
        $credits = $this->crm->business($tenant, 'sales_credit_notes')->groupBy('invoice_id')->selectRaw('invoice_id, SUM(taxable_minor) as value_minor');
        $sales = $this->sales($context, $filters);
        $invoiceTotals = (clone $sales)->joinSub(clone $invoiceOwners, 'attribution', 'attribution.invoice_id', '=', 'sales_invoices.id')
            ->leftJoinSub($credits, 'credits', 'credits.invoice_id', '=', 'sales_invoices.id')->groupBy('attribution.opportunity_id')
            ->selectRaw("attribution.opportunity_id, COUNT(CASE WHEN sales_invoices.status = 'draft' THEN 1 END) as drafts,
                COUNT(CASE WHEN sales_invoices.status = 'issued' THEN 1 END) as issued,
                SUM(CASE WHEN sales_invoices.status = 'issued' THEN sales_invoices.taxable_minor ELSE 0 END) as issued_minor,
                SUM(CASE WHEN sales_invoices.status = 'issued' THEN sales_invoices.taxable_minor - COALESCE(credits.value_minor, 0) ELSE 0 END) as net_minor");
        $opportunities = $this->crm->records($context, 'crm_opportunities')
            ->when($filters['branch_id'] ?? null, fn ($query, $id) => $query->where('crm_opportunities.branch_id', $id))
            ->when($filters['pipeline_id'] ?? null, fn ($query, $id) => $query->where('crm_opportunities.pipeline_id', $id))
            ->when($filters['assigned_user_id'] ?? null, fn ($query, $id) => $query->where('crm_opportunities.assigned_user_id', $id))
            ->when(isset($filters['from']), fn ($query) => $query->where('crm_opportunities.created_at', '>=', Carbon::parse($filters['from'], Gst::TIMEZONE)->startOfDay()->utc()))
            ->when(isset($filters['to']), fn ($query) => $query->where('crm_opportunities.created_at', '<', Carbon::parse($filters['to'], Gst::TIMEZONE)->startOfDay()->addDay()->utc()))
            ->join('crm_stages as stage', 'stage.id', '=', 'crm_opportunities.stage_id')
            ->join('users as assignee', 'assignee.id', '=', 'crm_opportunities.assigned_user_id')
            ->leftJoinSub($quotes, 'quoted_value', 'quoted_value.opportunity_id', '=', 'crm_opportunities.id')
            ->leftJoinSub($invoiceTotals, 'invoice_value', 'invoice_value.opportunity_id', '=', 'crm_opportunities.id');
        $weighted = 'ROUND(crm_opportunities.value_minor * stage.probability / 100.0)';
        $rows = $opportunities->select('crm_opportunities.id', 'crm_opportunities.reference', 'crm_opportunities.name', 'assignee.name as assignee')
            ->selectRaw("CASE WHEN stage.kind = 'open' THEN crm_opportunities.value_minor ELSE 0 END as pipeline_minor,
                CASE WHEN stage.kind = 'open' THEN $weighted ELSE 0 END as weighted_minor,
                CASE WHEN stage.kind = 'won' THEN crm_opportunities.value_minor ELSE 0 END as won_minor,
                COALESCE(quoted_value.families, 0) as quote_count, COALESCE(quoted_value.quoted_minor, 0) as quote_minor,
                COALESCE(invoice_value.drafts, 0) as drafts, COALESCE(invoice_value.issued, 0) as issued,
                COALESCE(invoice_value.issued_minor, 0) as issued_minor, COALESCE(invoice_value.net_minor, 0) as net_minor");
        $totals = DB::query()->fromSub(clone $rows, 'opportunity_value')->selectRaw('COALESCE(SUM(pipeline_minor), 0) as pipeline_minor,
            COALESCE(SUM(weighted_minor), 0) as weighted_minor, COALESCE(SUM(won_minor), 0) as won_minor, COALESCE(SUM(quote_minor), 0) as quote_minor,
            COALESCE(SUM(issued_minor), 0) as issued_minor, COALESCE(SUM(net_minor), 0) as net_minor')->first();
        $unmatched = $sales->where('sales_invoices.status', 'issued')->whereNotIn('sales_invoices.id', DB::query()->fromSub($invoiceOwners, 'matched')->select('matched.invoice_id'))
            ->when(isset($filters['from']), fn ($query) => $query->where('sales_invoices.invoice_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->where('sales_invoices.invoice_date', '<=', $filters['to']));
        $unattributed = (clone $unmatched)->selectRaw('COUNT(*) as total, COALESCE(SUM(sales_invoices.taxable_minor), 0) as value_minor')->first();
        $unattributedInvoices = $unmatched->select('sales_invoices.id', 'sales_invoices.number', 'sales_invoices.invoice_date', 'sales_invoices.taxable_minor')
            ->latest('sales_invoices.invoice_date')->latest('sales_invoices.id');

        return ['rows' => $rows->latest('crm_opportunities.id'), 'totals' => $totals, 'unattributed' => $unattributed,
            'unattributedInvoices' => $unattributedInvoices];
    }

    public function retention(BusinessDataContext $context, array $filters, Carbon $from, Carbon $through): array
    {
        abort_unless($this->canReadSales($context), 403);
        $fromDate = $from->toDateString();
        $end = $through->toDateString();
        $prior = $from->copy()->subDays((int) $from->diffInDays($through) + 1)->toDateString();
        $cohort = $this->sales($context, $filters)->where('sales_invoices.status', 'issued')->whereNotNull('sales_invoices.customer_id')
            ->where('sales_invoices.invoice_date', '<=', $end)->groupBy('sales_invoices.customer_id')
            ->selectRaw('sales_invoices.customer_id, MIN(sales_invoices.invoice_date) as first_on, MAX(sales_invoices.invoice_date) as last_on,
                COUNT(CASE WHEN sales_invoices.invoice_date >= ? THEN 1 END) as current_count,
                COUNT(CASE WHEN sales_invoices.invoice_date >= ? AND sales_invoices.invoice_date < ? THEN 1 END) as previous_count', [$fromDate, $prior, $fromDate]);
        $summary = DB::query()->fromSub(clone $cohort, 'purchases')->selectRaw('COUNT(*) as known,
            COUNT(CASE WHEN current_count > 0 THEN 1 END) as active_count,
            COUNT(CASE WHEN current_count = 0 THEN 1 END) as inactive_count,
            COUNT(CASE WHEN current_count > 0 AND first_on >= ? THEN 1 END) as first_time,
            COUNT(CASE WHEN current_count > 0 AND first_on < ? THEN 1 END) as repeat_count,
            COUNT(CASE WHEN current_count > 0 AND previous_count = 0 AND first_on < ? THEN 1 END) as returned,
            COUNT(CASE WHEN previous_count > 0 THEN 1 END) as previous_active,
            COUNT(CASE WHEN previous_count > 0 AND current_count > 0 THEN 1 END) as retained,
            AVG(CASE WHEN current_count > 0 THEN current_count END) as average_frequency', [$fromDate, $fromDate, $prior])->first();
        $rows = DB::query()->fromSub($cohort, 'purchases')->join('tenant_customers as customer', 'customer.id', '=', 'purchases.customer_id')
            ->select('purchases.*', 'customer.name', 'customer.code')->orderByDesc('current_count')->orderByDesc('last_on')->orderBy('customer.id');

        return ['rows' => $rows, 'summary' => $summary, 'prior' => $prior, 'priorEnd' => $from->copy()->subDay()->toDateString()];
    }

    private function sales(BusinessDataContext $context, array $filters): Builder
    {
        return $this->billing->visibleSales($context, SalesInvoice::class, 'id')
            ->when($filters['branch_id'] ?? null, fn ($query, $id) => $query->where('sales_invoices.branch_id', $id))->toBase();
    }
}
