@extends('layouts.admin')
@section('page-title', 'Cashier shifts')
@section('content')
    @include('admin.business.billing.errors')
    @unless($enabled)<div class="alert alert-info">POS access has ended. You can still reconcile an open shift in its branch.</div>@endunless
    @if($counters->isNotEmpty())
        <form class="card content-card mb-3" method="POST" action="{{ route('admin.business.pos.shifts.open', $tenant) }}">
            @csrf
            <input type="hidden" name="branch_id" value="{{ $context->branch->id }}">
            <div class="card-body d-flex flex-wrap gap-3 align-items-end">
                <label class="form-label mb-0">Counter<select name="counter_id" class="form-select" required>
                    <option value="">Select a counter</option>
                    @foreach($counters as $counter)<option value="{{ $counter->id }}" @selected(old('counter_id') == $counter->id)>{{ $counter->name }} · {{ $counter->warehouse_name }}</option>@endforeach
                </select></label>
                <label class="form-label mb-0">Opening cash (₹)<input class="form-control" name="opening" type="number" inputmode="decimal" min="0" step=".01" value="{{ old('opening', '0.00') }}" required></label>
                <button class="btn btn-primary">Open shift</button>
            </div>
        </form>
    @elseif($enabled && app(\App\Services\Pos\PosAccess::class)->allows($context, 'operate'))
        <p class="text-secondary">Select an active branch and an available assigned counter to open a shift.</p>
    @endif
    <form class="d-flex flex-wrap gap-2 align-items-end mb-3" method="GET">
        @if($enabled)
            <label class="form-label mb-0">Status<select class="form-select" name="status"><option value="">Any</option><option value="open" @selected(($filters['status'] ?? '') === 'open')>Open</option><option value="closed" @selected(($filters['status'] ?? '') === 'closed')>Closed</option></select></label>
        @endif
        <label class="form-label mb-0">Opened from<input class="form-control" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label class="form-label mb-0">Opened through<input class="form-control" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <button class="btn btn-outline-primary">Filter</button>
    </form>
    <div class="card content-card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Shift</th><th>Cashier</th><th>Branch and counter</th><th>Opened (IST)</th><th>Status</th></tr></thead>
        <tbody>@forelse($shifts as $shift)
            <tr><td><a href="{{ route('admin.business.pos.shifts.show', [$tenant, $shift->id]) }}">#{{ $shift->id }}</a></td><td>{{ $shift->cashier_name }}</td>
                <td>{{ $shift->branch_name }}<div class="small text-secondary">{{ $shift->counter_name }}</div></td>
                <td>{{ \Illuminate\Support\Carbon::parse($shift->opened_at)->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }}</td>
                <td>{{ $shift->closed_at ? 'Closed' : 'Open' }}</td></tr>
        @empty<tr><td colspan="5">No matching shifts.</td></tr>@endforelse</tbody>
    </table></div></div>
    <div class="mt-3">{{ $shifts->links() }}</div>
@endsection
