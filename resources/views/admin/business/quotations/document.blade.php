<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $quote->title }} {{ $quote->reference() }}</title>
    <style>
        @page { size: A4; margin: 15mm; }
        body { margin: 0; color: #172538; font: 10px/1.5 "DejaVu Sans", sans-serif; }
        h1 { margin: 0 0 4px; font-size: 22px; text-transform: uppercase; }
        h2 { margin: 0 0 5px; font-size: 11px; }
        p { margin: 0 0 5px; } .muted { color: #4b5a70; } .num { text-align: right; }
        table { border-collapse: collapse; width: 100%; } th { text-align: left; }
        th, td { padding: 6px; vertical-align: top; }
        thead { display: table-header-group; background: #edf2f8; }
        .summary { border-bottom: 2px solid #33537f; margin-bottom: 12px; }
        .summary td { padding: 0; } .parties { margin: 0 0 12px; border-bottom: 1px solid #cdd8e7; }
        .parties td { width: 50%; } .items { table-layout: fixed; }
        .items td { border-bottom: 1px solid #dee6ee; word-wrap: break-word; }
        .totals { width: 55%; margin: 8px 0 12px auto; page-break-inside: avoid; }
        .totals th, .totals td { padding: 3px 6px; } .total { border-top: 1px solid #33537f; }
        .section { margin: 12px 0; } .logo { max-height: 48px; max-width: 125px; }
        .notice { padding: 6px; background: #edf2f8; margin-bottom: 10px; }
        @media screen { body { max-width: 850px; margin: 22px auto; padding: 0 15px; font-size: 12px; } }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    @php
        $seller = $quote->supplier;
        $buyer = $quote->recipient;
        $money = \App\Services\Billing\BillingAmounts::format(...);
    @endphp
    @if($format === 'print')<p class="actions"><button onclick="window.print()">Print {{ strtolower($quote->title) }}</button></p>@endif
    <table class="summary"><tr>
        <td><h1>{{ $quote->title }}</h1><p><strong>{{ $quote->reference() }}</strong>@if($quote->revision_number) · Revision {{ $quote->revision_number }} @endif</p></td>
        <td class="num">@if($logo)<img class="logo" src="{{ $logo }}" alt="Business logo">@endif</td>
    </tr></table>
    <p class="notice">This document is not a tax invoice.
        @if(!$quote->number) Draft preview. @endif
        @if($quote->effectiveStatus() === 'superseded') Superseded revision. @endif
        @if($quote->effectiveStatus() === 'expired') The validity period has expired. @endif
    </p>
    <p>Date {{ $quote->quotation_date->toDateString() }} · Valid until {{ $quote->valid_until->toDateString() }} · {{ $seller['branch_name'] }}</p>
    <p>Place of supply {{ \App\Services\Billing\Gst::STATES[$quote->place_of_supply] }} ({{ $quote->place_of_supply }})</p>
    @if($quote->subject)<p><strong>{{ $quote->subject }}</strong></p>@endif
    <table class="parties"><tr>
        <td><h2>From</h2><strong>{{ $seller['legal_name'] }}</strong>
            @if(!empty($seller['trade_name']))<p>{{ $seller['trade_name'] }}</p>@endif
            <p>{!! nl2br(e($seller['address'])) !!}</p>
            @if($seller['gstin'])<p>GSTIN {{ $seller['gstin'] }}</p>@endif
            @if(!empty($seller['phone']))<p>{{ $seller['phone'] }}</p>@endif
            @if(!empty($seller['email']))<p>{{ $seller['email'] }}</p>@endif</td>
        <td><h2>To</h2><strong>{{ $buyer['name'] }}</strong>
            @if($buyer['company'])<p>{{ $buyer['company'] }}</p>@endif
            @if($buyer['gstin'])<p>GSTIN {{ $buyer['gstin'] }}</p>@endif
            @if($buyer['address'])<p>{!! nl2br(e($buyer['address'])) !!}</p>@endif
            @if($buyer['delivery_address'] && $buyer['delivery_address'] !== $buyer['address'])<p>Delivery address<br>{!! nl2br(e($buyer['delivery_address'])) !!}</p>@endif</td>
    </tr></table>
    <table class="items">
        <thead><tr><th style="width:32%">Item / HSN or SAC</th><th>Quantity</th><th class="num">Unit price</th><th class="num">Discount</th><th class="num">GST</th><th class="num">Total</th></tr></thead>
        <tbody>@foreach($quote->lines as $line)
            <tr>
                <td><strong>{{ $line->item_snapshot['name'] }}</strong><br>{{ $line->item_snapshot['code'] }}
                    @if($line->item_snapshot['hsn_sac']) · {{ $line->item_snapshot['hsn_sac'] }} @endif
                    @if($line->item_snapshot['description'])<br>{{ $line->item_snapshot['description'] }}@endif</td>
                <td>{{ $money($line->quantity_milli, 3) }} {{ $line->item_snapshot['unit'] }}</td>
                <td class="num">{{ $money($line->unit_price_minor) }} @if($line->tax_inclusive && $line->tax_bps)<br><span class="muted">incl. GST</span>@endif</td>
                <td class="num">{{ $money($line->discount_minor) }}</td>
                <td class="num">{{ $money($line->cgst_minor + $line->sgst_minor + $line->utgst_minor + $line->igst_minor) }}
                    @if($line->tax_bps)<br>{{ $money($line->tax_bps) }}%@endif</td>
                <td class="num">{{ $money($line->total_minor) }}</td>
            </tr>
        @endforeach</tbody>
    </table>
    @include('admin.business.quotations.amounts', ['print' => true])
    @if($quote->delivery_date)<p>Estimated delivery {{ $quote->delivery_date->toDateString() }}</p>@endif
    @foreach(['terms' => 'Terms and conditions', 'payment_terms' => 'Payment terms', 'delivery_terms' => 'Delivery terms', 'customer_notes' => 'Notes'] as $field => $label)
        @if($quote->$field)<div class="section"><h2>{{ $label }}</h2><p>{!! nl2br(e($quote->$field)) !!}</p></div>@endif
    @endforeach
    @if($quote->signatory)<p class="section"><strong>{{ $quote->signatory }}</strong><br>Authorized signatory</p>@endif
</body>
</html>
