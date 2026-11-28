@php($money = \App\Services\Billing\BillingAmounts::format(...))
<table class="{{ $print ? 'totals' : 'table table-sm mb-0' }}">
    @foreach(['gross_minor' => 'Subtotal', 'discount_minor' => 'Discount', 'taxable_minor' => 'Value before GST',
        'cgst_minor' => 'CGST', 'sgst_minor' => 'SGST', 'utgst_minor' => 'UTGST', 'igst_minor' => 'IGST', 'rounding_minor' => 'Rounding'] as $key => $label)
        @if($quote->$key || in_array($key, ['gross_minor', 'taxable_minor'], true))
            <tr><th>{{ $label }}</th><td class="num text-end">{{ $money($quote->$key) }}</td></tr>
        @endif
    @endforeach
    @if($taxTotal = $quote->cgst_minor + $quote->sgst_minor + $quote->utgst_minor + $quote->igst_minor)
        <tr><th>Total GST</th><td class="num text-end">{{ $money($taxTotal) }}</td></tr>
    @endif
    <tr class="total"><th>Grand total ({{ $quote->supplier['currency'] ?? 'INR' }})</th><td class="num text-end"><strong>{{ $money($quote->total_minor) }}</strong></td></tr>
</table>
