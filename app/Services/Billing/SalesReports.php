<?php

namespace App\Services\Billing;

use App\Models\Billing\SalesCreditLine;
use App\Models\Billing\SalesCreditNote;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesInvoiceLine;
use App\Models\Billing\SalesPayment;
use App\Models\TenantCustomer;
use App\Services\BusinessDataContext;
use Illuminate\Database\Eloquent\Builder;

class SalesReports
{
    public function dashboard(BusinessDataContext $context): array
    {
        $today = today(Gst::TIMEZONE);
        $all = $context->branchRecords(SalesInvoice::class, includeInactiveForBusinessWide: true);
        $issued = (clone $all)->where('status', 'issued');
        $month = $today->copy()->startOfMonth()->toDateString();
        $date = $today->toDateString();
        $monthly = $this->period(clone $issued, 'invoice_date', $month, $date);

        return [
            'today' => (int) (clone $issued)->whereDate('invoice_date', $date)->sum('total_minor'),
            'month' => (int) $monthly->sum('total_minor'),
            'payments' => (int) $this->period($context->branchRecords(SalesPayment::class, includeInactiveForBusinessWide: true), 'payment_date', $month, $date)->sum('amount_minor'),
            'outstanding' => (int) (clone $issued)->sum('balance_minor'),
            'issued' => (clone $issued)->count(), 'drafts' => $all->where('status', 'draft')->count(),
            'recent' => $issued->latest('invoice_date')->latest('id')->limit(5)->get(['id', 'number', 'invoice_date', 'total_minor']),
        ];
    }

    public function report(BusinessDataContext $context, string $from, string $to): array
    {
        $tenantId = $context->tenant()->id;
        $periodInvoices = $this->period($context->branchRecords(SalesInvoice::class, includeInactiveForBusinessWide: true), 'invoice_date', $from, $to);
        $issued = (clone $periodInvoices)->where('status', 'issued');
        $payments = $this->period($context->branchRecords(SalesPayment::class, includeInactiveForBusinessWide: true), 'payment_date', $from, $to);
        $credits = $this->period($context->branchRecords(SalesCreditNote::class, includeInactiveForBusinessWide: true), 'credit_date', $from, $to);
        $branches = $context->tenant()->branches()->pluck('name', 'id');
        $customerIds = (clone $issued)->whereNotNull('customer_id')->select('customer_id')->distinct();
        $customerNames = $context->businessRecords(TenantCustomer::class)->whereIn('id', $customerIds)->pluck('name', 'id');
        $lines = SalesInvoiceLine::query()->where('tenant_id', $tenantId)->whereIn('invoice_id', (clone $issued)->select('sales_invoices.id'));
        $creditedLines = SalesCreditLine::query()->where('sales_credit_lines.tenant_id', $tenantId)
            ->whereIn('credit_note_id', (clone $credits)->select('sales_credit_notes.id'))
            ->join('sales_invoice_lines', 'sales_invoice_lines.id', '=', 'sales_credit_lines.invoice_line_id');

        return [
            'issued_count' => (clone $issued)->count(), 'draft_count' => $periodInvoices->where('status', 'draft')->count(),
            'sales' => (int) (clone $issued)->sum('total_minor'), 'payments' => (int) (clone $payments)->sum('amount_minor'),
            'credits' => (int) (clone $credits)->sum('total_minor'), 'credit_count' => $credits->count(),
            'outstanding' => (int) (clone $issued)->sum('balance_minor'),
            'branch_sales' => $this->grouped($issued, 'branch_id')->mapWithKeys(fn ($row) => [$row->branch_id => ['name' => $branches[$row->branch_id], 'amount' => (int) $row->amount]]),
            'customer_sales' => $this->grouped($issued, 'customer_id')->map(fn ($row) => ['name' => $customerNames[$row->customer_id] ?? 'Walk-in', 'amount' => (int) $row->amount]),
            'payment_methods' => $this->grouped($payments, 'method', 'amount_minor')->map(fn ($row) => ['name' => SalesPayment::METHODS[$row->method], 'amount' => (int) $row->amount]),
            'tax' => $this->taxGroups($lines, 'sales_invoice_lines'), 'credit_tax' => $this->taxGroups($creditedLines, 'sales_credit_lines'),
            'outstanding_query' => (clone $issued)->where('balance_minor', '>', 0)->latest('invoice_date')->latest('id'),
        ];
    }

    private function period(Builder $query, string $field, string $from, string $to): Builder
    {
        return $query->whereDate($field, '>=', $from)->whereDate($field, '<=', $to);
    }

    private function grouped(Builder $query, string $group, string $amount = 'total_minor')
    {
        return (clone $query)->select($group)->selectRaw('sum('.$amount.') as amount')->groupBy($group)->orderBy($group)->get();
    }

    private function taxGroups(Builder $query, string $table)
    {
        $columns = ['taxable_minor', 'cgst_minor', 'sgst_minor', 'utgst_minor', 'igst_minor'];
        $sums = implode(', ', array_map(fn ($field) => "sum($table.$field) as $field", $columns));

        return $query->select('sales_invoice_lines.tax_class', 'sales_invoice_lines.tax_bps')->selectRaw($sums)
            ->groupBy('sales_invoice_lines.tax_class', 'sales_invoice_lines.tax_bps')->orderBy('sales_invoice_lines.tax_class')->orderBy('sales_invoice_lines.tax_bps')->get();
    }
}
