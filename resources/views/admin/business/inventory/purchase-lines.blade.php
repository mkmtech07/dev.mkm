@php($format = \App\Services\Billing\BillingAmounts::format(...))
<div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Item</th><th>Quantity</th>
        @if($section === 'orders') <th>Received</th> @endif
        @if($section === 'receipts') <th>Returned</th> @endif
        @if($showPrices) <th>Unit price (INR)</th><th>Discount</th><th>Subtotal</th><th>GST</th><th>Total</th> @endif
    </tr></thead>
    <tbody>
        @foreach($lines as $line)
            @php($snapshot = json_decode($line->item_snapshot, true))
            <tr>
                <td>{{ $snapshot['name'] }} <small class="text-secondary">{{ $snapshot['hsn_sac'] ?? $snapshot['code'] }}</small></td>
                <td>{{ $format($line->quantity_milli, 3) }} {{ $snapshot['unit'] }}</td>
                @if($section === 'orders') <td>{{ $format($line->received_milli, 3) }}</td> @endif
                @if($section === 'receipts') <td>{{ $format($line->returned_milli, 3) }}</td> @endif
                @if($showPrices)
                    <td>{{ $format($line->unit_price_minor) }}</td><td>{{ $format($line->discount_minor) }}</td><td>{{ $format($line->taxable_minor) }}</td>
                    <td>{{ $format($line->tax_bps) }}% · {{ $format($line->cgst_minor + $line->sgst_minor + $line->utgst_minor + $line->igst_minor) }}</td>
                    <td>{{ $format($line->total_minor) }}</td>
                @endif
            </tr>
        @endforeach
    </tbody>
</table></div>
