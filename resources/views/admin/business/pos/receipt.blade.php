@php
    $money = \App\Services\Billing\BillingAmounts::format(...);
    $supplier = $invoice->supplier;
    $buyer = $invoice->recipient;
    $methods = \App\Models\Billing\SalesPayment::METHODS;
    $taxes = ['CGST' => $invoice->cgst_minor, 'SGST' => $invoice->sgst_minor, 'UTGST' => $invoice->utgst_minor, 'IGST' => $invoice->igst_minor];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $invoice->number }}</title>
    <style>
        @page { size: auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 1rem auto; max-width: {{ $size }}mm; font: {{ $size === 58 ? '9' : '10' }}pt/1.36 system-ui, sans-serif; color: #111; background: #eee; }
        main { padding: 3mm; background: #fff; overflow-wrap: anywhere; }
        nav { margin: 0 0 .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .35rem .55rem; font-size: .8rem; }
        button { padding: .3rem .5rem; cursor: pointer; }
        header { text-align: center; border-bottom: 1px dashed #555; padding-bottom: .55em; }
        h1 { font-size: 1.25em; margin: .15em 0; } p { margin: .25em 0; }
        img { display: block; margin: 0 auto .4em; max-width: 32mm; max-height: 13mm; object-fit: contain; }
        dl { display: grid; grid-template-columns: 1fr auto; gap: .2em .4em; margin: .5em 0; } dd { margin: 0; text-align: right; }
        table { width: 100%; border-collapse: collapse; margin: .5em 0; } th, td { padding: .2em 0; vertical-align: top; }
        th { text-align: left; border-block: 1px dashed #555; } .num { text-align: right; white-space: nowrap; padding-left: .3em; }
        .total { font-weight: 750; font-size: 1.12em; } .rule { border-top: 1px dashed #555; padding-top: .5em; }
        .wrap { white-space: pre-line; } .center { text-align: center; } tr { break-inside: avoid; }
        @media print { body { margin: 0; width: {{ $size }}mm; background: white; } nav { display: none; } }
    </style>
</head>
<body>
    <nav>
        <button onclick="window.print()">Print {{ $size }} mm</button>
        @foreach([58, 80] as $paper)@if($paper !== $size)<a href="{{ route('admin.business.pos.transactions.receipt', [$tenant, $transaction->id, 'paper' => $paper]) }}">{{ $paper }} mm</a>@endif @endforeach
        @if($canPrintInvoice)<a href="{{ route('admin.business.billing.invoices.document', [$tenant, $invoice, 'pdf']) }}">A4 PDF</a>
        @else <span>Ask a manager for the full invoice.</span> @endif
    </nav>
    <main>
        <header>
            @if($logo)<img src="{{ $logo }}" alt="Business logo">@endif
            <h1>{{ ($supplier['trade_name'] ?? null) ?: $supplier['legal_name'] }}</h1>
            @if(($supplier['trade_name'] ?? null) && $supplier['trade_name'] !== $supplier['legal_name'])<p>{{ $supplier['legal_name'] }}</p>@endif
            <p class="wrap">{{ $supplier['address'] }}</p>
            @if($supplier['registered'])<p>GSTIN {{ $supplier['gstin'] }}</p>@endif
            @if($settings['header'])<p class="wrap">{{ $settings['header'] }}</p>@endif
        </header>
        <p><strong>{{ $canPrintInvoice ? ['invoice' => 'Sales receipt', 'tax_invoice' => 'Tax invoice', 'bill_of_supply' => 'Bill of supply'][$invoice->document_type] : 'Sales receipt' }} {{ $invoice->number }}</strong></p>
        <p>{{ $invoice->issued_at->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }} IST</p>
        <p>{{ $supplier['branch_name'] }} · {{ $settings['counter'] }} ({{ $settings['counter_code'] }})<br>Cashier {{ $settings['cashier'] }}</p>
        @if($supplier['registered'])<p>Place of supply {{ \App\Services\Billing\Gst::STATES[$invoice->place_of_supply] }} ({{ $invoice->place_of_supply }})</p>@endif
        <p>Customer {{ $buyer['name'] }}
            @if($fullDetails)
                @if($buyer['company'])<br>{{ $buyer['company'] }}@endif
                @if($buyer['gstin'])<br>GSTIN {{ $buyer['gstin'] }}@endif
                @if($buyer['address'])<br><span class="wrap">{{ $buyer['address'] }}</span>@endif
            @endif
        </p>
        <table>
            <thead><tr><th>Item</th><th class="num">Amount ₹</th></tr></thead>
            <tbody>@foreach($invoice->lines as $line)
                <tr><td>{{ $line->item_snapshot['name'] }}<br>{{ $money($line->quantity_milli, 3) }} {{ $line->item_snapshot['unit'] }} × ₹{{ $money($line->unit_price_minor) }}
                    @if($supplier['registered'] && $line->item_snapshot['hsn_sac'])
                        <br>{{ $line->item_snapshot['type'] === 'service' ? 'SAC' : 'HSN' }} {{ $line->item_snapshot['hsn_sac'] }}
                    @endif
                    @if($line->tax_bps)<br>GST {{ $money($line->tax_bps) }}% @if($line->tax_inclusive)(incl.)@endif @endif
                    @if($line->discount_minor)<br>Discount ₹{{ $money($line->discount_minor) }}@endif
                </td><td class="num">{{ $money($line->total_minor) }}</td></tr>
            @endforeach</tbody>
        </table>
        <dl class="rule">
            <dt>Item subtotal</dt><dd>₹{{ $money($invoice->gross_minor) }}</dd>
            @if($invoice->discount_minor)<dt>Discounts</dt><dd>−₹{{ $money($invoice->discount_minor) }}</dd>@endif
            @if(array_sum($taxes))<dt>Value before GST</dt><dd>₹{{ $money($invoice->taxable_minor) }}</dd>@endif
            @foreach($taxes as $label => $amount)@if($amount)<dt>{{ $label }}</dt><dd>₹{{ $money($amount) }}</dd>@endif @endforeach
            @if($invoice->rounding_minor)<dt>Rounding</dt><dd>₹{{ $money($invoice->rounding_minor) }}</dd>@endif
            <dt class="total">Total</dt><dd class="total">₹{{ $money($invoice->total_minor) }}</dd>
        </dl>
        <dl class="rule">
            @foreach($invoice->payments as $payment)<dt>{{ $methods[$payment->method] }}</dt><dd>₹{{ $money($payment->amount_minor) }}</dd>@endforeach
            @if($transaction->cash_tendered_minor)
                <dt>Tendered</dt><dd>₹{{ $money($transaction->cash_tendered_minor) }}</dd><dt>Change</dt><dd>₹{{ $money($transaction->cash_change_minor) }}</dd>
            @endif
        </dl>
        @if($settings['footer'] || $settings['return_policy'])
            <footer class="rule center wrap">
                @if($settings['footer'])<p>{{ $settings['footer'] }}</p>@endif
                @if($settings['return_policy'])<p>{{ $settings['return_policy'] }}</p>@endif
            </footer>
        @endif
    </main>
</body>
</html>
