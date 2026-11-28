@extends('layouts.admin')
@section('page-title', 'Attendance corrections')
@section('content')
    @include('admin.business.billing.errors')
    @include('admin.business.hr.review-filter')
    @forelse($rows as $correction)
        @php($proposal = json_decode($correction->proposal, true))
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">{{ $correction->employee_name }} · {{ $correction->work_date }}</h2>
            <p>{{ ucfirst($correction->status) }} · {{ $correction->reason }}</p>
            <dl class="row">
                <dt class="col-md-3">Proposed status</dt><dd class="col-md-9">{{ ucfirst(str_replace('_', ' ', $proposal['status'])) }}</dd>
                <dt class="col-md-3">Check-in and check-out (IST)</dt><dd class="col-md-9">{{ collect([$proposal['checked_in_at'], $proposal['checked_out_at']])->map(fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value, 'UTC')->setTimezone(\App\Services\Billing\Gst::TIMEZONE)->format('d M Y H:i') : '—')->implode(' / ') }}</dd>
                <dt class="col-md-3">Proposed overtime</dt><dd class="col-md-9">{{ $proposal['overtime_minutes'] }} min</dd>
            </dl>
            @if($correction->decision_reason)<p class="mb-0">{{ $correction->decision_reason }}</p>@endif
            @if($correction->status === 'pending' && $correction->requested_by !== $membership->user_id && $correction->membership_id !== $membership->id)
                <form method="POST" class="row g-2 align-items-end" action="{{ route('admin.business.hr.attendance.decide', [$tenant, $correction->id]) }}">
                    @csrf
                    <label class="col-md-6">Decision reason <input class="form-control" name="reason" maxlength="500" required></label>
                    <div class="col-auto"><button class="btn btn-primary" name="decision" value="approved">Approve</button> <button class="btn btn-outline-danger" name="decision" value="rejected">Reject</button></div>
                </form>
            @endif
        </section>
    @empty <p>No {{ $status }} attendance corrections.</p>
    @endforelse
    {{ $rows->links() }}
@endsection
