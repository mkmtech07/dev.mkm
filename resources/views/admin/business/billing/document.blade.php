<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @php
        $heading = $payment ? ($payment->reverses_id ? 'Payment reversal' : ($payment->amount_minor < 0 ? 'Refund receipt' : 'Payment receipt'))
            : ($credit ? 'Credit note' : ['invoice' => 'Sales invoice', 'tax_invoice' => 'Tax invoice', 'bill_of_supply' => 'Bill of supply'][$invoice->document_type]);
        $number = $payment ? '#'.$payment->id : ($credit?->number ?? $invoice->number ?? 'Draft #'.$invoice->id);
        $date = $payment?->payment_date ?? $credit?->credit_date ?? $invoice->invoice_date;
        $money = \App\Services\Billing\BillingAmounts::format(...);
        $supplier = $invoice->supplier;
        $recipient = $invoice->recipient;
        $state = \App\Services\Billing\Gst::STATES[$invoice->place_of_supply];
    @endphp
    <title>{{ $heading }} {{ $number }}</title>
    <style>
        @page { size: A4; margin: 17mm 13mm; }
        body { margin: 0; color: #192535; font: 10px "DejaVu Sans", sans-serif; line-height: 1.45; }
        h1 { margin: 0 0 6px; font-size: 23px; }
        h2 { margin: 0 0 4px; font-size: 11px; text-transform: uppercase; }
        p { margin: 0 0 5px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; }
        th, td { padding: 6px; vertical-align: top; }
        thead { display: table-header-group; background: #edf1f6; }
        .items td { border-bottom: 1px solid #dbe2eb; overflow-wrap: break-word; }
        .items th { font-size: 9px; }
        .items { table-layout: fixed; }
        .parties { margin: 13px 0; border-top: 1px solid #718298; border-bottom: 1px solid #dbe2eb; }
        .parties td { width: 50%; padding: 9px 6px; }
        .meta { color: #40546a; }
        .num { text-align: right; }
        .totals { margin: 10px 0 12px auto; width: 60%; page-break-inside: avoid; }
        .totals td, .totals th { padding: 3px 6px; }
        .total { border-top: 1px solid #718298; font-weight: bold; }
        .section { margin-top: 10px; }
        .logo { width: auto; height: auto; max-width: 135px; max-height: 52px; }
        .draft { color: #904000; font-weight: bold; }
        .actions { margin-bottom: 12px; }
        @media print { .actions { display: none; } }
        @media screen { body { max-width: 850px; margin: 22px auto; padding: 0 15px; font-size: 12px; } }
    </style>
</head>
<body>
    @if($format === 'print')<div class="actions"><button type="button" onclick="window.print()">Print {{ strtolower($heading) }}</button></div>@endif
    @if($logo)<img class="logo" src="{{ $logo }}" alt="Business logo">@endif
    <h1>{{ $heading }} {{ $number }}</h1>
    @if($invoice->status === 'draft')<p class="draft">Draft · Not issued</p>@endif
    <p class="meta">{{ $date->toFormattedDateString() }} · {{ $supplier['branch_name'] }}@if(!$payment && !$credit && $invoice->due_date) · Due {{ $invoice->due_date->toFormattedDateString() }}@endif</p>
    @if($payment || $credit)<p>Original invoice {{ $invoice->number }} · {{ $invoice->invoice_date->toFormattedDateString() }}</p>@endif
    <table class="parties"><tbody><tr>
        <td>
            <h2>Supplier</h2>
            <p><strong>{{ $supplier['legal_name'] }}</strong>@if(!empty($supplier['trade_name'])) · {{ $supplier['trade_name'] }}@endif</p>
            <p>{!! nl2br(e($supplier['address'])) !!}</p>
            <p>{{ \App\Services\Billing\Gst::STATES[$supplier['state_code']] }} ({{ $supplier['state_code'] }})</p>
            @if($supplier['gstin'])<p>GSTIN {{ $supplier['gstin'] }}</p>@endif
            @if(!empty($supplier['phone']))<p>{{ $supplier['phone'] }}</p>@endif
            @if(!empty($supplier['email']))<p>{{ $supplier['email'] }}</p>@endif
        </td>
        <td>
            <h2>Recipient</h2>
            <p><strong>{{ $recipient['name'] }}</strong>@if($recipient['company']) · {{ $recipient['company'] }}@endif</p>
            @if($recipient['address'])<p>{!! nl2br(e($recipient['address'])) !!}</p>@endif
            @if($recipient['delivery_address'] && $recipient['delivery_address'] !== $recipient['address'])
                <p>Delivery address<br>{!! nl2br(e($recipient['delivery_address'])) !!}</p>
            @endif
            @if($recipient['gstin'])<p>GSTIN {{ $recipient['gstin'] }}</p>@endif
            <p>Place of supply {{ $state }} ({{ $invoice->place_of_supply }})</p>
            @if($invoice->document_type === 'tax_invoice')<p>Reverse charge · No</p>@endif
        </td>
    </tr></tbody></table>
    @if($payment)
        <table class="totals">
            <tr><th>Method</th><td class="num">{{ \App\Models\Billing\SalesPayment::METHODS[$payment->method] }}</td></tr>
            @if($payment->reference)<tr><th>Reference</th><td class="num">{{ $payment->reference }}</td></tr>@endif
            @if($payment->reverses_id)<tr><th>Original receipt</th><td class="num">#{{ $payment->reverses_id }}</td></tr>
            @elseif($payment->reversal)<tr><th>Status</th><td class="num">Reversed</td></tr>@endif
            <tr class="total"><th>Amount (INR)</th><td class="num">{{ $money($payment->amount_minor) }}</td></tr>
            <tr><th>Current balance</th><td class="num">{{ $money($invoice->balance_minor) }}</td></tr>
        </table>
        @if($payment->notes)<p>{!! nl2br(e($payment->notes)) !!}</p>@endif
    @else
        @if($credit)<p>Adjustment reason · {{ $credit->reason }}</p>@endif
        <table class="items">
            <thead><tr><th style="width:31%">Item / HSN or SAC</th><th style="width:12%">Quantity</th><th class="num">Unit price</th><th class="num">Discount</th><th class="num">Value</th><th class="num">GST</th><th class="num">Total</th></tr></thead>
            <tbody>
                @foreach($credit?->lines ?? $invoice->lines as $row)
                    @php
                        $line = $credit ? $row->original : $row;
                        $item = $line->item_snapshot;
                        $tax = $row->cgst_minor + $row->sgst_minor + $row->utgst_minor + $row->igst_minor;
                    @endphp
                    <tr>
                        <td><strong>{{ $item['name'] }}</strong><br>{{ $item['code'] }}@if($item['hsn_sac']) · {{ $item['hsn_sac'] }}@endif
                            @if($item['description'])<br>{{ $item['description'] }}@endif</td>
                        <td>{{ $money($row->quantity_milli, 3) }} {{ $item['unit'] }}</td><td class="num">{{ $money($line->unit_price_minor) }}@if($line->tax_inclusive)<br>Incl. GST @endif</td>
                        <td class="num">{{ $money($row->discount_minor) }}</td><td class="num">{{ $money($row->taxable_minor) }}</td>
                        <td class="num">{{ $money($tax) }}<br>{{ $line->tax_bps ? $money($line->tax_bps).'%' : \App\Services\Billing\BillingAmounts::TAX_CLASSES[$line->tax_class] }}
                            @foreach(['cgst' => 'CGST', 'sgst' => 'SGST', 'utgst' => 'UTGST', 'igst' => 'IGST'] as $key => $label)
                                @if($row->{$key.'_minor'})<br>{{ $label }} {{ $money($row->{$key.'_minor'}) }}@endif
                            @endforeach
                        </td>
                        <td class="num">{{ $money($row->total_minor) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @php($values = $credit ?? $invoice)
        <table class="totals">
            <tr><th>Discount</th><td class="num">{{ $money($values->discount_minor) }}</td></tr>
            <tr><th>Value after discount, before GST</th><td class="num">{{ $money($values->taxable_minor) }}</td></tr>
            @foreach(['cgst' => 'CGST', 'sgst' => 'SGST', 'utgst' => 'UTGST', 'igst' => 'IGST'] as $key => $label)
                @if($values->{$key.'_minor'})<tr><th>{{ $label }}</th><td class="num">{{ $money($values->{$key.'_minor'}) }}</td></tr>@endif
            @endforeach
            @if($values->rounding_minor)<tr><th>Rounding</th><td class="num">{{ $money($values->rounding_minor) }}</td></tr>@endif
            <tr class="total"><th>{{ $credit ? 'Credit amount' : 'Grand total' }} (INR)</th><td class="num">{{ $money($values->total_minor) }}</td></tr>
            @if(!$credit && $invoice->status === 'issued')
                <tr><th>Payments applied</th><td class="num">{{ $money($invoice->paid_minor) }}</td></tr>
                <tr><th>Credits applied</th><td class="num">{{ $money($invoice->credited_minor) }}</td></tr>
                <tr><th>Current outstanding</th><td class="num">{{ $money($invoice->balance_minor) }}</td></tr>
            @endif
        </table>
        @if(!$credit)
            @if($invoice->quotation_terms)
                <p class="section">Source quotation {{ $invoice->quotation_terms['number'] }} @if($invoice->quotation_terms['revision']) · Revision {{ $invoice->quotation_terms['revision'] }} @endif</p>
                @if($invoice->quotation_terms['withdrawn'] ?? false)<p class="draft">Withdrawn draft</p>@endif
                @if($invoice->quotation_terms['delivery_date'])<p>Estimated delivery {{ $invoice->quotation_terms['delivery_date'] }}</p>@endif
                @foreach(['terms' => 'Terms and conditions', 'delivery_terms' => 'Delivery terms'] as $field => $label)
                    @if($invoice->quotation_terms[$field])<div class="section"><h2>{{ $label }}</h2><p>{!! nl2br(e($invoice->quotation_terms[$field])) !!}</p></div>@endif
                @endforeach
            @endif
            @foreach(['payment_terms' => 'Payment terms', 'notes' => 'Notes'] as $field => $label)
                @if($invoice->{$field})<div class="section"><h2>{{ $label }}</h2><p>{!! nl2br(e($invoice->{$field})) !!}</p></div>@endif
            @endforeach
            @if(!empty($supplier['bank_details']))<div class="section"><h2>Bank details</h2><p>{!! nl2br(e($supplier['bank_details'])) !!}</p></div>@endif
        @endif
    @endif
    @if(!empty($supplier['signatory']))<div class="section"><h2>Authorized signatory</h2><p>{{ $supplier['signatory'] }}</p></div>@endif
</body>
</html>
