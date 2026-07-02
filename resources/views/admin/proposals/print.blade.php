@php
    $companyName = $websiteSettings->site_name ?: config('app.name', 'CMS Website');
    $money = fn ($value) => ($proposal->currency ?: 'INR').' '.number_format((float) $value, 2);
    $isPublic = (bool) ($publicView ?? false);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Proposal {{ $proposal->proposal_no }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { background: #eef2f7; color: #172033; font-family: Arial, sans-serif; font-size: 14px; line-height: 1.5; margin: 0; }
        .actions { display: flex; gap: 10px; justify-content: flex-end; margin: 18px auto; max-width: 940px; }
        .btn { background: #2563eb; border: 1px solid #2563eb; border-radius: 6px; color: #fff; cursor: pointer; display: inline-block; padding: 10px 14px; text-decoration: none; }
        .btn-light { background: #fff; border-color: #cbd5e1; color: #172033; }
        .page { background: #fff; border: 1px solid #dbe3ef; margin: 0 auto 24px; max-width: 940px; min-height: 1120px; padding: 42px; }
        .top { align-items: flex-start; border-bottom: 3px solid #172033; display: flex; gap: 24px; justify-content: space-between; padding-bottom: 22px; }
        .brand { align-items: center; display: flex; gap: 14px; }
        .brand img { max-height: 62px; max-width: 150px; object-fit: contain; }
        h1, h2, h3 { line-height: 1.2; margin: 0; }
        h1 { font-size: 32px; letter-spacing: 0; text-transform: uppercase; }
        h2 { font-size: 20px; }
        h3 { font-size: 15px; margin-bottom: 8px; text-transform: uppercase; }
        .muted { color: #667085; }
        .right { text-align: right; }
        .grid { display: grid; gap: 24px; grid-template-columns: 1fr 1fr; margin-top: 28px; }
        .section { margin-top: 28px; page-break-inside: avoid; }
        .box { border: 1px solid #dbe3ef; border-radius: 8px; padding: 16px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #e5eaf2; padding: 11px 10px; text-align: left; vertical-align: top; }
        th { background: #f7f9fc; color: #475467; font-size: 12px; text-transform: uppercase; }
        .totals { margin-left: auto; max-width: 380px; }
        .totals th, .totals td { padding: 9px 10px; }
        .features { color: #667085; margin: 8px 0 0; padding-left: 18px; }
        .preline { white-space: pre-line; }
        .signature { display: grid; gap: 30px; grid-template-columns: 1fr 1fr; margin-top: 44px; }
        .signature-line { border-top: 1px solid #172033; padding-top: 10px; }
        @media print {
            body { background: #fff; }
            .actions { display: none; }
            .page { border: 0; margin: 0; max-width: none; min-height: auto; padding: 0; }
            a { color: inherit; text-decoration: none; }
        }
        @media (max-width: 700px) {
            .page { padding: 24px; }
            .top, .brand { display: block; }
            .right { text-align: left; }
            .grid, .signature { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="actions">
        @unless($isPublic)
            <a class="btn btn-light" href="{{ route('admin.proposals.show', $proposal) }}">Back</a>
        @endunless
        <button class="btn" type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <main class="page">
        <header class="top">
            <div class="brand">
                @if($websiteSettings->logo)
                    <img src="{{ asset($websiteSettings->logo) }}" alt="{{ $companyName }} logo">
                @endif
                <div>
                    <h2>{{ $companyName }}</h2>
                    @if($websiteSettings->site_tagline)<div class="muted">{{ $websiteSettings->site_tagline }}</div>@endif
                    <div class="muted">
                        @if($websiteSettings->phone){{ $websiteSettings->phone }}<br>@endif
                        @if($websiteSettings->email){{ $websiteSettings->email }}<br>@endif
                        @if($websiteSettings->address){{ $websiteSettings->address }}@endif
                    </div>
                </div>
            </div>
            <div class="right">
                <h1>Proposal</h1>
                <div class="muted">{{ $proposal->proposal_no }}</div>
                <div>Status: {{ \App\Models\Proposal::label($proposal->status) }}</div>
            </div>
        </header>

        <section class="grid">
            <div class="box">
                <h3>Prepared For</h3>
                <strong>{{ $proposal->client_name }}</strong>
                @if($proposal->client_business_name)<div>{{ $proposal->client_business_name }}</div>@endif
                @if($proposal->client_phone)<div>{{ $proposal->client_phone }}</div>@endif
                @if($proposal->client_email)<div>{{ $proposal->client_email }}</div>@endif
                @if($proposal->client_address)<div class="preline">{{ $proposal->client_address }}</div>@endif
            </div>
            <div class="box">
                <h3>Proposal Details</h3>
                <div><strong>Date:</strong> {{ $proposal->created_at?->format('d M Y') }}</div>
                <div><strong>Valid Until:</strong> {{ $proposal->validity_date?->format('d M Y') ?: 'Not specified' }}</div>
                <div><strong>Project Type:</strong> {{ $proposal->project_type ?: 'Not specified' }}</div>
                <div><strong>Timeline:</strong> {{ $proposal->timeline ?: 'Not specified' }}</div>
            </div>
        </section>

        <section class="section">
            <h2>{{ $proposal->title }}</h2>
            @if($proposal->short_summary)
                <p class="preline">{{ $proposal->short_summary }}</p>
            @endif
        </section>

        <section class="section">
            <h3>Scope and Pricing</h3>
            <table>
                <thead>
                    <tr>
                        <th style="width: 50%;">Service</th>
                        <th class="right">Qty</th>
                        <th class="right">Unit Price</th>
                        <th class="right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($proposal->items as $item)
                        <tr>
                            <td>
                                <strong>{{ $item->title }}</strong>
                                @if($item->description)<div class="muted preline">{{ $item->description }}</div>@endif
                                @if($item->features)
                                    <ul class="features">
                                        @foreach($item->features as $feature)
                                            <li>{{ $feature }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                            <td class="right">{{ $item->quantity }}</td>
                            <td class="right">{{ $money($item->unit_price) }}</td>
                            <td class="right">{{ $money($item->total_price) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="section">
            <table class="totals">
                <tr><td>Subtotal</td><td class="right">{{ $money($proposal->subtotal) }}</td></tr>
                <tr><td>Discount</td><td class="right">{{ $money($proposal->discount_amount) }}</td></tr>
                <tr><td>{{ $proposal->tax_type ?: 'Tax' }} {{ (float) $proposal->tax_percent > 0 ? '('.number_format((float) $proposal->tax_percent, 2).'%)' : '' }}</td><td class="right">{{ $money($proposal->tax_amount) }}</td></tr>
                <tr><th>Total Amount</th><th class="right">{{ $money($proposal->total_amount) }}</th></tr>
                <tr><td>Advance</td><td class="right">{{ $proposal->advance_amount === null ? 'Not specified' : $money($proposal->advance_amount) }}</td></tr>
                <tr><th>Due Amount</th><th class="right">{{ $money($proposal->due_amount) }}</th></tr>
            </table>
        </section>

        <section class="grid section">
            <div>
                <h3>Payment Terms</h3>
                <div class="preline">{{ $proposal->payment_terms ?: 'No payment terms provided.' }}</div>
            </div>
            <div>
                <h3>Support Terms</h3>
                <div class="preline">{{ $proposal->support_terms ?: 'No support terms provided.' }}</div>
            </div>
            <div>
                <h3>Terms & Conditions</h3>
                <div class="preline">{{ $proposal->terms_conditions ?: 'No terms provided.' }}</div>
            </div>
            <div>
                <h3>Notes</h3>
                <div class="preline">{{ $proposal->notes ?: 'No additional notes.' }}</div>
            </div>
        </section>

        <section class="signature">
            <div class="signature-line">Authorized Signature</div>
            <div class="signature-line">Client Approval</div>
        </section>
    </main>
</body>
</html>
