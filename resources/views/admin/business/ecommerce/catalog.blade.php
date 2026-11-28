@extends('layouts.admin')
@section('page-title', 'Online products')
@section('content')
    @include('admin.business.billing.errors')
    <a href="{{ route('admin.business.ecommerce.index', $tenant) }}" class="btn btn-outline-secondary mb-3">E-commerce</a>
    <div class="card content-card table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>SKU</th><th>Billing item</th><th>Catalog price</th><th>Online title</th><th>Publication</th><th></th></tr></thead>
        <tbody>
        @forelse($items as $item)
            <tr><td>{{ $item->code }}</td><td>{{ $item->name }}</td><td>₹{{ \App\Services\Billing\BillingAmounts::format($item->selling_minor) }}</td>
                <td>{{ $item->title ?: '—' }}</td><td>{{ $item->active && $item->published ? 'Published' : 'Hidden' }}</td>
                <td><a href="{{ route('admin.business.ecommerce.product', [$tenant, $item->id]) }}">Edit online listing</a></td></tr>
        @empty
            <tr><td colspan="6">Add products to the Billing catalog to list them here.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-3">{{ $items->links() }}</div>
@endsection
