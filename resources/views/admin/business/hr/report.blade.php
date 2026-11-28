@extends('layouts.admin')
@section('page-title', $titles[$report])
@section('content')
    @include('admin.business.billing.errors')
    <nav aria-label="HR reports" class="d-flex flex-wrap gap-2 mb-3">
        @foreach($titles as $key => $title)
            <a class="btn btn-sm {{ $key === $report ? 'btn-primary' : 'btn-outline-secondary' }}" @if($key === $report) aria-current="page" @endif href="{{ route('admin.business.hr.reports', [$tenant, $key]) }}">{{ $title }}</a>
        @endforeach
    </nav>
    <form method="GET" class="row g-2 align-items-end mb-3">
        @if($report === 'leave-balances')
            <label class="col-auto">Year <input class="form-control" type="number" name="year" min="1900" max="9998" value="{{ $filters['year'] }}"></label>
        @elseif($report !== 'headcount')
            <label class="col-auto">From <input class="form-control" type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label class="col-auto">Through <input class="form-control" type="date" name="to" value="{{ $filters['to'] }}"></label>
        @endif
        @php($states = $report === 'headcount' ? \App\Models\Hr\Employee::STATUSES : [...\App\Services\Hr\Attendance::STATUSES, 'clocked_in', 'approved_leave'])
        @if(in_array($report, ['headcount', 'attendance', 'late-early', 'overtime'], true))
            @php($statusField = $report === 'headcount' ? 'employment_status' : 'status')
            <label class="col-auto">Status <select class="form-select" name="{{ $statusField }}"><option value="">All statuses</option>
                @foreach($states as $option)
                    <option value="{{ $option }}" @selected(($filters[$statusField] ?? null) === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                @endforeach
            </select></label>
        @endif
        @foreach(['branch_id' => ['Branch', $branches], 'department_id' => ['Department', $departments]] as $field => [$label, $options])
            <label class="col-md-2">{{ $label }} <select class="form-select" name="{{ $field }}"><option value="">All in scope</option>
                @foreach($options as $option)<option value="{{ $option->id }}" @selected(($filters[$field] ?? '') == $option->id)>{{ $option->name }}</option>@endforeach
            </select></label>
        @endforeach
        <label class="col-md-2">Employee record ID <input class="form-control" type="number" name="employee_id" min="1" value="{{ $filters['employee_id'] ?? '' }}"></label>
        <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
    </form>
    <a class="btn btn-outline-secondary mb-3" href="{{ route('admin.business.hr.reports', [$tenant, $report, ...$filters, 'format' => 'csv']) }}">Export filtered CSV</a>
    <div class="table-responsive"><table class="table">
        <thead><tr>@foreach($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
        <tbody>@forelse($page as $row)
            <tr>@foreach($row as $cell)<td>{{ $cell ?? '—' }}</td>@endforeach</tr>
        @empty <tr><td colspan="{{ count($columns) }}">No records match these filters.</td></tr>
        @endforelse</tbody>
    </table></div>
    {{ $page->links() }}
@endsection
