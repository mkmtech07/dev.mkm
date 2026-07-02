@php
    $companyName = $websiteSettings->site_name ?: config('app.name', 'CMS Website');
    $money = fn ($value) => $value === null ? 'Not set' : 'INR '.number_format((float) $value, 2);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Project {{ $project->project_no }}</title>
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
        th, td { border-bottom: 1px solid #e5eaf2; padding: 9px; text-align: left; vertical-align: top; }
        th { background: #f7f9fc; color: #475467; font-size: 12px; text-transform: uppercase; }
        .chip { background: #f2f4f7; border: 1px solid #dbe3ef; border-radius: 999px; display: inline-block; margin: 0 5px 5px 0; padding: 4px 9px; }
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
        <a class="btn btn-light" href="{{ route('admin.client-projects.show', $project) }}">Back</a>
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
                <h1>Project</h1>
                <div class="muted">{{ $project->project_no }}</div>
                <div>Stage: {{ \App\Models\ClientProject::label($project->current_stage) }}</div>
                <div>Status: {{ \App\Models\ClientProject::label($project->status) }}</div>
            </div>
        </header>

        <section class="grid">
            <div class="box">
                <h3>Client</h3>
                <strong>{{ $project->client_name }}</strong>
                @if($project->client_business_name)<div>{{ $project->client_business_name }}</div>@endif
                @if($project->client_phone)<div>{{ $project->client_phone }}</div>@endif
                @if($project->client_email)<div>{{ $project->client_email }}</div>@endif
            </div>
            <div class="box">
                <h3>Project</h3>
                <div><strong>Title:</strong> {{ $project->project_title }}</div>
                <div><strong>Type:</strong> {{ $project->project_type ?: 'Not specified' }}</div>
                <div><strong>Package:</strong> {{ $project->package_name ?: ($project->servicePackage?->name ?: 'Not specified') }}</div>
                <div><strong>Priority:</strong> {{ \App\Models\ClientProject::label($project->priority) }}</div>
            </div>
        </section>

        <section class="grid section">
            <div class="box">
                <h3>Delivery</h3>
                <div><strong>Start:</strong> {{ $project->start_date?->format('d M Y') ?: 'Not set' }}</div>
                <div><strong>Expected:</strong> {{ $project->expected_delivery_date?->format('d M Y') ?: 'Not set' }}</div>
                <div><strong>Actual:</strong> {{ $project->actual_delivery_date?->format('d M Y') ?: 'Not set' }}</div>
                <div><strong>Completion:</strong> {{ $project->taskCompletionPercent() }}%</div>
            </div>
            <div class="box">
                <h3>Payment</h3>
                <div><strong>Total:</strong> {{ $money($project->total_amount) }}</div>
                <div><strong>Advance:</strong> {{ $money($project->advance_amount) }}</div>
                <div><strong>Paid:</strong> {{ $money($project->paid_amount) }}</div>
                <div><strong>Due:</strong> {{ $money($project->due_amount) }}</div>
                <div><strong>Status:</strong> {{ \App\Models\ClientProject::label($project->payment_status) }}</div>
            </div>
        </section>

        <section class="section">
            <h3>Project Summary</h3>
            <div class="preline">{{ $project->project_summary ?: 'No project summary recorded.' }}</div>
        </section>

        <section class="section">
            <h3>Delivery Links</h3>
            <table>
                <tr><th>Demo URL</th><td>{{ $project->demo_url ?: 'Not set' }}</td></tr>
                <tr><th>Final URL</th><td>{{ $project->final_url ?: 'Not set' }}</td></tr>
                <tr><th>Admin URL</th><td>{{ $project->admin_url ?: 'Not set' }}</td></tr>
                <tr><th>Domain</th><td>{{ $project->domain_name ?: 'Not set' }}</td></tr>
                <tr><th>Hosting</th><td>{{ $project->hosting_provider ?: 'Not set' }}</td></tr>
                <tr><th>Maintenance</th><td>{{ $project->maintenance_start_date?->format('d M Y') ?: 'Not started' }} @if($project->maintenance_end_date) to {{ $project->maintenance_end_date->format('d M Y') }} @endif</td></tr>
            </table>
        </section>

        <section class="section">
            <h3>Checklist</h3>
            <table>
                <thead><tr><th>Task</th><th>Stage</th><th>Status</th><th>Assigned</th><th>Due</th></tr></thead>
                <tbody>
                    @forelse($project->tasks as $task)
                        <tr>
                            <td>{{ $task->title }}@if($task->description)<div class="muted preline">{{ $task->description }}</div>@endif</td>
                            <td>{{ $task->stage ? \App\Models\ClientProject::label($task->stage) : 'Not set' }}</td>
                            <td>{{ \App\Models\ClientProjectTask::label($task->status) }}</td>
                            <td>{{ $task->assignedUser?->name ?: 'Unassigned' }}</td>
                            <td>{{ $task->due_date?->format('d M Y') ?: 'Not set' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No tasks added.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="grid section">
            <div>
                <h3>References</h3>
                <table>
                    <tr><th>Lead</th><td>{{ $project->lead?->name ?: 'Not attached' }}</td></tr>
                    <tr><th>Proposal</th><td>{{ $project->proposal?->proposal_no ?: ($project->proposal?->title ?: 'Not attached') }}</td></tr>
                    <tr><th>Requirement</th><td>{{ $project->clientRequirement?->requirement_no ?: ($project->clientRequirement?->client_name ?: 'Not attached') }}</td></tr>
                    <tr><th>Tenant</th><td>{{ $project->tenant?->name ?: 'Not attached' }}</td></tr>
                </table>
            </div>
            <div>
                <h3>Notes</h3>
                <div class="preline">{{ $project->client_notes ?: 'No client notes.' }}</div>
                <div class="preline" style="margin-top: 12px;">{{ $project->internal_notes ?: 'No internal notes.' }}</div>
            </div>
        </section>

        <section class="section">
            <h3>Stage Timeline</h3>
            @forelse($project->stageLogs as $log)
                <span class="chip">{{ $log->from_stage ? \App\Models\ClientProject::label($log->from_stage).' to ' : '' }}{{ \App\Models\ClientProject::label($log->to_stage) }} - {{ $log->created_at?->format('d M Y') }}</span>
            @empty
                <div class="muted">No stage changes recorded.</div>
            @endforelse
        </section>
    </main>
</body>
</html>
