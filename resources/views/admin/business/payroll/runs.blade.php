@extends('layouts.admin')
@section('title', 'Payroll Runs')
@section('page-title', 'Payroll Runs')
@section('content')
@include('admin.business.billing.errors')
<form class="card content-card p-3 mb-3" method="post" action="{{ route('admin.business.payroll.run.create', $tenant) }}">
    @include('admin.business.payroll.scope')
    <div class="d-flex gap-3 align-items-end">
        <label>Payroll month <input name="period" type="month" class="form-control" required></label>
        <button class="btn btn-primary">Create draft</button>
    </div>
</form>
<div class="table-responsive"><table class="table">
    <thead><tr><th>Period</th><th>Scope</th><th>Approval status</th></tr></thead>
    <tbody>@forelse($runs as $run)
        <tr><td><a href="{{ route('admin.business.payroll.run', [$tenant, $run->id]) }}">{{ substr($run->period, 0, 7) }}</a></td>
            <td>{{ $run->branch_id ? 'Branch '.$run->branch_id : 'Business-wide' }}</td><td>{{ ucfirst($run->status) }}</td></tr>
    @empty<tr><td colspan="3">No payroll runs.</td></tr>@endforelse</tbody>
</table></div>
{{ $runs->links() }}
@endsection
