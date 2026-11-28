@php($format = \App\Services\Billing\BillingAmounts::format(...))
<section class="card content-card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h2 class="h5 mb-0">Inventory</h2>
        <a href="{{ route('admin.business.inventory.stock.index', $business) }}">Stock overview</a>
    </div>
    <dl class="card-body row g-3 mb-0">
        @foreach(['tracked' => 'Tracked products', 'low_stock' => 'Low-stock items', 'out_of_stock' => 'Out-of-stock items', 'pending' => 'Pending purchase orders'] as $key => $label)
            @if(array_key_exists($key, $inventorySummary))
                <div class="col-sm-6 col-xl-3"><dt>{{ $label }}</dt><dd class="mb-0">{{ (int) $inventorySummary[$key] }}</dd></div>
            @endif
        @endforeach
        @foreach(['units' => 'Stock on hand', 'transit' => 'Stock in transit'] as $key => $label)
            <div class="col-sm-6 col-xl-3"><dt>{{ $label }}</dt><dd class="mb-0">
                @forelse($inventorySummary[$key] as $row)
                    <span class="d-block">{{ $format($row->quantity_milli, 3) }} {{ $row->unit }}</span>
                @empty
                    <span class="text-secondary">No stock</span>
                @endforelse
            </dd></div>
        @endforeach
        @foreach(['value_minor' => 'Inventory valuation', 'outstanding' => 'Supplier outstanding'] as $key => $label)
            @if(array_key_exists($key, $inventorySummary))
                <div class="col-sm-6 col-xl-3"><dt>{{ $label }}</dt><dd class="mb-0">₹{{ $format((int) $inventorySummary[$key]) }}</dd></div>
            @endif
        @endforeach
    </dl>
</section>
