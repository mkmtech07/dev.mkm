@php
    $access = app(\App\Services\Inventory\InventoryAccess::class);
    $inventoryTenant = $inventoryContext->tenant();
    $history = $access->allows($inventoryContext, 'history');
    $finance = $access->allows($inventoryContext, 'finance');
    $links = ['stock.index' => 'Stock overview', 'items.index' => 'Items'];
    if ($history) {
        $links += ['warehouses.show' => 'Warehouses', 'adjustments.index' => 'Stock adjustments', 'transfers.show' => 'Stock transfers',
            'movements.index' => 'Stock movements', 'reports.index' => 'Inventory reports'];
    }
@endphp
<x-admin.sidebar-group label="Inventory" icon="boxes" :active="request()->routeIs('admin.business.inventory.*')">
    @foreach($links as $suffix => $label)
        @php
            $name = 'admin.business.inventory.'.$suffix;
        @endphp
        <x-admin.sidebar-link :href="route($name, $inventoryTenant)" :active="request()->routeIs('admin.business.inventory.'.strtok($suffix, '.').'.*')">
            {{ $label }}
        </x-admin.sidebar-link>
    @endforeach
</x-admin.sidebar-group>
@if($purchasesEnabled && $access->allows($inventoryContext, 'suppliers'))
    <x-admin.sidebar-group label="Purchases" icon="cart-check" :active="request()->routeIs('admin.business.purchases.*')">
        <x-admin.sidebar-link :href="route('admin.business.purchases.suppliers.show', $inventoryTenant)" :active="request()->routeIs('admin.business.purchases.suppliers.*')">
            Suppliers
        </x-admin.sidebar-link>
        @foreach(\App\Http\Controllers\Admin\Inventory\PurchaseController::SECTIONS as $sectionName => $label)
            @if($finance || !in_array($sectionName, ['invoices', 'payments'], true))
                <x-admin.sidebar-link :href="route('admin.business.purchases.documents.index', [$inventoryTenant, $sectionName])"
                    :active="request()->routeIs('admin.business.purchases.documents.*') && request()->route('section') === $sectionName">
                    {{ $label }}
                </x-admin.sidebar-link>
            @endif
        @endforeach
        @if($finance)
            <x-admin.sidebar-link :href="route('admin.business.purchases.reports.index', $inventoryTenant)" :active="request()->routeIs('admin.business.purchases.reports.*')">
                Purchase reports
            </x-admin.sidebar-link>
        @endif
    </x-admin.sidebar-group>
@endif
