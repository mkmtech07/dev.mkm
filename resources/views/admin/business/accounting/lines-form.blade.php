@php
    $savedLines = old('lines', $lines ?? []);
    $savedLines = is_array($savedLines) ? array_values(array_filter($savedLines, 'is_array')) : [];
    $openingLines = $kind === 'opening';
@endphp
<div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th>Account</th><th>Debit (₹)</th><th>Credit (₹)</th>
        @if($openingLines)<th>Customer ID</th><th>Supplier ID</th>@endif
    </tr></thead>
    <tbody>
        @foreach(range(0, min(99, max(7, count($savedLines) + 1))) as $index)
            @php($line = $savedLines[$index] ?? [])
            <tr>
                <td><select class="form-select" name="lines[{{ $index }}][account_id]" aria-label="Line {{ $index + 1 }} account">
                    <option value="">Choose account</option>
                    @foreach($accounts as $account)<option value="{{ $account->id }}" @selected(($line['account_id'] ?? null) == $account->id)>{{ $account->code }} · {{ $account->name }}</option>@endforeach
                </select></td>
                @foreach(['debit', 'credit'] as $side)
                    <td><input class="form-control" inputmode="decimal" size="9" aria-label="Line {{ $index + 1 }} {{ $side }}" name="lines[{{ $index }}][{{ $side }}]" value="{{ is_scalar($line[$side] ?? null) ? $line[$side] : '' }}"></td>
                @endforeach
                @if($openingLines)
                    @foreach(['customer_id' => 'customer', 'supplier_id' => 'supplier'] as $field => $label)
                        <td><input class="form-control" type="number" min="1" aria-label="Line {{ $index + 1 }} {{ $label }} ID" name="lines[{{ $index }}][{{ $field }}]" value="{{ is_scalar($line[$field] ?? null) ? $line[$field] : '' }}"></td>
                    @endforeach
                @endif
            </tr>
        @endforeach
    </tbody>
</table></div>
@if($openingLines)<p class="small text-secondary">Enter the directory record ID for customer or supplier control balances. Openings use asset, liability and equity accounts.</p>@endif
