@extends('layouts.admin')
@section('page-title', 'Sales Reports')
@section('content')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <section class="card content-card mb-4">
        @include('admin.business.billing.errors')
        <form class="card-body d-flex flex-wrap gap-2 align-items-end" method="GET" action="{{ route('admin.business.billing.reports.index', $tenant) }}">
            <div><label class="form-label" for="report-from">From</label><input class="form-control" type="date" id="report-from" name="from" value="{{ $from }}" required></div>
            <div><label class="form-label" for="report-to">To</label><input class="form-control" type="date" id="report-to" name="to" value="{{ $to }}" required></div>
            <button class="btn btn-primary">Run report</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.business.billing.reports.export', [$tenant, 'from' => $from, 'to' => $to]) }}">Download CSV</a>
        </form>
        <div class="card-footer d-flex flex-wrap gap-3">
            <span>Issued sales <strong>₹{{ $money($report['sales']) }}</strong> ({{ $report['issued_count'] }})</span><span>Drafts <strong>{{ $report['draft_count'] }}</strong></span>
            <span>Net payments <strong>₹{{ $money($report['payments']) }}</strong></span><span>Credit notes <strong>₹{{ $money($report['credits']) }}</strong> ({{ $report['credit_count'] }})</span>
            <span>Outstanding on period invoices <strong>₹{{ $money($report['outstanding']) }}</strong></span>
        </div>
    </section>
    <div class="row g-3 mb-4">
        @foreach(['branch_sales' => 'Sales by branch', 'customer_sales' => 'Sales by customer', 'payment_methods' => 'Net payments by method'] as $field => $label)
            <div class="col-lg-4"><section class="card content-card h-100">
                <div class="card-header"><h2 class="h6 mb-0">{{ $label }}</h2></div>
                <div class="table-responsive"><table class="table mb-0"><tbody>
                    @forelse($report[$field] as $row)<tr><th scope="row" class="fw-normal">{{ $row['name'] }}</th><td class="text-end">₹{{ $money($row['amount']) }}</td></tr>
                    @empty<tr><td class="text-secondary p-3">No entries for this period.</td></tr>@endforelse
                </tbody></table></div>
            </section></div>
        @endforeach
    </div>
    @foreach(['tax' => 'Invoice GST totals', 'credit_tax' => 'Credit note GST adjustments'] as $field => $label)
        <section class="card content-card mb-4">
            <div class="card-header"><h2 class="h6 mb-0">{{ $label }}</h2></div>
            <div class="table-responsive"><table class="table mb-0">
                <thead><tr><th>Classification</th><th>Rate</th><th>Value (INR)</th><th>CGST</th><th>SGST</th><th>UTGST</th><th>IGST</th></tr></thead>
                <tbody>@forelse($report[$field] as $row)
                    <tr><td>{{ \App\Services\Billing\BillingAmounts::TAX_CLASSES[$row->tax_class] }}</td><td>{{ $money($row->tax_bps) }}%</td>@foreach(['taxable_minor', 'cgst_minor', 'sgst_minor', 'utgst_minor', 'igst_minor'] as $amount)<td>{{ $money($row->{$amount}) }}</td>@endforeach</tr>
                @empty<tr><td colspan="7" class="text-secondary p-3">No entries for this period.</td></tr>@endforelse</tbody>
            </table></div>
        </section>
    @endforeach
    <section class="card content-card">
        <div class="card-header"><h2 class="h6 mb-0">Outstanding invoices dated in this period</h2></div>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="text-end">Outstanding (INR)</th></tr></thead>
            <tbody>@forelse($outstanding as $invoice)
                <tr><td><a href="{{ route('admin.business.billing.invoices.show', [$tenant, $invoice]) }}">{{ $invoice->number }}</a></td><td>{{ $invoice->recipient['name'] }}</td><td>{{ $invoice->due_date?->toDateString() ?? '—' }}</td><td class="text-end">{{ $money($invoice->balance_minor) }}</td></tr>
            @empty<tr><td colspan="4" class="text-secondary p-3">No invoices with an outstanding balance.</td></tr>@endforelse</tbody>
        </table></div>
        @if($outstanding->hasPages())<div class="card-footer">{{ $outstanding->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection
