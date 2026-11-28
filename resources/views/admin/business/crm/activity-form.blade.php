@extends('layouts.admin')
@section('page-title', 'New CRM activity')
@section('content')
    @include('admin.business.billing.errors')
    <form class="card content-card p-3" method="POST" enctype="multipart/form-data" action="{{ route('admin.business.crm.activity.store', $tenant) }}">
        @csrf
        <div class="row g-3">
            <label class="col-md-8">Subject<input class="form-control" name="subject" required maxlength="160" value="{{ old('subject') }}"></label>
            <label class="col-md-4">Activity type<select class="form-select" name="kind">
                @foreach(\App\Services\Crm\CrmActivities::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', 'task') === $key)>{{ $label }}</option>@endforeach
            </select></label>
            <fieldset class="col-12"><legend class="h6">Link one related record</legend><div class="row g-2">
                @foreach(['lead_id' => 'Lead ID', 'opportunity_id' => 'Opportunity ID', 'customer_id' => 'Customer ID'] as $field => $label)
                    <label class="col-md-4">{{ $label }}<input class="form-control" type="number" min="1" name="{{ $field }}" value="{{ old($field, $related[$field] ?? '') }}"></label>
                @endforeach
            </div></fieldset>
            <label class="col-md-4">Assigned user<select name="assigned_user_id" class="form-select" required>
                @foreach($assignees as $user)<option value="{{ $user->id }}" @selected(old('assigned_user_id', auth()->id()) == $user->id)>{{ $user->name }}</option>@endforeach
            </select></label>
            <label class="col-md-4">Scheduled (IST)<input class="form-control" type="datetime-local" name="scheduled_at" required value="{{ old('scheduled_at') }}"></label>
            <label class="col-md-4">Due (IST)<input class="form-control" type="datetime-local" name="due_at" required value="{{ old('due_at') }}"></label>
            <label class="col-md-4">Priority<select name="priority" class="form-select" required>
                @foreach(\App\Services\Crm\CrmSales::PRIORITIES as $priority)<option value="{{ $priority }}" @selected(old('priority', 'normal') === $priority)>{{ ucfirst($priority) }}</option>@endforeach
            </select></label>
            <label class="col-md-4">Communication direction<select name="direction" class="form-select">
                <option value="">Unspecified</option><option value="incoming" @selected(old('direction') === 'incoming')>Incoming</option>
                <option value="outgoing" @selected(old('direction') === 'outgoing')>Outgoing</option>
            </select></label>
            <label class="col-md-4">Private attachment (PDF, JPEG or PNG)<input class="form-control" type="file" name="attachment" accept="application/pdf,image/jpeg,image/png"></label>
            <label class="col-12">Description<textarea class="form-control" name="description" rows="4" maxlength="3000">{{ old('description') }}</textarea></label>
            <div class="col-12"><button class="btn btn-primary">Save activity</button></div>
        </div>
    </form>
@endsection
