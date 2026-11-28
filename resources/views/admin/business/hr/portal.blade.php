@extends('layouts.admin')
@section('page-title', 'My HR')
@section('content')
    @include('admin.business.billing.errors')
    @if($showPersonalPayroll)
        <a class="btn btn-outline-primary mb-3" href="{{ route('admin.business.payroll.me.index', $tenant) }}">Salary history, payslips and financing</a>
    @endif
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">{{ $employee->name }}</h2>
        <dl class="row mb-0">
            <dt class="col-md-3">Employee code</dt><dd class="col-md-9">{{ $employee->code }}</dd>
            <dt class="col-md-3">Joined</dt><dd class="col-md-9">{{ $employee->joined_on }}</dd>
            @foreach(['email' => 'Email', 'phone' => 'Phone', 'address' => 'Address'] as $key => $label)
                <dt class="col-md-3">{{ $label }}</dt><dd class="col-md-9">{{ $employee->personal[$key] ?? '—' }}</dd>
            @endforeach
        </dl>
        <details>
            <summary>Request a contact correction</summary>
            <form method="POST" class="row g-2 align-items-end mt-2" action="{{ route('admin.business.hr.me.profile.correct', $tenant) }}">
                @csrf
                <label class="col-md-4">New email <input class="form-control" type="email" name="hr_personal[email]" maxlength="160"></label>
                <label class="col-md-3">New phone <input class="form-control" type="tel" name="hr_personal[phone]" maxlength="40"></label>
                <label class="col-md-5">New address <input class="form-control" name="hr_personal[address]" maxlength="500"></label>
                <div class="col-auto"><button class="btn btn-primary">Request profile correction</button></div>
            </form>
        </details>
        @if($profileRequests->isNotEmpty())
            <ul class="mt-2 mb-0">@foreach($profileRequests as $row)<li>{{ ucfirst($row->status) }} · {{ substr($row->created_at, 0, 10) }}</li>@endforeach</ul>
        @endif
    </section>
    <div class="row g-3 mb-3">
        <section class="col-lg-6">
            <div class="card content-card p-3 h-100"><h2 class="h5">My shift assignments (IST)</h2>
                <ul class="mb-0">@forelse($shifts as $shift)
                    <li>{{ $shift->name }} · {{ substr($shift->starts_at, 0, 5) }}–{{ substr($shift->ends_at, 0, 5) }} · {{ $shift->starts_on }} – {{ $shift->ends_on ?: 'Open' }}</li>
                @empty <li>No shifts assigned.</li>
                @endforelse</ul>
            </div>
        </section>
        <section class="col-lg-6">
            <div class="card content-card p-3 h-100"><h2 class="h5">Upcoming holidays</h2>
                <ul class="mb-0">@forelse($holidays as $holiday)<li>{{ $holiday->holiday_on }} · {{ $holiday->name }}</li>
                @empty <li>No upcoming holidays on this calendar this year.</li>
                @endforelse</ul>
                {{ $holidays->links() }}
            </div>
        </section>
    </div>
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">My attendance</h2>
        @if($clockEnabled)
            <div class="d-flex gap-2 mb-3">
                @foreach(['in' => 'Check in', 'out' => 'Check out'] as $action => $label)
                    <form method="POST" action="{{ route('admin.business.hr.me.clock', [$tenant, $action]) }}">@csrf
                        <button class="btn {{ $action === 'in' ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        @endif
        <form method="GET" class="row g-2 align-items-end mb-3">
            <label class="col-auto">Attendance from <input type="date" class="form-control" name="from" value="{{ $filters['from'] }}"></label>
            <label class="col-auto">Through <input type="date" class="form-control" name="to" value="{{ $filters['to'] }}"></label>
            <label class="col-auto">Leave balance year <input type="number" class="form-control" name="year" min="1900" max="9998" value="{{ $filters['year'] }}"></label>
            <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
        </form>
        @include('admin.business.hr.attendance-table', ['rows' => $attendance, 'personal' => true])
        @if($attendanceRequests->isNotEmpty())
            <h3 class="h6">Recent attendance corrections</h3>
            <ul class="mb-0">@foreach($attendanceRequests as $row)<li>{{ $row->work_date }} · {{ ucfirst($row->status) }}{{ $row->decision_reason ? ' · '.$row->decision_reason : '' }}</li>@endforeach</ul>
        @endif
    </section>
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">My leave</h2>
        <h3 class="h6">Balances for {{ $filters['year'] }}</h3>
        <ul>@forelse($balances as $row)<li>{{ $row->type_name }} · {{ $row->units / 2 }} days available</li>
        @empty <li>No paid leave allocations for this year.</li>
        @endforelse</ul>
        @if($types->isNotEmpty())
            <details class="mb-3"><summary>Request leave</summary>
                <form method="POST" class="row g-2 mt-2 align-items-end" action="{{ route('admin.business.hr.me.leave.submit', $tenant) }}">@csrf
                    @include('admin.business.hr.leave-fields')
                </form>
            </details>
        @endif
        <div class="table-responsive"><table class="table">
            <thead><tr><th scope="col">Type</th><th scope="col">Dates</th><th scope="col">Days</th><th scope="col">Status</th><th scope="col">Decision</th><th scope="col">Action</th></tr></thead>
            <tbody>@forelse($leave as $row)
                <tr><td>{{ $row->type_name }}</td><td>{{ $row->starts_on }} – {{ $row->ends_on }}</td><td>{{ $row->units / 2 }}</td>
                    <td>{{ ucfirst($row->status) }}</td><td>{{ $row->decision_reason ?: '—' }}</td>
                    <td>@if($row->status === 'pending')
                        <details><summary>Cancel request</summary>
                            <form method="POST" class="mt-2" action="{{ route('admin.business.hr.me.leave.cancel', [$tenant, $row->id]) }}">@csrf
                                <label>Reason <input class="form-control" name="reason" maxlength="500" required></label>
                                <button class="btn btn-sm btn-outline-danger mt-2">Cancel leave request</button>
                            </form>
                        </details>
                    @endif</td>
                </tr>
            @empty <tr><td colspan="6">No leave requests.</td></tr>
            @endforelse</tbody>
        </table></div>
        {{ $leave->links() }}
    </section>
@endsection
