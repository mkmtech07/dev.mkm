@extends('layouts.admin')
@section('page-title', 'Sales targets')
@section('content')
    @include('admin.business.billing.errors')
    <p>Sales achievement uses current won opportunity value for deals closed in the target period. Billing reports issued invoice revenue.</p>
    @php($money = fn ($minor) => '₹'.\App\Services\Billing\BillingAmounts::format((int) $minor))
    <form method="GET" action="{{ route('admin.business.crm.targets', $tenant) }}" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <input type="hidden" name="assigned_user_id" value="{{ $filters['assigned_user_id'] ?? '' }}">
        <input type="hidden" name="branch_id" value="{{ $filters['branch_id'] ?? '' }}">
        <label>Period <select name="period" class="form-select">
            <option value="">All periods</option>
            <option value="monthly" @selected(($filters['period'] ?? '') === 'monthly')>Monthly</option>
            <option value="quarterly" @selected(($filters['period'] ?? '') === 'quarterly')>Quarterly</option>
        </select></label>
        <button class="btn btn-outline-primary">Filter targets</button>
        @if(array_filter($filters))<a class="btn btn-outline-secondary" href="{{ route('admin.business.crm.targets', $tenant) }}">Clear filters</a>@endif
    </form>
    @if($manage)
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">Set a target for the selected branch</h2>
            <p>Saving the same period, start month and salesperson updates the existing target. Calendar quarters start in January, April, July and October.</p>
            <form method="POST" action="{{ route('admin.business.crm.target.save', $tenant) }}" class="row g-2">
                @csrf
                <label class="col-md-4">Salesperson <select name="assigned_user_id" class="form-select" required>
                    @foreach($assignees as $id => $name)<option value="{{ $id }}" @selected((int) old('assigned_user_id') === (int) $id)>{{ $name }}</option>@endforeach
                </select></label>
                <label class="col-md-4">Period <select name="period" class="form-select"><option value="monthly">Monthly</option><option value="quarterly" @selected(old('period') === 'quarterly')>Quarterly</option></select></label>
                <label class="col-md-4">Start month <input name="month" type="month" class="form-control" required value="{{ old('month', now(\App\Services\Billing\Gst::TIMEZONE)->format('Y-m')) }}"></label>
                <label class="col-md-4">Amount (INR) <input name="target" class="form-control" inputmode="decimal" required value="{{ old('target', '0.00') }}"></label>
                <label class="col-md-4">Lead count <input name="lead_target" type="number" min="1" max="1000000" class="form-control" value="{{ old('lead_target') }}"></label>
                <label class="col-md-4">Opportunity count <input name="opportunity_target" type="number" min="1" max="1000000" class="form-control" value="{{ old('opportunity_target') }}"></label>
                <div class="col-12"><button class="btn btn-primary">Save target</button></div>
            </form>
        </section>
    @endif
    <section class="card content-card p-3">
        <div class="table-responsive"><table class="table"><thead><tr><th>Period</th><th>Branch</th><th>Salesperson</th><th>Won / target</th><th>Achievement</th><th>Leads / target</th><th>Opportunities / target</th></tr></thead><tbody>
            @forelse($rows as $row)
                @php($starts = \Illuminate\Support\Carbon::parse($row->starts_at, 'UTC')->timezone(\App\Services\Billing\Gst::TIMEZONE))
                <tr><td>{{ ucfirst($row->period) }} from {{ $starts->format('M Y') }}</td><td>{{ $row->branch }}</td><td>{{ $row->assignee }}</td>
                    <td>{{ $money($row->won_minor) }} / {{ $row->target_minor ? $money($row->target_minor) : '—' }}</td>
                    <td>{{ $row->target_minor ? number_format($row->won_minor * 100 / $row->target_minor, 1).'%' : '—' }}</td>
                    <td>{{ $row->leads_created }} / {{ $row->lead_target ?? '—' }}</td><td>{{ $row->opportunities_created }} / {{ $row->opportunity_target ?? '—' }}</td></tr>
            @empty<tr><td colspan="7">No targets in this scope.</td></tr>@endforelse
        </tbody></table></div>
        {{ $rows->links() }}
    </section>
@endsection
