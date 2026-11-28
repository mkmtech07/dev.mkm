@extends('layouts.admin')
@section('page-title', 'Profile correction requests')
@section('content')
    @include('admin.business.billing.errors')
    @include('admin.business.hr.review-filter')
    @forelse($rows as $row)
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">{{ $row->employee_name }} · {{ ucfirst($row->status) }}</h2>
            <dl class="row">
                @foreach($row->proposal as $key => $value)
                    <dt class="col-md-3">{{ ucfirst($key) }}</dt><dd class="col-md-9">{{ $value }}</dd>
                @endforeach
            </dl>
            @if($row->status === 'pending' && $row->requested_by !== $membership->user_id && $row->membership_id !== $membership->id)
                <form method="POST" action="{{ route('admin.business.hr.profile.decide', [$tenant, $row->id]) }}">
                    @csrf
                    <button class="btn btn-primary" name="decision" value="approved">Approve</button>
                    <button class="btn btn-outline-danger" name="decision" value="rejected">Reject</button>
                </form>
            @endif
        </section>
    @empty <p>No {{ $status }} profile correction requests.</p>
    @endforelse
    {{ $rows->links() }}
@endsection
