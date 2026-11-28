@extends('layouts.admin')
@section('page-title', 'POS reports')
@section('content')
    @php
        $money = \App\Services\Billing\BillingAmounts::format(...);
        $totals = $report['totals'];
        $register = $report['register'];
        $methods = \App\Models\Billing\SalesPayment::METHODS;
    @endphp
    @include('admin.business.pos.report-filters', ['invoiceSearch' => false])
    <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
        <p class="text-secondary mb-0">Sales, credits and payments use their individual transaction dates in IST.</p>
        <a class="btn btn-outline-primary text-nowrap" href="{{ route('admin.business.pos.reports.export', [$tenant, ...$filters]) }}">Export CSV</a>
    </div>
    <div class="card content-card mb-3"><div class="card-body"><dl class="row g-3 mb-0">
        <div class="col-6 col-lg-3"><dt>Transactions</dt><dd class="mb-0 fs-5">{{ $totals['count'] }}</dd></div>
        @foreach(['gross' => 'Gross sales', 'average' => 'Average sale', 'credits' => 'Credit notes', 'refunds' => 'Actual refunds',
            'net' => 'Net payments', 'cash' => 'Cash received', 'digital' => 'Digital payments'] as $key => $label)
            <div class="col-6 col-lg-3"><dt>{{ $label }}</dt><dd class="mb-0 fs-5">₹{{ $money($totals[$key]) }}</dd></div>
        @endforeach
    </dl></div></div>
    <div class="row g-3 mb-3">
        @foreach($report['groups'] as $label => $entries)
            <section class="col-xl-4"><div class="card content-card h-100"><div class="card-header"><h3 class="h6 mb-0">Sales by {{ strtolower($label) }}</h3></div>
                <div class="table-responsive"><table class="table mb-0"><thead><tr><th>{{ $label }}</th><th>Sales</th><th>Gross</th></tr></thead>
                    <tbody>@forelse($entries as $entry)<tr><td>{{ $entry->label }}</td><td>{{ $entry->quantity }}</td><td>₹{{ $money($entry->total) }}</td></tr>
                    @empty<tr><td colspan="3">No sales in this period.</td></tr>@endforelse</tbody></table></div>
            </div></section>
        @endforeach
    </div>
    <div class="row g-3 mb-3">
        <section class="col-lg-6"><div class="card content-card h-100"><div class="card-header"><h3 class="h6 mb-0">Payments and refunds by method</h3></div>
            <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Method</th><th>Received</th><th>Refunded</th><th>Net</th></tr></thead>
                <tbody>@forelse($totals['payments'] as $entry)<tr><td>{{ $methods[$entry->method] }}</td><td>₹{{ $money($entry->received) }}</td>
                    <td>₹{{ $money($totals['refund_methods']->firstWhere('method', $entry->method)->total ?? 0) }}</td><td>₹{{ $money($entry->net) }}</td></tr>
                @empty<tr><td colspan="4">No payment activity in this period.</td></tr>@endforelse</tbody></table></div>
        </div></section>
        <section class="col-lg-6"><div class="card content-card h-100"><div class="card-header d-flex justify-content-between gap-2"><h3 class="h6 mb-0">Cash register</h3>
            <a href="{{ route('admin.business.pos.shifts.index', [$tenant, ...\Illuminate\Support\Arr::only($filters, ['branch', 'cashier_id', 'counter_id'])]) }}">Shift and movement history</a></div>
            <div class="card-body">
                <div>{{ $register['open'] }} open now · {{ $register['closed']->shift_count }} closed in period</div>
                <p class="small text-secondary mb-0">Closed shifts counted ₹{{ $money($register['closed']->counted) }} on expected cash of ₹{{ $money($register['closed']->expected) }}. Difference ₹{{ $money($register['closed']->difference) }}.</p>
            </div>
            <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Movement</th><th>Entries</th><th>Amount</th></tr></thead>
                <tbody>@forelse($register['movements'] as $entry)<tr><td>{{ ucfirst(str_replace('_', ' ', $entry->kind)) }}</td><td>{{ $entry->entry_count }}</td><td>₹{{ $money($entry->total) }}</td></tr>
                @empty<tr><td colspan="3">No drawer activity in this period.</td></tr>@endforelse</tbody></table></div>
        </div></section>
    </div>
    <section class="card content-card"><div class="card-header"><h3 class="h6 mb-0">Top items by sales value</h3></div>
        <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Item</th><th>Quantity sold</th><th>Stock deducted</th><th>Line sales</th></tr></thead>
            <tbody>@forelse($report['products'] as $entry)
                <tr><td>{{ $entry->name }} <span class="text-secondary">{{ $entry->code }}</span></td>
                    <td>{{ $money($entry->quantity_milli, 3) }} {{ $entry->unit }}</td><td>{{ $entry->stock_milli === null ? '—' : $money((int) $entry->stock_milli, 3).' '.$entry->unit }}</td>
                    <td>₹{{ $money($entry->total) }}</td></tr>
            @empty<tr><td colspan="4">No items sold in this period.</td></tr>@endforelse</tbody></table></div>
    </section>
@endsection
