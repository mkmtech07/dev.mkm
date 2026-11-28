@php($item = $catalog->get($line['item_id'] ?? 0))
<tr data-quote-line>
    <td class="text-break">
        <strong data-display-item>{{ $item ? $item->name.' · '.$item->code : (isset($line['item_id']) ? 'Item #'.$line['item_id'] : '') }}</strong>
        <span class="d-block small text-secondary" data-display-unit>{{ $item?->unit }}</span>
        <input type="hidden" data-field="item_id" name="lines[{{ $index }}][item_id]" value="{{ $line['item_id'] ?? '' }}">
    </td>
    <td><input class="form-control" aria-label="Quantity" inputmode="decimal" size="7" required data-field="quantity" name="lines[{{ $index }}][quantity]" value="{{ $line['quantity'] ?? '1' }}"></td>
    <td><input class="form-control" aria-label="Unit price in rupees" inputmode="decimal" size="9" placeholder="Catalog price"
        data-field="unit_price" name="lines[{{ $index }}][unit_price]" value="{{ $line['unit_price'] ?? '' }}"></td>
    <td>
        <select class="form-select" aria-label="Discount type" data-field="discount_type" name="lines[{{ $index }}][discount_type]">
            @foreach(['none' => 'None', 'fixed' => 'Fixed ₹', 'percent' => 'Percent'] as $value => $label)
                <option value="{{ $value }}" @selected(($line['discount_type'] ?? 'none') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input class="form-control mt-1" aria-label="Discount value" inputmode="decimal" size="7" data-field="discount" name="lines[{{ $index }}][discount]" value="{{ $line['discount'] ?? '' }}">
    </td>
    <td class="text-end text-nowrap" data-line-total>—</td>
    <td><button class="btn btn-sm btn-outline-danger" type="button" data-remove-line aria-label="Remove line"><i class="bi bi-trash" aria-hidden="true"></i></button></td>
</tr>
