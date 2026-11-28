@php($action = $section === 'orders' ? 'orders.store' : 'invoices.store')
<form class="card-body row g-3" method="POST" action="{{ route('admin.business.purchases.'.$action, $tenant) }}">
    @csrf
    @include('admin.business.inventory.request-key')
    @if($linked)
        <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'receipt_id', 'label' => 'Goods receipt', 'options' => $receipts->pluck('number', 'id')])</div>
    @else
        <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'warehouse_id', 'label' => 'Warehouse', 'options' => $warehouses->pluck('name', 'id')])</div>
        <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'supplier_id', 'label' => 'Supplier',
            'options' => $suppliers->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name])])</div>
        <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'place_of_supply', 'label' => 'Receiving state', 'options' => \App\Services\Billing\Gst::STATES])</div>
        <div class="col-12">@include('admin.business.inventory.line-editor', ['lineType' => 'priced',
            'lineOptions' => $items->mapWithKeys(fn ($i) => [$i->id => $i->code.' · '.$i->name.' ('.$i->unit.', GST '.\App\Services\Billing\BillingAmounts::format($i->tax_bps).'%)'])])</div>
    @endif
    @if($section === 'orders')
        <label class="col-md-4"><span class="form-label d-block">Expected delivery</span><input type="date" class="form-control" name="expected_on" min="{{ $today }}" value="{{ old('expected_on') }}"></label>
        <label class="col-md-8"><span class="form-label d-block">Payment terms</span><input class="form-control" name="payment_terms" maxlength="500" value="{{ old('payment_terms') }}" placeholder="Uses supplier terms when blank"></label>
    @else
        <label class="col-md-4"><span class="form-label d-block">Supplier invoice reference</span><input class="form-control" name="supplier_reference" maxlength="120" value="{{ old('supplier_reference') }}" required></label>
        <label class="col-md-4"><span class="form-label d-block">Invoice date</span><input type="date" class="form-control" name="invoice_date" max="{{ $today }}" value="{{ old('invoice_date', $today) }}" required></label>
    @endif
    <label class="col-12"><span class="form-label d-block">Notes</span><textarea class="form-control" name="notes" maxlength="1000">{{ old('notes') }}</textarea></label>
    <div class="col-12"><button class="btn btn-primary">{{ $section === 'orders' ? 'Save draft order' : 'Record purchase invoice' }}</button></div>
</form>
