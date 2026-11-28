@php
    $value = fn (string $key, $default = '') => is_scalar($row[$key] ?? $default) ? ($row[$key] ?? $default) : '';
@endphp
<fieldset class="row g-2 align-items-end border rounded mb-3 p-2" data-invoice-line>
    <legend class="visually-hidden">Invoice line</legend>
    <div class="col-md-4">
        <label class="form-label">Item
            <select class="form-select" name="lines[{{ $index }}][item_id]" required>
                <option value="">Select item</option>
                @foreach($items as $option)
                    <option value="{{ $option->id }}" @selected((string) $value('item_id') === (string) $option->id)>{{ $option->name }} · {{ $option->code }} · ₹{{ \App\Services\Billing\BillingAmounts::format($option->selling_minor) }} / {{ $option->unit }}{{ $option->tax_inclusive ? ' incl. GST' : '' }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <div class="col"><label class="form-label">Quantity<input class="form-control" name="lines[{{ $index }}][quantity]" inputmode="decimal" value="{{ $value('quantity', '1') }}" required></label></div>
    <div class="col"><label class="form-label">Price (INR)<input class="form-control" name="lines[{{ $index }}][unit_price]" inputmode="decimal" value="{{ $value('unit_price') }}" placeholder="Catalog price"></label></div>
    <div class="col"><label class="form-label">Discount
        <select class="form-select" name="lines[{{ $index }}][discount_type]">
            @foreach(['none' => 'None', 'fixed' => 'Fixed (INR)', 'percent' => 'Percentage'] as $kind => $label)<option value="{{ $kind }}" @selected($value('discount_type', 'none') === $kind)>{{ $label }}</option>@endforeach
        </select>
    </label></div>
    <div class="col"><label class="form-label">Discount value<input class="form-control" name="lines[{{ $index }}][discount]" inputmode="decimal" value="{{ $value('discount') }}"></label></div>
    <div class="col-auto pb-2"><button class="btn btn-outline-secondary btn-sm" type="button" data-remove-line>Remove</button></div>
</fieldset>
