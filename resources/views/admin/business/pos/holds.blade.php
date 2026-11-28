@extends('layouts.admin')
@section('page-title', 'Held bills')
@section('content')
    @include('admin.business.billing.errors')
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <label class="form-label mb-0">Reference, label or customer<input class="form-control" name="search" value="{{ $search }}"></label>
        <button class="btn btn-outline-primary">Search</button>
    </form>
    @unless($available)<p class="text-secondary">Open your own shift at the bill’s counter to resume or cancel it.</p>@endunless
    <div class="card content-card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Reference</th><th>Customer</th><th>Counter and cashier</th><th>Updated (IST)</th><th>Actions</th></tr></thead>
        <tbody>@forelse($holds as $hold)
            <tr><td>{{ $hold->reference }}<div class="small text-secondary">{{ $hold->label }}</div></td><td>{{ $hold->customer_name ?: 'Walk-in customer' }}</td>
                <td>{{ $hold->counter_name }}<div class="small text-secondary">{{ $hold->cashier_name }}</div></td>
                <td>{{ \Illuminate\Support\Carbon::parse($hold->updated_at)->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }}</td>
                <td>@if($available && $shift->counter_id == $hold->counter_id)
                    <div class="d-flex gap-2">
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.business.pos.sell', [$tenant, 'resume' => $hold->id]) }}">Resume</a>
                        <form method="POST" action="{{ route('admin.business.pos.holds.cancel', [$tenant, $hold->id]) }}" onsubmit="return confirm('Cancel this held bill?');">
                            @csrf<input type="hidden" name="branch_id" value="{{ $context->branch->id }}"><input type="hidden" name="shift_id" value="{{ $shift->id }}">
                            <input type="hidden" name="version" value="{{ $hold->version }}"><button class="btn btn-sm btn-outline-danger">Cancel bill</button>
                        </form>
                    </div>
                @else — @endif</td></tr>
        @empty<tr><td colspan="5">No matching held bills.</td></tr>@endforelse</tbody>
    </table></div></div>
    <div class="mt-3">{{ $holds->links() }}</div>
@endsection
