@extends('layouts.admin')

@section('title', $tenantPayment->payment_number)
@section('page-title', 'Payment Details')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div><a class="small text-decoration-none" href="{{ route('admin.tenant-payments.index') }}">&larr; Payments</a><div class="d-flex align-items-center gap-2 mt-2"><h2 class="h4 mb-0">{{ $tenantPayment->payment_number }}</h2><span class="badge {{ $tenantPayment->statusBadgeClass() }}">{{ \App\Models\TenantPayment::label($tenantPayment->payment_status) }}</span></div><p class="text-secondary mb-0">{{ $tenantPayment->tenant?->name ?: 'Unknown tenant' }}</p></div>
        <div class="d-flex gap-2">@if(auth()->user()->hasPermission('tenant_payments.edit'))<a class="btn btn-primary" href="{{ route('admin.tenant-payments.edit', $tenantPayment) }}">Edit</a>@endif @if(auth()->user()->hasPermission('tenant_payments.delete'))<form method="POST" action="{{ route('admin.tenant-payments.destroy', $tenantPayment) }}" onsubmit="return confirm('Delete this payment? Subscription totals will be recalculated.')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete</button></form>@endif</div>
    </div>
    <div class="row g-4">
        <div class="col-xl-7">
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Payment information</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Client</dt><dd class="col-sm-8">{{ $tenantPayment->tenant?->name ?: 'Unknown tenant' }}@if($tenantPayment->tenant?->client_email)<div class="small text-secondary">{{ $tenantPayment->tenant->client_email }}</div>@endif</dd>
                        <dt class="col-sm-4">Subscription</dt><dd class="col-sm-8">@if($tenantPayment->subscription)<a href="{{ route('admin.tenant-subscriptions.show', $tenantPayment->subscription) }}">{{ $tenantPayment->subscription->subscription_number }}</a>@else Unassigned @endif</dd>
                        <dt class="col-sm-4">Amount</dt><dd class="col-sm-8">{{ number_format((float) $tenantPayment->amount, 2) }}</dd>
                        <dt class="col-sm-4">Method</dt><dd class="col-sm-8">{{ \App\Models\TenantPayment::label($tenantPayment->payment_method) }}</dd>
                        <dt class="col-sm-4">Transaction ID</dt><dd class="col-sm-8">{{ $tenantPayment->transaction_id ?: 'Not provided' }}</dd>
                        <dt class="col-sm-4">Payment date</dt><dd class="col-sm-8">{{ $tenantPayment->payment_date?->format('d M Y') ?: 'No date' }}</dd>
                        <dt class="col-sm-4">Received by</dt><dd class="col-sm-8">{{ $tenantPayment->receiver?->name ?: 'System' }}</dd>
                        <dt class="col-sm-4">Private receipt</dt><dd class="col-sm-8">{{ $tenantPayment->receipt_file ? basename($tenantPayment->receipt_file) : 'No receipt uploaded' }}</dd>
                        <dt class="col-sm-4">Notes</dt><dd class="col-sm-8 mb-0"><div style="white-space:pre-wrap">{{ $tenantPayment->notes ?: 'No notes.' }}</div></dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Balance effect</h3></div>
                <div class="card-body p-4">
                    @if($tenantPayment->subscription)
                        <dl class="row mb-0">
                            <dt class="col-6">Subscription total</dt><dd class="col-6 text-end">{{ number_format((float) $tenantPayment->subscription->total_amount, 2) }}</dd>
                            <dt class="col-6">Paid amount</dt><dd class="col-6 text-end">{{ number_format((float) $tenantPayment->subscription->paid_amount, 2) }}</dd>
                            <dt class="col-6">Due amount</dt><dd class="col-6 text-end mb-0">{{ number_format((float) $tenantPayment->subscription->due_amount, 2) }}</dd>
                        </dl>
                    @else
                        <p class="text-secondary mb-0">This payment is not linked to a subscription, so it does not affect subscription totals.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
