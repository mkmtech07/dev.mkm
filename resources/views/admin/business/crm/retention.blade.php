@extends('layouts.admin')
@section('page-title', 'Customer retention')
@section('content')
    @include('admin.business.billing.errors')
    @include('admin.business.crm.transaction-filters')
    @php($summary = $report['summary'])
    <p>Current window {{ $filters['from'] }} through {{ $filters['to'] }}. Prior window {{ $report['prior'] }} through {{ $report['priorEnd'] }}.</p>
    <p>The cohort includes customers with issued invoices in scope through the selected end date. Inactive customers purchased before this window and had no current purchases.</p>
    <div class="row g-2 mb-3">
        @foreach(['Active customers' => $summary->active_count, 'Inactive customers' => $summary->inactive_count, 'First-time purchasers' => $summary->first_time,
            'Repeat purchasers' => $summary->repeat_count, 'Returned after inactivity' => $summary->returned, 'Prior active customers' => $summary->previous_active,
            'Retained from prior period' => $summary->retained, 'Repeat purchase rate' => $summary->active_count ? number_format(100 * $summary->repeat_count / $summary->active_count, 1).'%' : '—',
            'Period-over-period retention' => $summary->previous_active ? number_format(100 * $summary->retained / $summary->previous_active, 1).'%' : '—',
            'Purchases per active customer' => $summary->average_frequency !== null ? number_format($summary->average_frequency, 2) : '—'] as $label => $value)
            <div class="col-6 col-lg-3"><div class="card content-card p-3 h-100">{{ $label }} <strong>{{ $value }}</strong></div></div>
        @endforeach
    </div>
    <p><a href="{{ route('admin.business.crm.retention', [$tenant, ...$filters, 'format' => 'csv']) }}">Export retention CSV</a></p>
    <div class="card content-card p-3"><div class="table-responsive"><table class="table">
        <thead><tr><th>Customer</th><th>First purchase</th><th>Last purchase</th><th>Current purchases</th><th>Prior purchases</th></tr></thead>
        <tbody>@forelse($rows as $row)
            <tr><td><a href="{{ route('admin.business.customers.show', [$tenant, $row->customer_id]) }}">{{ $row->name }}</a> · {{ $row->code }}</td>
                <td>{{ $row->first_on }}</td><td>{{ $row->last_on }}</td><td>{{ $row->current_count }}</td><td>{{ $row->previous_count }}</td></tr>
        @empty<tr><td colspan="5">No issued purchases in this scope.</td></tr>@endforelse</tbody>
    </table></div>{{ $rows->links() }}</div>
@endsection
