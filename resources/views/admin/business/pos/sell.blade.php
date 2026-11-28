<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>POS · {{ $tenant->name }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="pos-terminal">
    <header class="pos-header">
        <div class="pos-location">
            <a href="{{ route('admin.business.dashboard') }}" class="pos-back btn btn-light" aria-label="Business dashboard"><i class="bi bi-arrow-left" aria-hidden="true"></i></a>
            <div>
                <h1>{{ $tenant->name }} <span>{{ $context->branch->name }}</span></h1>
                <div>{{ $counter->name }} · {{ $counter->warehouse_name }}</div>
            </div>
        </div>
        <nav aria-label="Counter tools">
            <a href="{{ route('admin.business.pos.holds.index', $tenant) }}" class="btn btn-light"><i class="bi bi-pause-circle me-1" aria-hidden="true"></i>Held bills</a>
            <a href="{{ route('admin.business.pos.transactions.index', $tenant) }}" class="btn btn-light"><i class="bi bi-receipt me-1" aria-hidden="true"></i>Sales</a>
            <a href="{{ route('admin.business.pos.shifts.show', [$tenant, $shift->id]) }}" class="btn btn-outline-light">
                <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ $context->membership->user->name }} · Shift #{{ $shift->id }}
            </a>
        </nav>
    </header>
    <main id="pos-app" data-config="{{ json_encode($config, JSON_THROW_ON_ERROR) }}">
        <div class="p-4"><p role="status">Loading the selling screen…</p><noscript>Enable JavaScript to use this selling screen.</noscript></div>
    </main>
</body>
</html>
