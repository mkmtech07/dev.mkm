<!doctype html>
<html lang="en"><head><meta charset="utf-8">
    <title>{{ $report === 'customers' ? 'Customer' : 'Supplier' }} statement</title>
    <style>
        @page { size: A4 landscape; margin: 14mm; }
        body { color: #182335; font: 13px/1.45 system-ui,sans-serif; max-width: 1100px; margin: 1rem auto; padding: 0 1rem; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 1rem; } th,td { text-align: left; border-bottom: 1px solid #aab4c4; padding: 5px; }
        .text-end { text-align: right; } @media print { button { display:none; } }
    </style>
</head><body>
    <button onclick="window.print()">Print statement</button>
    <h1>{{ $tenant->name }} · {{ $report === 'customers' ? 'Customer' : 'Supplier' }} statement</h1>
    <p>{{ $context->branch?->name ?? 'Business-wide' }} · {{ $filters['from'] }} through {{ $filters['to'] }}
        @if($filters['party'] ?? null) · Party #{{ $filters['party'] }} @endif</p>
    @if($pending)<p>Accounting coverage is incomplete. Queued sources need review.</p>@endif
    @if(isset($data['rows']))
        @include('admin.business.accounting.party-balances', ['print' => true])
        @include('admin.business.accounting.ledger-table', ['print' => true])
        @include('admin.business.accounting.outstanding-table', ['print' => true])
    @else <p>Accounting setup is incomplete.</p> @endif
</body></html>
