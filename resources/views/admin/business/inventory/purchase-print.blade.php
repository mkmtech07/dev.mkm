<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice->number }} · Purchase invoice</title>
    <style>
        body { font: 14px system-ui, sans-serif; margin: 2rem auto; padding: 0 1rem; max-width: 960px; }
        table { border-collapse: collapse; width: 100%; margin: 1rem 0; }
        th, td { border-bottom: 1px solid #bbb; padding: .5rem; text-align: left; }
        @media print { button { display: none; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    @php
        $supplier = json_decode($invoice->supplier_snapshot, true);
        $format = \App\Services\Billing\BillingAmounts::format(...);
    @endphp
    <button type="button" onclick="window.print()">Print</button>
    <h1>Purchase invoice {{ $invoice->number }}</h1>
    <p>{{ $tenant->name }} · {{ $invoice->invoice_date }}<br>{{ $invoice->branch }} / {{ $invoice->warehouse }}</p>
    <p>Supplier {{ $supplier['name'] }} {{ $supplier['business_name'] }}<br>
        {{ $supplier['billing_address'] }} {{ $supplier['city'] }} {{ $supplier['postal_code'] }}<br>
        @if($supplier['gstin']) GSTIN {{ $supplier['gstin'] }}<br> @endif
        Supplier reference {{ $invoice->supplier_reference }}<br>
        @if($invoice->order_number) Purchase order {{ $invoice->order_number }}<br> @endif
        @if($invoice->receipt_number) Goods receipt {{ $invoice->receipt_number }}<br> @endif
        Receiving state {{ \App\Services\Billing\Gst::STATES[$invoice->place_of_supply] }}</p>
    @include('admin.business.inventory.purchase-lines', ['section' => 'invoices', 'showPrices' => true])
    <p>Subtotal ₹{{ $format($invoice->taxable_minor) }} · CGST ₹{{ $format($invoice->cgst_minor) }} · SGST ₹{{ $format($invoice->sgst_minor) }}
        · UTGST ₹{{ $format($invoice->utgst_minor) }} · IGST ₹{{ $format($invoice->igst_minor) }}</p>
    <p><strong>Total ₹{{ $format($invoice->total_minor) }}</strong> · Paid ₹{{ $format($invoice->paid_minor) }}
        · Credits ₹{{ $format($invoice->credited_minor) }} · Outstanding ₹{{ $format($invoice->balance_minor) }}</p>
    @if($invoice->notes) <p>{{ $invoice->notes }}</p> @endif
</body>
</html>
