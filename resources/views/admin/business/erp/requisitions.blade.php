@extends('layouts.admin')
@section('title', 'Purchase Requisitions')
@section('page-title', 'Purchase Requisitions')
@section('content')
@include('admin.business.billing.errors')
@if(session('success'))<p class="alert alert-success" role="status">{{ session('success') }}</p>@endif
@php($amount = \App\Services\Billing\BillingAmounts::format(...))
@if($entry)
    <a href="{{ route('admin.business.erp.requisitions', $tenant) }}">All requisitions</a>
    <section class="card content-card p-3 mt-3">
        <h2 class="h5">Requisition #{{ $entry->id }}</h2>
        <dl class="row">
            <dt class="col-sm-3">Warehouse</dt><dd class="col-sm-9">{{ $entry->warehouse }}</dd>
            <dt class="col-sm-3">Supplier</dt><dd class="col-sm-9">{{ $entry->supplier }}</dd>
            <dt class="col-sm-3">Requested delivery</dt><dd class="col-sm-9">{{ $entry->expected_on ?? 'Unspecified' }}</dd>
            @if($entry->notes)<dt class="col-sm-3">Notes</dt><dd class="col-sm-9">{{ $entry->notes }}</dd>@endif
        </dl>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th scope="col">Item</th><th scope="col">Quantity</th><th scope="col">Unit price before GST</th></tr></thead>
                <tbody>
                @foreach($lines as $line)
                    <tr><th scope="row">{{ $line->code }} · {{ $line->name }}</th>
                        <td>{{ $amount($line->quantity_milli, 3) }} {{ $line->unit }}</td><td>₹{{ $amount($line->unit_price_minor) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($entry->purchase_order_id)
            <a href="{{ route('admin.business.purchases.documents.show', [$tenant, 'orders', $entry->purchase_order_id]) }}">Open purchase order</a>
        @elseif($canOrder)
            <form method="post" action="{{ route('admin.business.erp.requisitions.convert', [$tenant, $entry->id]) }}">
                @csrf
                <input type="hidden" name="scope_id" value="{{ $context->branch->id }}">
                <button class="btn btn-primary">Convert to purchase order draft</button>
            </form>
        @endif
    </section>
@else
    @if($showForm)
        <details class="card content-card mb-3" @if($errors->any()) open @endif>
            <summary class="card-header fw-semibold">New purchase requisition</summary>
            @if($warehouses->isEmpty() || $suppliers->isEmpty() || $items->isEmpty())
                <p class="p-3 mb-0">Set up an active branch warehouse, supplier and tracked product to record a requisition.</p>
            @else
                <form class="card-body" method="post" action="{{ route('admin.business.erp.requisitions.store', $tenant) }}">
                    @csrf
                    <input type="hidden" name="scope_id" value="{{ $context->branch->id }}">
                    <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <div class="row g-3 mb-3">
                        <label class="col-md-4"><span class="form-label d-block">Warehouse</span>
                            <select class="form-select" name="warehouse_id" required>
                                @foreach($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="col-md-4"><span class="form-label d-block">Supplier</span>
                            <select class="form-select" name="supplier_id" required>
                                <option value="">Select</option>
                                @foreach($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->code }} · {{ $supplier->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="col-md-4"><span class="form-label d-block">Place of supply</span>
                            <select class="form-select" name="place_of_supply" required>
                                <option value="">Select receiving state</option>
                                @foreach(\App\Services\Billing\Gst::STATES as $code => $state)
                                    <option value="{{ $code }}" @selected((string) old('place_of_supply') === (string) $code ||
                                        (old('place_of_supply') === null && strcasecmp($state, $context->branch->state ?? '') === 0))>{{ $state }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="col-md-4"><span class="form-label d-block">Requested delivery</span>
                            <input class="form-control" type="date" name="expected_on" value="{{ old('expected_on') }}"></label>
                        <label class="col-md-8"><span class="form-label d-block">Notes</span>
                            <textarea class="form-control" name="notes" maxlength="1000">{{ old('notes') }}</textarea></label>
                    </div>
                    @include('admin.business.inventory.line-editor', ['lineType' => 'requisition',
                        'lineOptions' => $items->mapWithKeys(fn ($item) => [$item->id => $item->code.' · '.$item->name.' ('.$item->unit.')'])])
                    <button class="btn btn-primary mt-3">Record requisition</button>
                </form>
            @endif
        </details>
    @elseif(!$context->branch)
        <p>Select a branch to create or convert requisitions.</p>
    @endif
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th scope="col">Requisition</th><th scope="col">Warehouse</th><th scope="col">Supplier</th><th scope="col">Status</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr><th scope="row"><a href="{{ route('admin.business.erp.requisitions.show', [$tenant, $row->id]) }}">#{{ $row->id }}</a></th>
                <td>{{ $row->warehouse }}</td><td>{{ $row->supplier }}</td><td>{{ $row->purchase_order_id ? 'Converted' : 'Requested' }}</td></tr>
        @empty
            <tr><td colspan="4">There are no requisitions in this workspace scope.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
@endif
@endsection
