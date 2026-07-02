<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $tenantInvoice->invoice_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #1f2937; margin: 0; background: #f3f4f6; }
        .page { max-width: 900px; margin: 24px auto; background: #fff; padding: 40px; border: 1px solid #e5e7eb; }
        .header { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid #111827; padding-bottom: 20px; margin-bottom: 28px; }
        h1, h2, h3 { margin: 0; }
        h1 { font-size: 30px; letter-spacing: 0; }
        .muted { color: #6b7280; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 28px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { padding: 12px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { background: #f9fafb; }
        .right { text-align: right; }
        .totals { max-width: 360px; margin-left: auto; }
        .actions { max-width: 900px; margin: 24px auto 0; text-align: right; }
        .btn { display: inline-block; padding: 10px 16px; border: 1px solid #2563eb; background: #2563eb; color: #fff; border-radius: 6px; text-decoration: none; cursor: pointer; }
        @media print { body { background: #fff; } .page { margin: 0; max-width: none; border: 0; padding: 24px; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="actions"><button class="btn" type="button" onclick="window.print()">Print invoice</button></div>
    <main class="page">
        <div class="header">
            <div>
                <h1>Invoice</h1>
                <p class="muted">Manual/offline payment invoice</p>
            </div>
            <div class="right">
                <h2>{{ $tenantInvoice->invoice_number }}</h2>
                <div class="muted">Status: {{ \App\Models\TenantInvoice::label($tenantInvoice->status) }}</div>
            </div>
        </div>

        <div class="grid">
            <section>
                <h3>Bill To</h3>
                <p><strong>{{ $tenantInvoice->tenant?->name ?: 'Unknown tenant' }}</strong><br>
                    {{ $tenantInvoice->tenant?->client_email ?: 'No email' }}<br>
                    {{ $tenantInvoice->tenant?->client_phone ?: '' }}</p>
            </section>
            <section class="right">
                <h3>Invoice Dates</h3>
                <p>Invoice: {{ $tenantInvoice->invoice_date?->format('d M Y') ?: 'Not set' }}<br>
                    Due: {{ $tenantInvoice->due_date?->format('d M Y') ?: 'Not set' }}</p>
            </section>
        </div>

        <table>
            <thead><tr><th>Description</th><th class="right">Amount</th></tr></thead>
            <tbody>
                <tr>
                    <td>
                        {{ $tenantInvoice->subscription?->plan?->name ?: 'Subscription service' }}
                        @if($tenantInvoice->subscription)
                            <div class="muted">Subscription {{ $tenantInvoice->subscription->subscription_number }}</div>
                        @endif
                    </td>
                    <td class="right">{{ number_format((float) $tenantInvoice->subtotal, 2) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="totals">
            <tr><td>Subtotal</td><td class="right">{{ number_format((float) $tenantInvoice->subtotal, 2) }}</td></tr>
            <tr><td>Discount</td><td class="right">{{ number_format((float) $tenantInvoice->discount, 2) }}</td></tr>
            <tr><td>Tax</td><td class="right">{{ number_format((float) $tenantInvoice->tax, 2) }}</td></tr>
            <tr><th>Total</th><th class="right">{{ number_format((float) $tenantInvoice->total, 2) }}</th></tr>
            <tr><td>Paid</td><td class="right">{{ number_format((float) $tenantInvoice->paid_amount, 2) }}</td></tr>
            <tr><th>Due</th><th class="right">{{ number_format((float) $tenantInvoice->due_amount, 2) }}</th></tr>
        </table>

        @if($tenantInvoice->notes)
            <h3>Notes</h3>
            <p style="white-space: pre-wrap">{{ $tenantInvoice->notes }}</p>
        @endif
        @if($tenantInvoice->terms)
            <h3>Terms</h3>
            <p style="white-space: pre-wrap">{{ $tenantInvoice->terms }}</p>
        @endif
    </main>
</body>
</html>
