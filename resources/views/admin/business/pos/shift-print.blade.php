<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shift #{{ $shift->id }} reconciliation</title>
    <style>
        body { font: 15px/1.5 system-ui, sans-serif; color: #181818; margin: 2rem auto; max-width: 40rem; padding: 0 1rem; }
        h1 { margin-bottom: .25rem; } p { margin: .25rem 0 1rem; }
        dl { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem 1rem; border-top: 1px solid #444; padding-top: 1rem; }
        dd { text-align: right; margin: 0; } @media print { button { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <button onclick="window.print()">Print summary</button>
    <h1>{{ $tenant->name }}</h1>
    <p>{{ $shift->branch_name }} · {{ $shift->counter_name }} · {{ $shift->warehouse_name }}</p>
    <h2>Shift #{{ $shift->id }} · {{ $shift->closed_at ? 'Closed' : 'Open' }}</h2>
    <p>Cashier {{ $shift->cashier_name }}<br>
        Opened {{ \Illuminate\Support\Carbon::parse($shift->opened_at)->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }} IST
        @if($shift->closed_at)<br>Closed {{ \Illuminate\Support\Carbon::parse($shift->closed_at)->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }} IST @endif
    </p>
    @include('admin.business.pos.shift-totals')
</body>
</html>
