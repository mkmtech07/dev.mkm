@php
    $companyName = $websiteSettings->site_name ?: config('app.name', 'CMS Website');
    $list = fn ($items) => collect($items ?: [])->filter()->values();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Requirement {{ $requirement->requirement_no }}</title>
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
        h1 { font-size: 30px; text-transform: uppercase; }
        h2 { font-size: 20px; }
        h3 { font-size: 15px; margin-bottom: 8px; text-transform: uppercase; }
        .muted { color: #667085; }
        .right { text-align: right; }
        .grid { display: grid; gap: 18px; grid-template-columns: 1fr 1fr; margin-top: 24px; }
        .section { margin-top: 26px; page-break-inside: avoid; }
        .box { border: 1px solid #dbe3ef; border-radius: 8px; padding: 16px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #e5eaf2; padding: 10px; text-align: left; vertical-align: top; }
        th { background: #f7f9fc; color: #475467; font-size: 12px; text-transform: uppercase; }
        .chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .chip { background: #f2f4f7; border: 1px solid #dbe3ef; border-radius: 999px; padding: 4px 9px; }
        .preline { white-space: pre-line; }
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
            .grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('admin.client-requirements.show', $requirement) }}">Back</a>
        <button class="btn" type="button" onclick="window.print()">Print</button>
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
                <h1>Requirement</h1>
                <div class="muted">{{ $requirement->requirement_no }}</div>
                <div>Status: {{ \App\Models\ClientRequirement::label($requirement->status) }}</div>
            </div>
        </header>

        <section class="grid">
            <div class="box">
                <h3>Client</h3>
                <strong>{{ $requirement->client_name }}</strong>
                @if($requirement->client_business_name)<div>{{ $requirement->client_business_name }}</div>@endif
                @if($requirement->client_phone)<div>{{ $requirement->client_phone }}</div>@endif
                @if($requirement->client_email)<div>{{ $requirement->client_email }}</div>@endif
            </div>
            <div class="box">
                <h3>Project</h3>
                <div><strong>Type:</strong> {{ $requirement->project_type ?: 'Not specified' }}</div>
                <div><strong>Package:</strong> {{ $requirement->package_name ?: ($requirement->servicePackage?->name ?: 'Not specified') }}</div>
                <div><strong>Budget:</strong> {{ $requirement->project_budget ?: 'Not specified' }}</div>
                <div><strong>Timeline:</strong> {{ $requirement->expected_timeline ?: 'Not specified' }}</div>
            </div>
        </section>

        <section class="section">
            <h3>Business Details</h3>
            <table>
                <tr><th>Business</th><td>{{ $requirement->business_name ?: 'Not submitted' }}</td></tr>
                <tr><th>Description</th><td class="preline">{{ $requirement->business_description ?: 'Not submitted' }}</td></tr>
                <tr><th>Address</th><td class="preline">{{ $requirement->business_address ?: 'Not submitted' }}</td></tr>
                <tr><th>Contact</th><td>{{ $requirement->business_phone ?: 'No phone' }} @if($requirement->business_whatsapp) / WhatsApp: {{ $requirement->business_whatsapp }} @endif @if($requirement->business_email)<br>{{ $requirement->business_email }}@endif</td></tr>
            </table>
        </section>

        <section class="grid section">
            <div class="box">
                <h3>Branding</h3>
                <div><strong>Style:</strong> {{ $requirement->design_style ?: 'Not submitted' }}</div>
                <div class="preline"><strong>Logo notes:</strong><br>{{ $requirement->logo_notes ?: 'Not submitted' }}</div>
                <div class="chips" style="margin-top: 10px;">@forelse($list($requirement->preferred_colors) as $item)<span class="chip">{{ $item }}</span>@empty<span class="muted">No colors submitted</span>@endforelse</div>
            </div>
            <div class="box">
                <h3>Domain / Hosting</h3>
                <div><strong>Domain:</strong> {{ $requirement->domain_status ?: 'Not submitted' }} {{ $requirement->domain_name ? ' - '.$requirement->domain_name : '' }}</div>
                <div><strong>Hosting:</strong> {{ $requirement->hosting_status ?: 'Not submitted' }} {{ $requirement->hosting_provider ? ' - '.$requirement->hosting_provider : '' }}</div>
                <div class="preline"><strong>Access notes:</strong><br>{{ $requirement->admin_access_notes ?: 'Not submitted' }}</div>
            </div>
        </section>

        <section class="section">
            <h3>Website Pages and Features</h3>
            <div class="chips">@forelse($list($requirement->required_pages) as $item)<span class="chip">{{ $item }}</span>@empty<span class="muted">No pages submitted</span>@endforelse</div>
            <div class="chips" style="margin-top: 10px;">@forelse($list($requirement->special_features) as $item)<span class="chip">{{ $item }}</span>@empty<span class="muted">No features submitted</span>@endforelse</div>
        </section>

        <section class="grid section">
            <div>
                <h3>Services</h3>
                @forelse($list($requirement->services_list) as $item)<div>{{ $item }}</div>@empty<div class="muted">Not submitted</div>@endforelse
            </div>
            <div>
                <h3>Product Categories</h3>
                @forelse($list($requirement->product_categories) as $item)<div>{{ $item }}</div>@empty<div class="muted">Not submitted</div>@endforelse
            </div>
        </section>

        <section class="section">
            <h3>Notes</h3>
            <div class="preline">{{ $requirement->content_notes ?: 'No content notes.' }}</div>
            <div class="preline" style="margin-top: 12px;">{{ $requirement->additional_notes ?: 'No additional notes.' }}</div>
        </section>

        <section class="section">
            <h3>Uploaded Files</h3>
            <table>
                <thead><tr><th>Name</th><th>Type</th><th>Size</th></tr></thead>
                <tbody>
                    @forelse($requirement->files as $file)
                        <tr><td>{{ $file->original_name }}</td><td>{{ \App\Models\ClientRequirement::label($file->file_type) }}</td><td>{{ $file->formattedSize() }}</td></tr>
                    @empty
                        <tr><td colspan="3">No files uploaded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </main>
</body>
</html>
