@extends('layouts.admin')
@section('page-title', 'HR dashboard')
@section('content')
    <p class="text-muted">{{ $today }} (IST) · {{ $currentBranch?->name ?? 'All branches' }}</p>
    <div class="row g-3 mb-4">
        @foreach($metrics as $label => $value)
            <div class="col-sm-6 col-lg-4"><div class="card content-card p-3 h-100">
                <div class="text-muted">{{ $label }}</div><div class="fs-3 fw-semibold">{{ number_format($value) }}</div>
            </div></div>
        @endforeach
    </div>
    <div class="row g-3">
        <section class="col-lg-7">
            <div class="card content-card p-3 h-100">
                <h2 class="h5">Active employees by branch and department</h2>
                <div class="table-responsive"><table class="table mb-0">
                    <thead><tr><th scope="col">Branch</th><th scope="col">Department</th><th scope="col">Employees</th></tr></thead>
                    <tbody>@forelse($headcount->where('status', 'active') as $group)
                        <tr><td>{{ $group->branch_name }}</td><td>{{ $group->department ?: 'Unassigned' }}</td><td>{{ $group->employees }}</td></tr>
                    @empty <tr><td colspan="3">No active employees in this scope.</td></tr>
                    @endforelse</tbody>
                </table></div>
            </div>
        </section>
        <section class="col-lg-5">
            <div class="card content-card p-3 h-100">
                <h2 class="h5">Upcoming holidays</h2>
                <ul class="mb-0">@forelse($holidays as $holiday)
                    <li>{{ $holiday->holiday_on }} · {{ $holiday->name }} · {{ $holiday->branch_name ?? 'Business-wide' }}</li>
                @empty <li>No upcoming holidays.</li>
                @endforelse</ul>
            </div>
        </section>
    </div>
    <section class="card content-card p-3 mt-3">
        <h2 class="h5">Attendance recorded today</h2>
        <p class="text-muted">Overnight shifts count toward their start date. Unrecorded days are excluded.</p>
        <ul class="mb-0">@forelse($summary as $status => $count)
            <li>{{ ucfirst(str_replace('_', ' ', $status)) }} · {{ $count }}</li>
        @empty <li>No attendance or approved leave for today.</li>
        @endforelse</ul>
    </section>
@endsection
