@extends('layouts.admin')
@section('page-title', 'Create support ticket')
@section('content')
    @include('admin.business.billing.errors')
    <form class="card content-card p-3" action="{{ route('admin.business.crm.support.store', $tenant) }}" method="post" enctype="multipart/form-data">@csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', $key) }}">
        <div class="row g-3">
            <label class="col-md-8">Subject <input name="subject" class="form-control" required maxlength="160" value="{{ old('subject') }}"></label>
            <label class="col-md-4">Category <select name="category_id" class="form-select" required><option value="">Choose category</option>
                @foreach($categories as $id => $name)<option value="{{ $id }}" @selected(old('category_id') == $id)>{{ $name }}</option>@endforeach
            </select></label>
            <label class="col-md-4">Customer record ID <input name="customer_id" list="crm-support-customers" class="form-control" type="number" min="1" value="{{ old('customer_id', $customer) }}">
                <datalist id="crm-support-customers">@foreach($customers as $row)<option value="{{ $row->id }}">{{ $row->code }} · {{ $row->name }}</option>@endforeach</datalist>
            </label>
            <label class="col-md-4">Priority <select name="priority" class="form-select"><option value="">Default ({{ $settings->priority }})</option>
                @foreach(\App\Services\Crm\CrmSales::PRIORITIES as $priority)<option value="{{ $priority }}" @selected(old('priority') === $priority)>{{ ucfirst($priority) }}</option>@endforeach
            </select></label>
            <label class="col-md-4">Assigned user <select name="assigned_user_id" class="form-select"><option value="">Use default routing</option>
                @foreach($assignees as $id => $name)<option value="{{ $id }}" @selected(old('assigned_user_id') == $id)>{{ $name }}</option>@endforeach
            </select></label>
            @if($ordersAvailable)<label class="col-md-6">Related online order number <input name="order_number" class="form-control" maxlength="24" value="{{ old('order_number') }}"></label>@endif
            @if($invoicesAvailable)<label class="col-md-6">Related invoice record ID <input type="number" min="1" name="invoice_id" class="form-control" value="{{ old('invoice_id') }}"></label>@endif
            <label class="col-12">Description <textarea name="description" class="form-control" rows="5" maxlength="6000" required>{{ old('description') }}</textarea></label>
            <div class="col-12"><p class="text-body-secondary mb-1">The description and attachment are visible to the customer when the related order belongs to a signed-in storefront account.</p></div>
            <label class="col-12">Attachment (optional, up to 4 MB) <input name="attachment" type="file" accept="image/jpeg,image/png,application/pdf" class="form-control"></label>
            <div class="col-12"><button class="btn btn-primary">Create ticket</button></div>
        </div>
    </form>
@endsection
