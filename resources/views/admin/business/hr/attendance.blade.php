@extends('layouts.admin')
@section('page-title', 'Attendance')
@section('content')
    @include('admin.business.billing.errors')
    <details class="card content-card p-3 mb-3">
        <summary>Record attendance</summary>
        <form method="POST" class="row g-2 align-items-end mt-2" action="{{ route('admin.business.hr.attendance.manual', $tenant) }}">
            @csrf
            <label class="col-md-7">Employee <select class="form-select" name="employee_id" required><option value="">Select employee</option>
                @foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }} · {{ $employee->branch }}</option>@endforeach
            </select></label>
            <label class="col-md-5">Work date <input class="form-control" type="date" name="work_date" required></label>
            @include('admin.business.hr.attendance-fields', ['personal' => false, 'row' => null])
            <div class="col-auto"><button class="btn btn-primary">Record attendance</button></div>
        </form>
    </details>
    <form method="GET" class="row g-2 align-items-end mb-3">
        <label class="col-auto">From <input class="form-control" type="date" name="from" value="{{ $filters['from'] }}"></label>
        <label class="col-auto">Through <input class="form-control" type="date" name="to" value="{{ $filters['to'] }}"></label>
        <label class="col-md-4">Employee <select class="form-select" name="employee_id"><option value="">All in scope</option>
            @foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(($filters['employee_id'] ?? null) == $employee->id)>{{ $employee->name }}</option>@endforeach
        </select></label>
        <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
    </form>
    @include('admin.business.hr.attendance-table', ['personal' => false])
@endsection
