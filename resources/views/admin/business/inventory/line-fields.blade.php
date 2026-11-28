@php
    $name = 'lines['.$index.']';
    $optionKey = $lineType === 'quantity' ? 'line_id' : 'item_id';
    $lineInput = array_filter($lineInput, 'is_scalar');
@endphp
<div class="row g-2 align-items-end mb-2" data-line>
    <label class="col-sm-5 col-lg-4">
        <span class="form-label d-block">Item / line</span>
        <select class="form-select" name="{{ $name }}[{{ $optionKey }}]" required>
            <option value="">Select</option>
            @foreach($lineOptions as $id => $label)
                <option value="{{ $id }}" @selected((string) ($lineInput[$optionKey] ?? '') === (string) $id)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="col-sm-4 col-lg-2"><span class="form-label d-block">Quantity</span><input class="form-control" name="{{ $name }}[quantity]" inputmode="decimal" value="{{ $lineInput['quantity'] ?? '' }}" required></label>
    @if(in_array($lineType, ['priced', 'requisition'], true))
        <label class="col-sm-4 col-lg-2"><span class="form-label d-block">Unit price (INR)</span><input class="form-control" name="{{ $name }}[unit_price]" inputmode="decimal" value="{{ $lineInput['unit_price'] ?? '' }}" required></label>
    @endif
    @if($lineType === 'priced')
        <label class="col-sm-4 col-lg-2">
            <span class="form-label d-block">Discount type</span>
            <select class="form-select" name="{{ $name }}[discount_type]">
                @foreach(['none' => 'None', 'fixed' => 'Fixed (INR)', 'percent' => 'Percent'] as $value => $text)
                    <option value="{{ $value }}" @selected(($lineInput['discount_type'] ?? 'none') === $value)>{{ $text }}</option>
                @endforeach
            </select>
        </label>
        <label class="col-sm-4 col-lg-2"><span class="form-label d-block">Discount</span><input class="form-control" name="{{ $name }}[discount]" value="{{ $lineInput['discount'] ?? '' }}" inputmode="decimal"></label>
        <label class="col-auto"><input class="form-check-input" type="checkbox" name="{{ $name }}[tax_inclusive]" value="1" @checked($lineInput['tax_inclusive'] ?? false)> Price includes GST</label>
    @endif
    <div class="col-auto"><button type="button" class="btn btn-sm btn-outline-secondary" data-remove-line>Remove line</button></div>
</div>
