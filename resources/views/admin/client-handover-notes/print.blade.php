@php
    $companyName = $websiteSettings->site_name ?: config('app.name', 'CMS Website');
    $isPublic = (bool) ($publicView ?? false);
    $link = fn ($url) => $url ? '<a href="'.e($url).'" target="_blank" rel="noopener">'.e($url).'</a>' : 'Not set';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Handover {{ $note->handover_no }}</title>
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
        h1 { font-size: 30px; letter-spacing: 0; text-transform: uppercase; }
        h2 { font-size: 20px; }
        h3 { font-size: 15px; margin-bottom: 8px; text-transform: uppercase; }
        .muted { color: #667085; }
        .right { text-align: right; }
        .grid { display: grid; gap: 24px; grid-template-columns: 1fr 1fr; margin-top: 28px; }
        .section { margin-top: 28px; page-break-inside: avoid; }
        .box { border: 1px solid #dbe3ef; border-radius: 8px; padding: 16px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #e5eaf2; padding: 10px; text-align: left; vertical-align: top; }
        th { background: #f7f9fc; color: #475467; font-size: 12px; text-transform: uppercase; }
        ul { margin-bottom: 0; padding-left: 18px; }
        .preline { white-space: pre-line; }
        .pill { border: 1px solid #dbe3ef; border-radius: 999px; display: inline-block; margin: 0 6px 8px 0; padding: 5px 9px; }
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
            <a class="btn btn-light" href="{{ route('admin.client-handover-notes.show', $note) }}">Back</a>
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
                <h1>Handover Note</h1>
                <div class="muted">{{ $note->handover_no }}</div>
                <div>Date: {{ now()->format('d M Y') }}</div>
                <div>Status: {{ \App\Models\ClientHandoverNote::label($note->status) }}</div>
            </div>
        </header>

        <section class="grid">
            <div class="box">
                <h3>Client Details</h3>
                <strong>{{ $note->client_name }}</strong>
                @if($note->client_business_name)<div>{{ $note->client_business_name }}</div>@endif
                @if($note->client_phone)<div>{{ $note->client_phone }}</div>@endif
                @if($note->client_email)<div>{{ $note->client_email }}</div>@endif
            </div>
            <div class="box">
                <h3>Project Details</h3>
                <div><strong>{{ $note->project_title }}</strong></div>
                <div><strong>Type:</strong> {{ $note->project_type ?: 'Not specified' }}</div>
                <div><strong>Domain:</strong> {{ $note->domain_name ?: 'Not specified' }}</div>
                <div><strong>Hosting:</strong> {{ $note->hosting_provider ?: 'Not specified' }}</div>
            </div>
        </section>

        <section class="section">
            <h3>Website and Admin Links</h3>
            <table>
                <tr><th>Website URL</th><td>{!! $link($note->website_url) !!}</td></tr>
                <tr><th>Demo URL</th><td>{!! $link($note->demo_url) !!}</td></tr>
                <tr><th>Final URL</th><td>{!! $link($note->final_url) !!}</td></tr>
                <tr><th>Admin URL</th><td>{!! $link($note->admin_url) !!}</td></tr>
                <tr><th>Admin User</th><td>{{ $note->admin_username ?: 'Not specified' }}@if($note->admin_email)<br>{{ $note->admin_email }}@endif</td></tr>
                <tr><th>Password Note</th><td>{{ $note->password_note ?: 'Password has been shared separately for security reasons.' }}</td></tr>
            </table>
        </section>

        <section class="section">
            <h3>Delivered Features</h3>
            <table>
                <thead><tr><th>Feature</th><th>Note</th></tr></thead>
                <tbody>
                    @forelse($note->delivered_features ?: [] as $feature)
                        <tr>
                            <td>{{ data_get($feature, 'name', $feature) }}</td>
                            <td>{{ data_get($feature, 'note') ?: 'Delivered' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2">No delivered features recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="section">
            <h3>Delivered Pages</h3>
            @if($note->delivered_pages)
                @foreach($note->delivered_pages as $page)<span class="pill">{{ $page }}</span>@endforeach
            @else
                <p class="muted">No delivered pages recorded.</p>
            @endif
        </section>

        <section class="grid section">
            <div>
                <h3>Login Instructions</h3>
                <div class="preline">{{ $note->login_instructions ?: 'No login instructions added.' }}</div>
            </div>
            <div>
                <h3>Content Updates</h3>
                <div class="preline">{{ $note->content_update_instructions ?: 'No content update instructions added.' }}</div>
            </div>
            <div>
                <h3>Backup Note</h3>
                <div class="preline">{{ $note->backup_instructions ?: 'No backup instructions added.' }}</div>
            </div>
            <div>
                <h3>Maintenance Terms</h3>
                <div class="preline">{{ $note->maintenance_terms ?: 'No maintenance terms added.' }}</div>
            </div>
        </section>

        <section class="grid section">
            <div class="box">
                <h3>Support Period</h3>
                <div><strong>Period:</strong> {{ $note->support_period ?: 'Not specified' }}</div>
                <div><strong>Start:</strong> {{ $note->support_start_date?->format('d M Y') ?: 'Not specified' }}</div>
                <div><strong>End:</strong> {{ $note->support_end_date?->format('d M Y') ?: 'Not specified' }}</div>
                <div><strong>Plan:</strong> {{ $note->maintenance_plan ?: 'Not specified' }}</div>
            </div>
            <div class="box">
                <h3>QA Status</h3>
                @if($latestQaRun)
                    <div>{{ $latestQaRun->run_no }} - {{ \App\Models\QaChecklistRun::label($latestQaRun->status) }}</div>
                    <div>{{ $latestQaRun->completionPercent() }}% complete</div>
                    @if(in_array($latestQaRun->status, ['passed', 'approved'], true))
                        <strong>Final QA completed</strong>
                    @endif
                @else
                    <div class="muted">No QA run attached.</div>
                @endif
            </div>
        </section>

        <section class="grid section">
            <div>
                <h3>Payment Summary</h3>
                <div class="preline">{{ $note->payment_summary ?: 'No payment summary added.' }}</div>
            </div>
            <div>
                <h3>Pending Items</h3>
                @if($note->pending_items)
                    <ul>@foreach($note->pending_items as $item)<li>{{ $item }}</li>@endforeach</ul>
                @else
                    <div class="muted">No pending items recorded.</div>
                @endif
            </div>
            <div>
                <h3>Security Notes</h3>
                <div class="preline">{{ $note->security_notes ?: 'No security notes added.' }}</div>
            </div>
            <div>
                <h3>Client Responsibility</h3>
                @if($note->client_responsibilities)
                    <ul>@foreach($note->client_responsibilities as $item)<li>{{ $item }}</li>@endforeach</ul>
                @else
                    <div class="muted">No client responsibilities recorded.</div>
                @endif
            </div>
        </section>

        @if($note->final_notes)
            <section class="section">
                <h3>Final Notes</h3>
                <div class="preline">{{ $note->final_notes }}</div>
            </section>
        @endif

        <section class="signature">
            <div class="signature-line">Authorized Signature</div>
            <div class="signature-line">Client Acceptance</div>
        </section>
    </main>
</body>
</html>
