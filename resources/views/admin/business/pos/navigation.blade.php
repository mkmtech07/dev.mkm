@php
    $pos = app(\App\Services\Pos\PosAccess::class);
    $links = [];
    if ($posEnabled && $pos->allows($posContext, 'operate')) {
        $links['sell'] = 'Open POS';
    }
    if ($posEnabled && $pos->allows($posContext, 'manage')) {
        $links['counters.index'] = 'POS counters';
    }
    $links['shifts.index'] = $posEnabled ? 'Cashier shifts' : 'Reconcile open shifts';
    if ($posEnabled && $pos->allows($posContext, 'operate')) {
        $links['holds.index'] = 'Held bills';
    }
    if ($posEnabled) {
        $links['transactions.index'] = 'POS transactions';
        if ($pos->allows($posContext, 'reports')) $links['reports.index'] = 'POS reports';
        if ($pos->allows($posContext, 'manage')) $links['approvals.index'] = 'Discount approvals';
        if ($pos->allows($posContext, 'settings')) $links['settings.edit'] = 'POS settings';
    }
@endphp
<x-admin.sidebar-group label="Point of sale" icon="cart3" :active="request()->routeIs('admin.business.pos.*')">
    @foreach($links as $suffix => $label)
        @php
            $name = 'admin.business.pos.'.$suffix;
        @endphp
        <x-admin.sidebar-link :href="route($name, $posContext->tenant())" :active="request()->routeIs($name, 'admin.business.pos.'.strtok($suffix, '.').'.*')">
            {{ $label }}
        </x-admin.sidebar-link>
    @endforeach
</x-admin.sidebar-group>
