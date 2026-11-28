@php
    $billingAccess = app(\App\Services\Billing\BillingAccess::class);
@endphp
<x-admin.sidebar-group label="Billing" icon="receipt" :active="request()->routeIs('admin.business.billing.*')">
    @foreach([
        'items.index' => ['items', 'Items'],
        'invoices.index' => ['invoices', 'Sales Invoices'],
        'payments.index' => ['payments', 'Payments'],
        'credits.index' => ['credits', 'Credit Notes'],
        'reports.index' => ['reports', 'Sales Reports'],
        'settings' => ['settings', 'Billing Settings'],
    ] as $destination => [$ability, $label])
        @if($billingAccess->allows($billingContext, $ability))
            <x-admin.sidebar-link :href="route('admin.business.billing.'.$destination, $billingContext->tenant())"
                :active="request()->routeIs('admin.business.billing.'.$ability, 'admin.business.billing.'.$ability.'.*')">
                {{ $label }}
            </x-admin.sidebar-link>
        @endif
    @endforeach
</x-admin.sidebar-group>
