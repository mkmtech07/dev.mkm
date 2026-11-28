@extends('layouts.admin')
@section('title', 'Procurement Planning')
@section('page-title', 'Procurement Planning')
@section('content')
@include('admin.business.billing.errors')
@php($quantity = fn ($value) => \App\Services\Billing\BillingAmounts::format((int) $value, 3))
<div class="d-flex flex-wrap gap-3 mb-3">
    <a href="{{ route('admin.business.purchases.documents.index', [$tenant, 'orders']) }}">Purchase order history</a>
    <a href="{{ route('admin.business.purchases.suppliers.show', $tenant) }}">Supplier directory</a>
    @if(\Illuminate\Support\Facades\Schema::hasTable('erp_purchase_requisitions'))
        <a href="{{ route('admin.business.erp.requisitions', $tenant) }}">Purchase requisitions</a>
    @endif
</div>
<form class="card content-card p-3 mb-3" method="get">
    <div class="row g-3 align-items-end">
        <div class="col-md-4">
            <label for="planning-warehouse" class="form-label">Warehouse</label>
            <select class="form-select" name="warehouse" id="planning-warehouse">
                @foreach($warehouses as $location)
                    <option value="{{ $location->id }}" @selected($warehouse?->id === $location->id)>{{ $location->code }} · {{ $location->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4"><label for="planning-search" class="form-label">Product name or code</label>
            <input class="form-control" id="planning-search" name="search" value="{{ $search }}" maxlength="120"></div>
        <div class="col-md-2">
            <label for="planning-view" class="form-label">Stock view</label>
            <select class="form-select" name="view" id="planning-view">
                <option value="needed" @selected($view === 'needed')>Reorder needed</option>
                <option value="low" @selected($view === 'low')>At or below target</option>
                <option value="all" @selected($view === 'all')>All tracked products</option>
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-primary">Filter</button></div>
    </div>
    @if($supplier)<input type="hidden" name="supplier" value="{{ $supplier }}">@endif
</form>
@if($rows)
    <p>Suggested quantity is the warehouse reorder target less available stock, unreceived purchase orders and dispatched inbound transfers, with a minimum of zero.</p>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th scope="col">Product</th>
            @if($showReservations)<th scope="col">On hand</th><th scope="col">Reserved</th>@endif
            <th scope="col">Available to sell</th><th scope="col">Open purchase quantity</th><th scope="col">Incoming transfers</th>
            <th scope="col">Reorder target</th><th scope="col">Suggested order</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <th scope="row">{{ $row->name }} <small class="d-block text-body-secondary">{{ $row->code }} · {{ $row->unit }}</small></th>
                @if($showReservations)<td>{{ $quantity($row->stock_milli) }}</td><td>{{ $quantity($row->reserved_milli) }}</td>@endif
                <td>{{ $quantity($row->available_milli) }}</td><td>{{ $quantity($row->ordered_milli) }}</td><td>{{ $quantity($row->transfer_milli) }}</td>
                <td>{{ $quantity($row->reorder_milli) }}</td><td>{{ $quantity($row->suggested_milli) }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $showReservations ? 8 : 6 }}">No products match the selected stock view.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
@else
    <p>No active warehouse is available in this workspace scope.</p>
@endif
<section class="mt-4">
    <h2 class="h5">Supplier purchase history</h2>
    <form method="get" class="row g-2 align-items-end mb-3">
        @if($warehouse)<input type="hidden" name="warehouse" value="{{ $warehouse->id }}">@endif
        <input type="hidden" name="view" value="{{ $view }}">
        @if($search)<input type="hidden" name="search" value="{{ $search }}">@endif
        <div class="col-auto">
            <label for="planning-supplier" class="form-label">Supplier</label>
            <select name="supplier" id="planning-supplier" class="form-select" required>
                <option value="">Select</option>
                @foreach($suppliers as $id => $name)
                    <option value="{{ $id }}" @selected($supplier === $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-outline-primary">View orders</button></div>
    </form>
    @if($history)
        <div class="table-responsive"><table class="table align-middle">
            <thead><tr><th scope="col">Order</th><th scope="col">Ordered date</th><th scope="col">Warehouse</th><th scope="col">Status</th></tr></thead>
            <tbody>
            @forelse($history as $order)
                <tr><th scope="row"><a href="{{ route('admin.business.purchases.documents.show', [$tenant, 'orders', $order->id]) }}">{{ $order->number }}</a></th>
                    <td>{{ $order->ordered_on }}</td><td>{{ $order->warehouse }}</td><td>{{ \Illuminate\Support\Str::headline($order->status) }}</td></tr>
            @empty
                <tr><td colspan="4">No purchase orders for this supplier in the current workspace scope.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        {{ $history->links() }}
    @endif
</section>
@endsection
