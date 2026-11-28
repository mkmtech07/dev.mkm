@extends('layouts.admin')
@section('page-title', ($record ? 'Edit ' : 'New ').($isLead ? 'lead' : 'opportunity'))
@section('content')
    @include('admin.business.billing.errors')
    <p>Branch · {{ $branch->name }}</p>
    @if($options->isEmpty() && ($isLead || !$record))
        <p class="alert alert-info">A business administrator must configure {{ $isLead ? 'lead sources' : 'a pipeline' }} in CRM settings.</p>
    @else
    <form method="POST" action="{{ route('admin.business.crm.save', [$tenant, $kind, $record?->id]) }}" class="card content-card p-3">
        @csrf
        @if($record && !$isLead)<input type="hidden" name="version" value="{{ $record->version }}">@endif
        <div class="row g-3">
            <label class="col-md-6">Name <input class="form-control" name="name" required maxlength="160" value="{{ old('name', $record?->name ?? $linkedLead?->name) }}"></label>
            <label class="col-md-3">Estimated value (INR)<input class="form-control" name="value" required inputmode="decimal"
                value="{{ old('value', \App\Services\Billing\BillingAmounts::format($record?->value_minor ?? $linkedLead?->value_minor ?? 0)) }}"></label>
            <label class="col-md-3">Priority
                <select class="form-select" name="priority">
                    @foreach(\App\Services\Crm\CrmSales::PRIORITIES as $priority)<option value="{{ $priority }}" @selected(old('priority', $record?->priority ?? 'normal') === $priority)>{{ ucfirst($priority) }}</option>@endforeach
                </select>
            </label>
            <label class="col-md-4">Assigned user
                <select required class="form-select" name="assigned_user_id">
                    @foreach($assignees as $user)<option value="{{ $user->id }}" @selected(old('assigned_user_id', $record?->assigned_user_id ?? $linkedLead?->assigned_user_id ?? auth()->id()) == $user->id)>{{ $user->name }}</option>@endforeach
                </select>
            </label>
            @if($isLead || !$record)
                @php($field = $isLead ? 'source_id' : 'pipeline_id')
                <label class="col-md-4">{{ $isLead ? 'Lead source' : 'Pipeline' }}
                    <select class="form-select" name="{{ $field }}" required>
                        @foreach($options as $option)<option value="{{ $option->id }}" @selected(old($field, $record?->$field) == $option->id)>{{ $option->name }}</option>@endforeach
                    </select>
                </label>
            @endif
            @if($isLead)
                @foreach(['company' => 'Company', 'contact' => 'Contact person', 'email' => 'Email', 'phone' => 'Phone', 'alternate_phone' => 'Alternate phone'] as $field => $label)
                    <label class="col-md-4">{{ $label }}<input type="{{ $field === 'email' ? 'email' : 'text' }}" class="form-control" name="{{ $field }}" value="{{ old($field, $record?->$field) }}"></label>
                @endforeach
                <label class="col-md-6">Address <input class="form-control" name="address" maxlength="500" value="{{ old('address', $record?->address) }}"></label>
                <label class="col-md-3">Follow-up (IST)<input class="form-control" name="follow_up_at" type="datetime-local" value="{{ old('follow_up_at', \App\Services\Crm\CrmSales::local($record?->follow_up_at)) }}"></label>
                <label class="col-md-3">Tags (comma separated)<input class="form-control" name="tags" maxlength="300" value="{{ old('tags', $record ? implode(', ', json_decode($record->tags, true)) : '') }}"></label>
                @error('confirm_duplicate')
                    <label class="col-12"><input type="checkbox" class="form-check-input" name="confirm_duplicate" value="1"> I reviewed the matching contact and confirmed this lead is separate.</label>
                @enderror
            @else
                @if(!$record)
                    <label class="col-md-3">Customer ID <input class="form-control" name="customer_id" type="number" min="1" value="{{ old('customer_id') }}"></label>
                    <label class="col-md-3">Lead ID <input class="form-control" name="lead_id" type="number" min="1" value="{{ old('lead_id', $linkedLead?->id) }}"></label>
                    <div class="col-12 small text-secondary">
                        Select a <a href="{{ route('admin.business.customers.index', $tenant) }}" target="_blank" rel="noopener">customer</a> or start from a qualified lead.
                    </div>
                @endif
                <label class="col-md-4">Expected close <input class="form-control" name="expected_on" type="date" value="{{ old('expected_on', $record?->expected_on) }}"></label>
                <label class="col-md-8">Next action <input class="form-control" name="next_action" maxlength="500" value="{{ old('next_action', $record?->next_action) }}"></label>
            @endif
            <label class="col-md-3">Catalog item ID (optional) <input class="form-control" name="catalog_item_id" type="number" min="1" value="{{ old('catalog_item_id', $record?->catalog_item_id ?? $linkedLead?->catalog_item_id) }}"></label>
            <label class="col-md-9">Interests <input class="form-control" name="interests" maxlength="1000" value="{{ old('interests', $record?->interests ?? $linkedLead?->interests) }}"></label>
            <label class="col-12">Notes <textarea class="form-control" name="notes" maxlength="3000" rows="3">{{ old('notes', $record?->notes) }}</textarea></label>
            <div class="col-12"><button class="btn btn-primary">Save {{ $isLead ? 'lead' : 'opportunity' }}</button></div>
        </div>
    </form>
    @endif
@endsection
