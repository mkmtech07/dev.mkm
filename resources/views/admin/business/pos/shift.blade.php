@extends('layouts.admin')
@section('page-title', 'Cashier shift')
@section('content')
    @include('admin.business.billing.errors')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div><h2 class="h4 mb-1">Shift #{{ $shift->id }} · {{ $shift->closed_at ? 'Closed' : 'Open' }}</h2>
            <div class="text-secondary">{{ $shift->cashier_name }} · {{ $shift->branch_name }} · {{ $shift->counter_name }} · {{ $shift->warehouse_name }}</div>
            <div class="small text-secondary">Opened {{ \Illuminate\Support\Carbon::parse($shift->opened_at)->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }} IST
                @if($shift->closed_at) · Closed {{ \Illuminate\Support\Carbon::parse($shift->closed_at)->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }} IST @endif</div>
        </div>
        <div>
            <a class="btn btn-light" href="{{ route('admin.business.pos.shifts.index', $tenant) }}">Shifts</a>
            @if($enabled)<a class="btn btn-outline-primary" href="{{ route('admin.business.pos.shifts.print', [$tenant, $shift->id]) }}" target="_blank" rel="noopener">Print shift summary</a>@endif
            @if($enabled && !$shift->closed_at && $shift->cashier_id == $context->membership->user_id)
                <a class="btn btn-primary" href="{{ route('admin.business.pos.sell', $tenant) }}">Open POS</a>
            @endif
        </div>
    </div>
    <div class="row g-3">
        <section class="col-xl-5"><div class="card content-card"><div class="card-header"><h3 class="h6 mb-0">Cash reconciliation</h3></div>
            <div class="card-body">@include('admin.business.pos.shift-totals')</div>
            @if($canClose)
                <form class="card-footer" method="POST" action="{{ route('admin.business.pos.shifts.close', [$tenant, $shift->id]) }}" onsubmit="return confirm('Close this shift with the counted cash entered?');">
                    @csrf<input type="hidden" name="branch_id" value="{{ $context->branch->id }}">
                    <label class="form-label">Counted cash (₹)<input class="form-control" type="number" step=".01" min="0" inputmode="decimal" name="counted" value="{{ old('counted') }}" required></label>
                    <label class="form-label d-block">Closing notes<textarea class="form-control" name="notes" rows="2" maxlength="500">{{ old('notes') }}</textarea></label>
                    <p class="form-text">A reason is required for a cash difference or when closing another cashier’s shift.</p>
                    <button class="btn btn-primary">Close and reconcile</button>
                </form>
            @endif
        </div></section>
        <section class="col-xl-7"><div class="card content-card"><div class="card-header"><h3 class="h6 mb-0">Drawer movements</h3></div>
            @if($canAdjust)
                <form method="POST" action="{{ route('admin.business.pos.shifts.movements', [$tenant, $shift->id]) }}" class="card-body d-flex flex-wrap gap-2 align-items-end">
                    @csrf<input type="hidden" name="branch_id" value="{{ $context->branch->id }}">
                    <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <label class="form-label mb-0">Entry<select class="form-select" name="kind"><option value="cash_in">Cash in</option><option value="cash_out" @selected(old('kind') === 'cash_out')>Cash out</option></select></label>
                    <label class="form-label mb-0">Amount (₹)<input class="form-control" type="number" inputmode="decimal" min=".01" step=".01" name="amount" required></label>
                    <label class="form-label mb-0 flex-grow-1">Reason<input class="form-control" name="reason" maxlength="500" required></label>
                    <button class="btn btn-outline-primary">Record movement</button>
                </form>
            @endif
            <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Entry</th><th>Amount</th><th>Recorded by</th><th>Reason</th></tr></thead>
                <tbody>@forelse($movements as $movement)
                    <tr><td>{{ ucfirst(str_replace('_', ' ', $movement->kind)) }}<div class="text-secondary small">{{ \Illuminate\Support\Carbon::parse($movement->created_at)->setTimezone('Asia/Kolkata')->format('d M, H:i') }} IST</div></td>
                        <td>₹{{ $money($movement->amount_minor) }}</td><td>{{ $movement->actor_name }}</td><td>{{ $movement->reason ?: '—' }}</td></tr>
                @empty<tr><td colspan="4">No cash movements.</td></tr>@endforelse</tbody>
            </table></div>
            @if($movements->hasPages())<div class="card-footer">{{ $movements->links() }}</div>@endif
        </div></section>
    </div>
@endsection
