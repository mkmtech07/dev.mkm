<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>QA Report {{ $run->run_no }}</title>
        <style>
            body { color: #1f2933; font-family: Arial, sans-serif; font-size: 13px; margin: 0; padding: 24px; }
            .header { align-items: center; border-bottom: 2px solid #111827; display: flex; justify-content: space-between; margin-bottom: 24px; padding-bottom: 16px; }
            .logo { max-height: 54px; max-width: 180px; object-fit: contain; }
            h1, h2, h3 { margin: 0; }
            h1 { font-size: 24px; }
            h2 { font-size: 17px; margin-bottom: 10px; }
            h3 { font-size: 14px; }
            .muted { color: #667085; }
            .grid { display: grid; gap: 14px; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 20px; }
            .card { border: 1px solid #d0d5dd; border-radius: 8px; padding: 14px; }
            .summary { display: grid; gap: 8px; grid-template-columns: repeat(6, minmax(0, 1fr)); margin-bottom: 20px; }
            .summary div { border: 1px solid #d0d5dd; border-radius: 8px; padding: 10px; text-align: center; }
            .summary strong { display: block; font-size: 18px; }
            table { border-collapse: collapse; margin-bottom: 18px; width: 100%; }
            th, td { border: 1px solid #d0d5dd; padding: 8px; text-align: left; vertical-align: top; }
            th { background: #f2f4f7; }
            .badge { border: 1px solid #98a2b3; border-radius: 99px; display: inline-block; font-size: 11px; padding: 2px 8px; }
            .notes { white-space: pre-wrap; }
            .signature { display: grid; gap: 40px; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-top: 48px; }
            .signature div { border-top: 1px solid #111827; padding-top: 8px; }
            .no-print { margin-bottom: 18px; text-align: right; }
            @media print {
                body { padding: 0; }
                .no-print { display: none; }
                .card { break-inside: avoid; }
            }
        </style>
    </head>
    <body>
        <div class="no-print">
            <button onclick="window.print()">Print / Save as PDF</button>
        </div>

        <header class="header">
            <div>
                <h1>Final QA Report</h1>
                <div class="muted">{{ $run->run_no }} &middot; {{ \App\Models\QaChecklistRun::label($run->status) }}</div>
            </div>
            <div style="text-align: right;">
                @if($websiteSettings?->logo)
                    <img class="logo" src="{{ asset($websiteSettings->logo) }}" alt="{{ $websiteSettings->site_name ?: 'Company logo' }}">
                @endif
                <h2>{{ $websiteSettings?->site_name ?: config('app.name') }}</h2>
            </div>
        </header>

        <section class="grid">
            <div class="card">
                <h2>Project Details</h2>
                <p><strong>Title:</strong> {{ $run->title }}</p>
                <p><strong>Project:</strong> {{ $run->project_name ?: 'Manual project' }}</p>
                <p><strong>Client:</strong> {{ $run->client_name ?: 'Not set' }}</p>
                <p><strong>Business:</strong> {{ $run->business_name ?: 'Not set' }}</p>
                <p><strong>Template:</strong> {{ $run->template?->name ?: 'Default/manual' }}</p>
            </div>
            <div class="card">
                <h2>Delivery Links</h2>
                <p><strong>Website:</strong> {{ $run->website_url ?: 'Not set' }}</p>
                <p><strong>Admin:</strong> {{ $run->admin_url ?: 'Not set' }}</p>
                <p><strong>Tested by:</strong> {{ $run->tester?->name ?: 'Not set' }}</p>
                <p><strong>Approved by:</strong> {{ $run->approver?->name ?: 'Not approved' }}</p>
                <p><strong>Completed:</strong> {{ $run->completed_at?->format('d M Y h:i A') ?: 'Not completed' }}</p>
            </div>
        </section>

        <section class="summary">
            <div><strong>{{ $run->total_items }}</strong>Total</div>
            <div><strong>{{ $run->passed_items }}</strong>Passed</div>
            <div><strong>{{ $run->failed_items }}</strong>Failed</div>
            <div><strong>{{ $run->needs_fix_items }}</strong>Needs Fix</div>
            <div><strong>{{ $run->pending_items }}</strong>Pending</div>
            <div><strong>{{ $run->not_applicable_items }}</strong>N/A</div>
        </section>

        @foreach($groupedItems as $category => $items)
            <section>
                <h2>{{ $category }}</h2>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 35%;">Item</th>
                            <th style="width: 12%;">Priority</th>
                            <th style="width: 12%;">Status</th>
                            <th>Notes</th>
                            <th>Fix Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $item)
                            <tr>
                                <td>
                                    <strong>{{ $item->title }}</strong>
                                    @if($item->description)<div class="muted">{{ $item->description }}</div>@endif
                                </td>
                                <td><span class="badge">{{ \App\Models\QaChecklistRunItem::label($item->priority) }}</span></td>
                                <td><span class="badge">{{ \App\Models\QaChecklistRunItem::label($item->status) }}</span></td>
                                <td class="notes">{{ $item->note }}</td>
                                <td class="notes">{{ $item->fix_note }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach

        <section class="card">
            <h2>Failed / Needs-Fix Items</h2>
            @php($fixItems = $run->items->whereIn('status', ['fail', 'needs_fix']))
            @if($fixItems->isEmpty())
                <p>No failed or needs-fix items recorded.</p>
            @else
                <ul>
                    @foreach($fixItems as $item)
                        <li><strong>{{ $item->title }}</strong> - {{ \App\Models\QaChecklistRunItem::label($item->status) }} @if($item->fix_note)<span class="muted">({{ $item->fix_note }})</span>@endif</li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card" style="margin-top: 18px;">
            <h2>Final Notes</h2>
            <div class="notes">{{ $run->final_notes ?: 'No final notes added.' }}</div>
        </section>

        <section class="signature">
            <div>Tested By / Date</div>
            <div>Client Approval / Date</div>
        </section>
    </body>
</html>
