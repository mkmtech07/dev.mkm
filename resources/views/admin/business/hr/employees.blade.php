@extends('layouts.admin')
@section('page-title', 'Employees')
@section('content')
    @include('admin.business.billing.errors')
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.business.hr.employees.create', $tenant) }}" class="btn btn-primary">Add employee</a>
        <a href="{{ route('admin.business.hr.employees.export', [$tenant, ...$filters]) }}" class="btn btn-outline-secondary">Export directory CSV</a>
    </div>
    <form method="GET" class="row g-2 align-items-end mb-3">
        <label class="col-md-4">Name or code <input class="form-control" name="search" maxlength="120" value="{{ $filters['search'] ?? '' }}"></label>
        <label class="col-md-2">Status
            <select class="form-select" name="status"><option value="">All statuses</option>
                @foreach(\App\Models\Hr\Employee::STATUSES as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
        </label>
        @foreach(['branch_id' => ['Branch', $branches], 'department_id' => ['Department', $departments]] as $field => [$label, $options])
            <label class="col-md-2">{{ $label }}
                <select class="form-select" name="{{ $field }}"><option value="">All in scope</option>
                    @foreach($options as $option)
                        <option value="{{ $option->id }}" @selected(($filters[$field] ?? '') == $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
    </form>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th scope="col">Code</th><th scope="col">Employee</th><th scope="col">Branch</th><th scope="col">Department</th><th scope="col">Designation</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr><td>{{ $employee->code }}</td><td><a href="{{ route('admin.business.hr.employees.edit', [$tenant, $employee->id]) }}">{{ $employee->name }}</a></td>
                        <td>{{ $employee->branch }}</td><td>{{ $employee->department ?: '—' }}</td><td>{{ $employee->designation ?: '—' }}</td><td>{{ ucfirst($employee->status) }}</td></tr>
                @empty
                    <tr><td colspan="6">No employees match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $employees->links() }}
@endsection
