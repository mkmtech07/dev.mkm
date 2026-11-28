@extends('layouts.admin')
@section('page-title', $record->subject)
@section('content')
    @include('admin.business.billing.errors')
    <div class="card content-card p-3 mb-3">
        <p><strong>{{ \App\Services\Crm\CrmActivities::KINDS[$record->kind] }}</strong> · {{ ucfirst($record->status) }}
            · {{ ucfirst($record->priority) }} priority · Assigned user #{{ $record->assigned_user_id }}</p>
        <p>Scheduled {{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($record->scheduled_at)) }} IST · Due {{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($record->due_at)) }} IST</p>
        @if($record->direction)<p>Direction · {{ ucfirst($record->direction) }}</p>@endif
        @if($record->description)<p class="text-break">{{ $record->description }}</p>@endif
        @if($record->completion_note)<p>Completion · {{ $record->completion_note }}</p>@endif
        <div class="d-flex gap-3 flex-wrap">
            @if($record->lead_id)<a href="{{ route('admin.business.crm.record', [$tenant, 'leads', $record->lead_id]) }}">Related lead</a>@endif
            @if($record->opportunity_id)<a href="{{ route('admin.business.crm.record', [$tenant, 'opportunities', $record->opportunity_id]) }}">Related opportunity</a>@endif
            @if($record->customer_id)<a href="{{ route('admin.business.customers.show', [$tenant, $record->customer_id]) }}">Related customer</a>@endif
            @if($record->attachment)<a href="{{ route('admin.business.crm.activity.attachment', [$tenant, $record->id]) }}">Download private attachment</a>@endif
        </div>
    </div>
    @if($enabled && $record->status === 'open')
        @foreach(['complete' => 'Complete task', 'reschedule' => 'Reschedule', 'assign' => 'Reassign', 'cancel' => 'Cancel activity'] as $action => $label)
            <form method="POST" action="{{ route('admin.business.crm.activity.change', [$tenant, $record->id, $action]) }}" class="card content-card p-3 mb-3">
                @csrf
                <input type="hidden" name="version" value="{{ $record->version }}">
                <div class="row g-2 align-items-end">
                @if($action === 'reschedule')
                    @foreach(['scheduled_at' => 'Scheduled (IST)', 'due_at' => 'Due (IST)'] as $field => $title)
                        <label class="col-md-3">{{ $title }}<input class="form-control" type="datetime-local" name="{{ $field }}" required value="{{ \App\Services\Crm\CrmSales::local($record->$field) }}"></label>
                    @endforeach
                @elseif($action === 'assign')
                    <label class="col-md-4">Assigned user<select name="assigned_user_id" class="form-select" required>
                        @foreach($assignees as $user)<option value="{{ $user->id }}" @selected($user->id === $record->assigned_user_id)>{{ $user->name }}</option>@endforeach
                    </select></label>
                @endif
                <label class="col">{{ match($action) {'complete' => 'Completion note', 'cancel' => 'Cancellation reason', default => 'Note'} }}
                    <input class="form-control" name="note" maxlength="500" @required(in_array($action, ['complete','cancel'], true))>
                </label>
                <div class="col-auto"><button class="btn btn-outline-primary">{{ $label }}</button></div>
                </div>
            </form>
        @endforeach
    @endif
    @include('admin.business.crm.history')
@endsection
