@extends('layouts.admin')
@section('page-title', 'Leave balances')
@section('content')
    @include('admin.business.billing.errors')
    @if($manage && $types->isNotEmpty())
        <details class="card content-card p-3 mb-3">
            <summary>Record a balance event</summary>
            <form method="POST" class="row g-2 mt-2 align-items-end" action="{{ route('admin.business.hr.leave.allocate', $tenant) }}">
                @csrf
                <label class="col-md-3">Employee <select class="form-select" name="employee_id" required><option value="">Select employee</option>
                    @foreach($employees as $option)<option value="{{ $option->id }}" @selected($employee?->id === $option->id)>{{ $option->name }} · {{ $option->branch }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Leave type <select class="form-select" name="leave_type_id" required><option value="">Select type</option>
                    @foreach($types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Event <select class="form-select" name="kind">
                    @foreach(['annual' => 'Annual allocation', 'opening' => 'Opening balance', 'carry_forward' => 'Carry forward', 'accrual' => 'Manual monthly accrual', 'adjustment' => 'Adjustment'] as $kind => $label)
                        <option value="{{ $kind }}">{{ $label }}</option>
                    @endforeach
                </select></label>
                <label class="col-md-2">Year <input type="number" class="form-control" name="year" min="1900" max="9998" value="{{ $year }}" required></label>
                <label class="col-md-3">Amount (half-days) <input type="number" class="form-control" name="units" min="-732" max="732"></label>
                <label class="col-md-3">Accrual month (1–12) <input type="number" class="form-control" name="month" min="1" max="12"></label>
                <label class="col-md-4">Reason <input class="form-control" name="reason" maxlength="500" required></label>
                <div class="col-auto"><button class="btn btn-primary">Record event</button></div>
            </form>
            <p class="text-muted mb-0 mt-2">Annual and carry-forward amounts use the leave type policy. Opening, accrual and adjustment use the entered amount.</p>
        </details>
    @endif
    <form method="GET" class="row g-2 align-items-end mb-3">
        <label class="col-md-4">Employee <select class="form-select" name="employee_id"><option value="">All in scope</option>
            @foreach($employees as $option)<option value="{{ $option->id }}" @selected($employee?->id === $option->id)>{{ $option->name }}</option>@endforeach
        </select></label>
        <label class="col-md-2">Year <input type="number" class="form-control" name="year" min="1900" max="9998" value="{{ $year }}" required></label>
        <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
    </form>
    <div class="table-responsive"><table class="table">
        <thead><tr><th scope="col">Employee</th><th scope="col">Leave type</th><th scope="col">Days remaining</th></tr></thead>
        <tbody>@forelse($rows as $row)
            <tr><td><a href="{{ route('admin.business.hr.leave.balances', [$tenant, 'employee_id' => $row->employee_id, 'year' => $year]) }}">{{ $row->employee_name }}</a></td>
                <td>{{ $row->type_name }}</td><td>{{ $row->units / 2 }}</td></tr>
        @empty <tr><td colspan="3">No balance events for these filters.</td></tr>
        @endforelse</tbody>
    </table></div>
    {{ $rows->links() }}
    @if($events)
        <h2 class="h5">Balance history for {{ $employee->name }}</h2>
        <div class="table-responsive"><table class="table">
            <thead><tr><th scope="col">Leave type</th><th scope="col">Event</th><th scope="col">Days</th><th scope="col">Reason</th><th scope="col">Recorded (UTC)</th></tr></thead>
            <tbody>@forelse($events as $event)
                <tr><td>{{ $event->type_name }}</td><td>{{ ucfirst(str_replace('_', ' ', $event->kind)) }}</td><td>{{ $event->units / 2 }}</td><td>{{ $event->reason }}</td><td>{{ $event->created_at }}</td></tr>
            @empty <tr><td colspan="5">No events for this employee and year.</td></tr>
            @endforelse</tbody>
        </table></div>
        {{ $events->links() }}
    @endif
@endsection
