@extends('layouts.admin')
@section('title', 'Items')
@section('page-title', 'Items')

@section('content')
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h5 mb-0">{{ $tenant->name }}</h2>
        @if($manageItems)<a class="btn btn-primary" href="{{ route($itemRoute.'create', $tenant) }}">Create item</a>@endif
    </div>
    <section class="card content-card">
        @include('admin.business.billing.errors')
        <form class="card-body row g-2 align-items-end" method="GET" action="{{ route($itemRoute.'index', $tenant) }}">
            <div class="col-sm-5"><label for="item-search" class="form-label">Name, SKU or barcode</label><input id="item-search" class="form-control" type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}"></div>
            <div class="col-sm"><label for="item-type" class="form-label">Type</label><select id="item-type" class="form-select" name="type"><option value="">All types</option>@foreach(['product', 'service'] as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ ucfirst($type) }}</option>@endforeach</select></div>
            <div class="col-sm"><label for="item-category" class="form-label">Category</label><input id="item-category" class="form-control" name="category" maxlength="100" value="{{ $filters['category'] ?? '' }}"></div>
            @if($manageItems)<div class="col-sm"><label for="item-status" class="form-label">Status</label><select id="item-status" class="form-select" name="status"><option value="">All statuses</option>@foreach(['active', 'inactive'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>@endif
            <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
        </form>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Item</th><th>SKU</th><th>Category / unit</th><th>HSN / SAC</th><th>Selling price</th>@if($manageItems)<th>Purchase price</th>@endif<th>Tax</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td>
                            @if($manageItems)<a href="{{ route($itemRoute.'edit', [$tenant, $item]) }}">{{ $item->name }}</a>@else{{ $item->name }}@endif
                            <div class="small text-secondary">{{ ucfirst($item->type) }}@if($item->barcode) · {{ $item->barcode }}@endif</div>
                        </td>
                        <td>{{ $item->code }}</td><td>{{ $item->category ?: '—' }} / {{ $item->unit }}</td><td>{{ $item->hsn_sac ?: '—' }}</td>
                        <td class="text-nowrap">₹{{ \App\Services\Billing\BillingAmounts::format($item->selling_minor) }}</td>
                        @if($manageItems)<td class="text-nowrap">{{ $item->purchase_minor !== null ? '₹'.\App\Services\Billing\BillingAmounts::format($item->purchase_minor) : '—' }}</td>@endif
                        <td>{{ \App\Services\Billing\BillingAmounts::TAX_CLASSES[$item->tax_class] }}@if($item->tax_bps) · {{ \App\Services\Billing\BillingAmounts::format($item->tax_bps) }}% {{ $item->tax_inclusive ? 'incl.' : 'excl.' }}@endif</td>
                        <td>{{ $item->active ? 'Active' : 'Inactive' }}@if($inventoryEnabled && $item->track_inventory)<div class="small text-secondary">Inventory tracked</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $manageItems ? 8 : 7 }}" class="p-4 text-center text-secondary">No items match your filters.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($items->hasPages())<div class="card-footer">{{ $items->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection
