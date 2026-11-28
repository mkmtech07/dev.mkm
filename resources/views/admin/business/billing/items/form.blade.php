@extends('layouts.admin')
@section('page-title', $item->exists ? 'Edit item' : 'Create item')
@section('content')
    @php
        $defaults = [
            'selling_price' => $item->exists ? \App\Services\Billing\BillingAmounts::format($item->selling_minor) : '',
            'purchase_price' => $item->purchase_minor !== null ? \App\Services\Billing\BillingAmounts::format($item->purchase_minor) : '',
            'gst_rate' => \App\Services\Billing\BillingAmounts::format($item->tax_bps),
        ];
    @endphp
    <form class="card content-card" method="POST" action="{{ $item->exists ? route($itemRoute.'update', [$tenant, $item]) : route($itemRoute.'store', $tenant) }}">
        @csrf
        @if($item->exists) @method('PUT') @endif
        @include('admin.business.billing.errors')
        <div class="card-body p-4">
            <div class="row g-3">
                @foreach(['name' => 'Item name', 'code' => 'SKU / item code', 'unit' => 'Unit of measurement', 'category' => 'Category', 'barcode' => 'Barcode', 'hsn_sac' => 'HSN / SAC', 'selling_price' => 'Selling price (INR)', 'purchase_price' => 'Purchase price (INR)', 'gst_rate' => 'GST rate (%)'] as $field => $label)
                    <div class="col-md-4">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        @php($value = old($field, $defaults[$field] ?? $item->{$field}))
                        <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" value="{{ is_scalar($value) ? $value : '' }}" @required(in_array($field, ['name', 'code', 'unit', 'selling_price'], true))>
                    </div>
                @endforeach
                <div class="col-md-4"><label class="form-label" for="type">Item type</label><select class="form-select" id="type" name="type"><option value="product" @selected(old('type', $item->type) === 'product')>Product</option><option value="service" @selected(old('type', $item->type) === 'service')>Service</option></select></div>
                <div class="col-md-4"><label class="form-label" for="tax_class">Tax classification</label><select class="form-select" id="tax_class" name="tax_class">@foreach(\App\Services\Billing\BillingAmounts::TAX_CLASSES as $key => $label)<option value="{{ $key }}" @selected(old('tax_class', $item->tax_class) === $key)>{{ $label }}</option>@endforeach</select></div>
                @if($inventoryEnabled)
                    <div class="col-md-4"><label class="form-label" for="reorder_level">Reorder level</label><input class="form-control" id="reorder_level" name="reorder_level" inputmode="decimal" value="{{ old('reorder_level', \App\Services\Billing\BillingAmounts::format($item->reorder_milli, 3)) }}"></div>
                    <div class="col-12 form-check ms-2"><input type="hidden" name="track_inventory" value="0"><input id="track_inventory" class="form-check-input" type="checkbox" name="track_inventory" value="1" @checked(old('track_inventory', $item->track_inventory))><label class="form-check-label" for="track_inventory">Track inventory for this product</label></div>
                @endif
                <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" name="description" id="description" rows="2" maxlength="1000">{{ is_string(old('description', $item->description)) ? old('description', $item->description) : '' }}</textarea></div>
                @foreach(['tax_inclusive' => 'Selling price includes GST', 'active' => 'Available for new invoices'] as $field => $label)
                    <div class="col-sm-6"><input type="hidden" name="{{ $field }}" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="{{ $field }}" id="{{ $field }}" value="1" @checked(old($field, $item->{$field}))><label class="form-check-label" for="{{ $field }}">{{ $label }}</label></div></div>
                @endforeach
            </div>
        </div>
        <div class="card-footer d-flex gap-2"><button class="btn btn-primary">Save item</button><a class="btn btn-light" href="{{ route($itemRoute.'index', $tenant) }}">Cancel</a></div>
    </form>
@endsection
