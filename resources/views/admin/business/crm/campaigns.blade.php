@extends('layouts.admin')
@section('page-title', 'CRM campaigns')
@section('content')
    @include('admin.business.billing.errors')
    <p>Plan campaigns, record attribution, and export contacts with recorded marketing permission.</p>
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">Draft a campaign</h2>
        @if($segments->isEmpty())
            <p class="mb-0">Create an eligible <a href="{{ route('admin.business.crm.segments', $tenant) }}">customer segment</a> first.</p>
        @else
            <form method="POST" action="{{ route('admin.business.crm.campaign.store', $tenant) }}" class="row g-2">
                @csrf
                <label class="col-md-6">Name <input name="name" class="form-control" required maxlength="160" value="{{ old('name') }}"></label>
                <label class="col-md-3">Channel <select name="channel" class="form-select" required>
                    @foreach(\App\Services\Crm\CrmCustomers::CHANNELS as $id => $label)<option value="{{ $id }}" @selected(old('channel') === $id)>{{ $label }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Budget (INR) <input name="budget" class="form-control" inputmode="decimal" required value="{{ old('budget', '0.00') }}"></label>
                <label class="col-md-3">Segment <select name="segment_id" class="form-select" required>
                    @foreach($segments as $segment)<option value="{{ $segment->id }}" @selected((int) old('segment_id') === (int) $segment->id)>{{ $segment->name }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Assigned user <select name="assigned_user_id" class="form-select" required>
                    @foreach($users as $member)<option value="{{ $member->user_id }}" @selected((int) old('assigned_user_id') === (int) $member->user_id)>{{ $member->user->name }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Start date <input type="date" name="starts_on" class="form-control" required value="{{ old('starts_on') }}"></label>
                <label class="col-md-3">End date <input type="date" name="ends_on" class="form-control" required value="{{ old('ends_on') }}"></label>
                <label class="col-12">Description <textarea name="description" class="form-control" rows="3" maxlength="3000">{{ old('description') }}</textarea></label>
                <div class="col-12"><button class="btn btn-primary">Create draft</button></div>
            </form>
        @endif
    </section>
    <section class="card content-card p-3">
        <div class="table-responsive"><table class="table"><thead><tr><th>Campaign</th><th>Channel</th><th>Dates</th><th>Status</th></tr></thead><tbody>
            @forelse($rows as $row)
                <tr><td><a href="{{ route('admin.business.crm.campaign.show', [$tenant, $row->id]) }}">{{ $row->name }}</a></td><td>{{ \App\Services\Crm\CrmCustomers::CHANNELS[$row->channel] }}</td><td>{{ $row->starts_on }} to {{ $row->ends_on }}</td><td>{{ ucfirst($row->status) }}</td></tr>
            @empty<tr><td colspan="4">No campaigns.</td></tr>@endforelse
        </tbody></table></div>
        {{ $rows->links() }}
    </section>
@endsection
