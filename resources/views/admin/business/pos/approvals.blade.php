@extends('layouts.admin')
@section('page-title', 'Discount approvals')
@section('content')
    @include('admin.business.billing.errors')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    @unless($context->branch)<p class="text-secondary">Select the cashier’s branch to approve a request.</p>@endunless
    <div class="card content-card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Request</th><th>Cashier and counter</th><th>Reason</th><th>Discount</th><th>Payable</th><th>Status</th></tr></thead>
        <tbody>@forelse($approvals as $approval)
            <tr><td>#{{ $approval->id }}</td><td>{{ $approval->cashier_name }}<div class="small text-secondary">{{ $approval->counter_name }}</div></td>
                <td>{{ $approval->reason }}
                    <details class="small mt-1"><summary>Cart lines</summary>
                        <ul class="mb-0 ps-3">
                            @foreach(json_decode($approval->lines, true, flags: JSON_THROW_ON_ERROR) as $line)
                                <li>{{ $line['name'] }} ({{ $line['code'] }}) · {{ $money($line['quantity_milli'], 3) }} {{ $line['unit'] }} · Discount ₹{{ $money($line['discount_minor']) }} · Total ₹{{ $money($line['total_minor']) }}</li>
                            @endforeach
                        </ul>
                    </details>
                </td><td>₹{{ $money($approval->discount_minor) }}</td><td>₹{{ $money($approval->total_minor) }}</td>
                <td>@if($approval->approved_at)Approved @elseif($context->branch)
                    <form method="POST" action="{{ route('admin.business.pos.approvals.approve', [$tenant, $approval->id]) }}">
                        @csrf<input type="hidden" name="branch_id" value="{{ $context->branch->id }}"><button class="btn btn-sm btn-primary">Approve</button>
                    </form>
                @else Pending @endif</td></tr>
        @empty<tr><td colspan="6">No discount requests for open shifts.</td></tr>@endforelse</tbody>
    </table></div></div>
    <div class="mt-3">{{ $approvals->links() }}</div>
@endsection
