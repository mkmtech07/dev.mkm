@php
    $quotationAccess = app(\App\Services\Quotations\QuotationAccess::class);
    $quotationLinks = ['index' => 'Quotations', 'reports' => 'Quotation reports'];
    if ($quotationContext->branch && $quotationAccess->allows($quotationContext, 'manage', true)) {
        $quotationLinks = ['index' => 'Quotations', 'create' => 'Create quotation', 'reports' => 'Quotation reports'];
    }
    if ($quotationAccess->allows($quotationContext, 'settings', true)) {
        $quotationLinks['settings'] = 'Quotation settings';
    }
@endphp
<x-admin.sidebar-group label="Quotations and estimates" icon="file-earmark-text" :active="request()->routeIs('admin.business.quotations.*')">
    @foreach($quotationLinks as $suffix => $label)
        @php
            $name = 'admin.business.quotations.'.$suffix;
            $active = request()->routeIs($name) || ($suffix === 'index' && request()->routeIs('admin.business.quotations.show', 'admin.business.quotations.edit'));
        @endphp
        <x-admin.sidebar-link :href="route($name, $quotationContext->tenant())" :active="$active">
            {{ $label }}
        </x-admin.sidebar-link>
    @endforeach
</x-admin.sidebar-group>
