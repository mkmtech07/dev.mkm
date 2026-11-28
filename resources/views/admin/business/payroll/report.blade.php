@extends('layouts.admin')
@section('title', $titles[$report])
@section('page-title', $titles[$report])
@section('content')
@include('admin.business.billing.errors')
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach($titles as $key => $label)
        <a class="btn btn-sm {{ $key === $report ? 'btn-primary' : 'btn-outline-secondary' }}"
            href="{{ $key === 'ledger' ? route('admin.business.payroll.reconciliation', $tenant) : route('admin.business.payroll.reports', [$tenant, $key]) }}">{{ $label }}</a>
    @endforeach
</div>
<form method="get" class="row g-2 mb-3 align-items-end">
    @foreach(['from' => 'From', 'to' => 'Through'] as $key => $label)
        <label class="col-md-2">{{ $label }} <input type="date" class="form-control" name="{{ $key }}" value="{{ $filters[$key] ?? '' }}"></label>
    @endforeach
    @foreach(['employee_id' => 'Employee ID', 'branch_id' => 'Branch ID', 'department_id' => 'Department ID'] as $key => $label)
        <label class="col-md-2">{{ $label }} <input type="number" min="1" class="form-control" name="{{ $key }}" value="{{ $filters[$key] ?? '' }}"></label>
    @endforeach
    <label class="col-md-2">Status <input name="status" class="form-control" value="{{ $filters['status'] ?? '' }}"></label>
    <div class="col-12"><button class="btn btn-primary">Apply filters</button> <button class="btn btn-outline-secondary" name="format" value="csv">Export CSV</button></div>
</form>
<div class="table-responsive"><table class="table table-sm">
    <thead><tr>@foreach($columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
    <tbody>@forelse($page as $row)
        <tr>@foreach($columns as $key => $column)
            <td>@if($key === 'journal_id' && $row->journal_id)
                <a href="{{ route('admin.business.accounting.journal', [$tenant, $row->journal_id]) }}">{{ $row->journal_id }}</a>
            @else
                {{ str_ends_with($key, '_minor') ? '₹'.number_format($row->{$key} / 100, 2) : $row->{$key} }}
            @endif</td>
        @endforeach</tr>
    @empty<tr><td colspan="{{ count($columns) }}">No records match these filters.</td></tr>@endforelse</tbody>
</table></div>
{{ $page->links() }}
@endsection
