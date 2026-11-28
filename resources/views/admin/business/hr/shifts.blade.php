@extends('layouts.admin')
@section('page-title', 'Shifts')
@section('content')
    @include('admin.business.billing.errors')
    @php($week = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])
    @if($manage)
        <form class="card content-card p-3 mb-4" method="POST" action="{{ route('admin.business.hr.shifts.save', $tenant) }}">
            @csrf
            <h2 class="h5">Add work shift</h2>
            <div class="row g-2">
                <label class="col-md-5">Name <input class="form-control" name="name" required maxlength="100"></label>
                <label class="col-md-4">Branch <select class="form-select" name="branch_id"><option value="">All branches</option>
                    @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                </select></label>
                @foreach(['starts_at' => 'Start time (IST)', 'ends_at' => 'End time (IST)'] as $field => $label)
                    <label class="col-md-3">{{ $label }} <input class="form-control" type="time" name="{{ $field }}" required></label>
                @endforeach
                @foreach(['break_minutes' => ['Break minutes', 720], 'grace_minutes' => ['Grace minutes', 180]] as $field => [$label, $max])
                    <label class="col-md-3">{{ $label }} <input class="form-control" type="number" name="{{ $field }}" required min="0" max="{{ $max }}" value="0"></label>
                @endforeach
                <label class="col-md-3">Effective from <input class="form-control" type="date" name="starts_on" required></label>
                <label class="col-md-3">Effective through <input class="form-control" type="date" name="ends_on"></label>
                <fieldset class="col-12"><legend class="fs-6 mb-1">Working days</legend>
                    @foreach($week as $number => $label)
                        <label class="me-2"><input class="form-check-input" type="checkbox" name="days[]" value="{{ $number }}" @checked($number <= 5)> {{ $label }}</label>
                    @endforeach
                </fieldset>
            </div>
            <div class="mt-2"><button class="btn btn-primary">Add shift</button></div>
        </form>
        <form class="card content-card p-3 mb-4" method="POST" action="{{ route('admin.business.hr.shifts.assign', $tenant) }}">
            @csrf
            <h2 class="h5">Assign employee shift</h2>
            <div class="row g-2 align-items-end">
                <label class="col-md-3">Employee <select class="form-select" name="employee_id" required><option value="">Select employee</option>
                    @foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }} · {{ $employee->branch }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Shift <select class="form-select" name="shift_id" required><option value="">Select shift</option>
                    @foreach($options as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                </select></label>
                <label class="col-md-2">From <input class="form-control" type="date" name="starts_on" required></label>
                <label class="col-md-2">Through <input class="form-control" type="date" name="ends_on"></label>
                <div class="col-auto"><button class="btn btn-outline-primary">Assign shift</button></div>
            </div>
        </form>
    @endif
    <section class="mb-4">
        <h2 class="h5">Work shifts</h2>
        <div class="table-responsive"><table class="table">
            <thead><tr><th scope="col">Shift</th><th scope="col">Hours (IST)</th><th scope="col">Working days</th><th scope="col">Break / grace</th><th scope="col">Effective dates</th><th scope="col">Status</th>@if($manage)<th scope="col">Action</th>@endif</tr></thead>
            <tbody>@forelse($shifts as $shift)
                <tr><td>{{ $shift->name }}</td><td>{{ substr($shift->starts_at, 0, 5) }}–{{ substr($shift->ends_at, 0, 5) }}{{ $shift->ends_at < $shift->starts_at ? ' overnight' : '' }}</td>
                    <td>{{ collect($week)->filter(fn ($day, $key) => $shift->working_days & (1 << ($key - 1)))->implode(', ') }}</td>
                    <td>{{ $shift->break_minutes }} / {{ $shift->grace_minutes }} min</td><td>{{ $shift->starts_on }} – {{ $shift->ends_on ?: 'Open' }}</td><td>{{ $shift->active ? 'Active' : 'Retired' }}</td>
                    @if($manage)
                        <td><form method="POST" action="{{ route('admin.business.hr.shifts.state', [$tenant, $shift->id]) }}">@csrf
                            <button class="btn btn-sm btn-outline-secondary" name="active" value="{{ $shift->active ? 0 : 1 }}">{{ $shift->active ? 'Retire' : 'Reactivate' }}</button>
                        </form></td>
                    @endif
                </tr>
            @empty <tr><td colspan="{{ $manage ? 7 : 6 }}">No work shifts in this scope.</td></tr>
            @endforelse</tbody>
        </table></div>
        {{ $shifts->links() }}
    </section>
    <section>
        <h2 class="h5">Assignments</h2>
        <div class="table-responsive"><table class="table">
            <thead><tr><th scope="col">Employee</th><th scope="col">Shift</th><th scope="col">From</th><th scope="col">Through</th><th scope="col">Status</th></tr></thead>
            <tbody>@forelse($assignments as $row)
                <tr><td>{{ $row->employee_name }}</td><td>{{ $row->shift_name }}</td><td>{{ $row->starts_on }}</td><td>{{ $row->ends_on ?: 'Open' }}</td><td>
                    @if($row->cancelled_at)
                        Cancelled
                    @elseif($manage && $row->starts_on > \App\Services\Hr\WorkCalendar::local('today')->toDateString())
                        <details><summary>Scheduled · Cancel assignment</summary>
                            <form class="mt-2" method="POST" action="{{ route('admin.business.hr.shifts.assignment.cancel', [$tenant, $row->id]) }}">@csrf
                                <label>Reason <input class="form-control form-control-sm" name="reason" maxlength="500" required></label>
                                <button class="btn btn-sm btn-outline-danger mt-2">Cancel future assignment</button>
                            </form>
                        </details>
                    @else
                        Scheduled
                    @endif
                </td></tr>
            @empty <tr><td colspan="5">No shifts have been assigned.</td></tr>
            @endforelse</tbody>
        </table></div>
        {{ $assignments->links() }}
    </section>
@endsection
