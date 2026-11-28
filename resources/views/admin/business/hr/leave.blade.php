@extends('layouts.admin')
@section('page-title', 'Leave requests')
@section('content')
    @include('admin.business.billing.errors')
    @if($types->isNotEmpty())
        <details class="card content-card p-3 mb-3">
            <summary>Submit for an employee</summary>
            <form method="POST" class="row g-2 mt-2 align-items-end" action="{{ route('admin.business.hr.leave.submit', $tenant) }}">
                @csrf
                <label class="col-md-8">Employee <select class="form-select" name="employee_id" required><option value="">Select employee</option>
                    @foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }} · {{ $employee->branch }}</option>@endforeach
                </select></label>
                @include('admin.business.hr.leave-fields')
            </form>
        </details>
    @else
        <p>No active leave types. An HR administrator can add them in HR settings.</p>
    @endif
    <form method="GET" class="row g-2 mb-3 align-items-end">
        <label class="col-md-4">Employee <select class="form-select" name="employee_id"><option value="">All in scope</option>
            @foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(($filter['employee_id'] ?? null) == $employee->id)>{{ $employee->name }}</option>@endforeach
        </select></label>
        <label class="col-md-3">Status <select class="form-select" name="status"><option value="">All statuses</option>
            @foreach(['pending', 'approved', 'rejected', 'cancelled'] as $option)<option value="{{ $option }}" @selected(($filter['status'] ?? null) === $option)>{{ ucfirst($option) }}</option>@endforeach
        </select></label>
        <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
    </form>
    @forelse($rows as $row)
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">{{ $row->employee_name }} · {{ $row->type_name }}</h2>
            <p>{{ $row->starts_on }} – {{ $row->ends_on }} · {{ $row->units / 2 }} day(s) · {{ $row->paid ? 'Paid' : 'Unpaid' }} · {{ ucfirst($row->status) }}</p>
            <p>{{ $row->reason }}</p>
            @if($row->decision_reason)<p>{{ $row->decision_reason }}</p>@endif
            @if(in_array($row->status, ['pending', 'approved'], true) && $row->requested_by !== $membership->user_id && $row->membership_id !== $membership->id)
                <form method="POST" class="row g-2 align-items-end" action="{{ route('admin.business.hr.leave.decide', [$tenant, $row->id]) }}">@csrf
                    <label class="col-md-6">Decision reason <input class="form-control" name="reason" maxlength="500" required></label>
                    <div class="col-auto">
                        @if($row->status === 'pending')
                            <button class="btn btn-primary" name="decision" value="approved">Approve</button>
                            <button class="btn btn-outline-danger" name="decision" value="rejected">Reject</button>
                        @else
                            <button class="btn btn-outline-danger" name="decision" value="cancelled">Cancel approved leave</button>
                        @endif
                    </div>
                </form>
            @endif
        </section>
    @empty <p>No leave requests match this scope.</p>
    @endforelse
    {{ $rows->links() }}
@endsection
