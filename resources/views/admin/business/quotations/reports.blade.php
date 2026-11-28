@extends('layouts.admin')
@section('page-title', 'Quotation reports')
@section('content')
    @include('admin.business.billing.errors')
    @include('admin.business.quotations.filters')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <div class="d-flex justify-content-between gap-3 flex-wrap align-items-center mb-3">
        <p class="small text-secondary mb-0">Latest revision per opportunity. Conversion rate is converted ÷ (accepted + converted + rejected + expired).</p>
        <a class="btn btn-outline-primary" href="{{ route('admin.business.quotations.export', [$tenant, ...$filters]) }}">Export CSV</a>
    </div>
    <section class="card content-card mb-3"><div class="card-body">
        <dl class="row g-3 mb-0">
            <div class="col-6 col-md-3"><dt>Total quotations</dt><dd class="fs-5 mb-0">{{ $report['total'] }}</dd></div>
            @foreach($report['counts']->except('superseded') as $status => $count)
                <div class="col-6 col-md-3"><dt>{{ ucfirst($status) }}</dt><dd class="fs-5 mb-0">{{ $count }}</dd></div>
            @endforeach
            @foreach(['pending_value' => 'Pending value', 'accepted_value' => 'Accepted value', 'converted_value' => 'Converted value'] as $key => $label)
                <div class="col-6 col-md-3"><dt>{{ $label }}</dt><dd class="fs-5 mb-0">₹{{ $money($report[$key]) }}</dd></div>
            @endforeach
            <div class="col-6 col-md-3"><dt>Conversion rate</dt><dd class="fs-5 mb-0">{{ $money($report['conversion_bps']) }}%</dd></div>
        </dl>
    </div></section>
    <div class="row g-3 mb-3">
        @foreach($groups as $group => $entries)
            <section class="col-xl-4"><div class="card content-card h-100">
                <div class="card-header"><h3 class="h6 mb-0">Quotations by {{ strtolower($group) }}</h3></div>
                <div class="table-responsive"><table class="table mb-0">
                    <thead><tr><th>{{ $group }}</th><th>Count</th><th class="text-end">Value</th></tr></thead>
                    <tbody>@forelse($entries as $entry)
                        <tr><td>{{ $entry->name }}</td><td>{{ $entry->quantity }}</td><td class="text-end">₹{{ $money($entry->amount) }}</td></tr>
                    @empty<tr><td colspan="3">No records match these filters.</td></tr>@endforelse</tbody>
                </table></div>
            </div></section>
        @endforeach
    </div>
    <section class="card content-card">
        <div class="card-header"><h3 class="h6 mb-0">Upcoming expirations ({{ $report['upcoming_count'] }})</h3></div>
        <div class="list-group list-group-flush">
            @forelse($report['upcoming'] as $quote)
                <a class="list-group-item list-group-item-action" href="{{ route('admin.business.quotations.show', [$tenant, $quote]) }}">{{ $quote->reference() }} · {{ $quote->recipient['name'] }} · {{ $quote->valid_until->toDateString() }}</a>
            @empty<div class="list-group-item">No eligible quotations expire in the next seven days.</div>@endforelse
        </div>
    </section>
@endsection
