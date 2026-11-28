@extends('layouts.admin')
@section('title', 'Enterprise Reports')
@section('page-title', 'Enterprise Reports')
@section('content')
@include('admin.business.erp.feedback')
<form method="get" class="row g-2 align-items-end mb-3">
    @include('admin.business.erp.fields', ['fields' => [
        'report' => ['Report', collect($catalog)->map(fn ($entry) => $entry[0])->all(), $key],
        'from' => ['From', 'date', request('from')], 'to' => ['To', 'date', request('to')],
        'year' => ['Financial year starting year (optional)', 'number', $window->year],
        'branch' => ['Branch ID (optional)', 'number', $filters['branch'] ?? null],
        ...(in_array($key, ['products','turnover','slow','procurement','suppliers'], true) ? ['warehouse' => ['Warehouse ID (optional)', 'number', $filters['warehouse'] ?? null]] : []),
        ...($key === 'payroll' ? ['department' => ['Department ID (optional)', 'number', $filters['department'] ?? null]] : []),
        ...(in_array($key, ['projects','tasks','project-finances'], true) ? ['project' => ['Project ID (optional)', 'number', $filters['project'] ?? null]] : []),
        ...(in_array($key, ['assets','maintenance','depreciation'], true) ? ['category' => ['Asset category ID (optional)', 'number', $filters['category'] ?? null]] : []),
        ...(in_array($key, ['procurement','projects','tasks','assets','maintenance','depreciation'], true) ? ['status' => ['Status (optional)', 'text', $filters['status'] ?? null]] : []),
    ]])
    <div class="col-auto mb-2"><button class="btn btn-primary">Run report</button></div>
</form>
<h2 class="h5">{{ $catalog[$key][0] }}</h2>
<p>{{ $catalog[$key][2] }} Window {{ $window->from }} through {{ $window->to }}. Currency amounts are in paise.</p>
<a class="btn btn-outline-primary mb-3" href="{{ route('admin.business.erp.reports.export', [$tenant, ...request()->except('page'), 'report' => $key]) }}">Export CSV</a>
@if(count($rows))
    <div class="table-responsive">
        <table class="table table-striped">
            @php($columns = array_keys($rows->items()[0]))
            <thead><tr>@foreach($columns as $column)<th scope="col">{{ str($column)->replace('_minor', ' (paise)')->headline() }}</th>@endforeach</tr></thead>
            <tbody>@foreach($rows as $row)<tr>@foreach($columns as $column) <td>{{ is_bool($row[$column] ?? null) ? ($row[$column] ? 'Yes' : 'No') : ($row[$column] ?? 'Unavailable') }}</td> @endforeach</tr>@endforeach</tbody>
        </table>
    </div>
@else
    <p>No records match the current filters.</p>
@endif
{{ $rows->links() }}
@endsection
