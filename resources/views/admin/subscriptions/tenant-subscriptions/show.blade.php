@extends('layouts.admin')

@section('title', $tenantSubscription->subscription_number)
@section('page-title', 'Subscription Details')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div><a class="small text-decoration-none" href="{{ route('admin.tenant-subscriptions.index') }}">&larr; Client subscriptions</a><div class="d-flex align-items-center flex-wrap gap-2 mt-2"><h2 class="h4 mb-0">{{ $tenantSubscription->subscription_number }}</h2><span class="badge {{ $tenantSubscription->statusBadgeClass() }}">{{ \App\Models\TenantSubscription::label($tenantSubscription->status) }}</span><span class="badge {{ $tenantSubscription->paymentStatusBadgeClass() }}">{{ \App\Models\TenantSubscription::label($tenantSubscription->payment_status) }}</span></div><p class="text-secondary mb-0">{{ $tenantSubscription->tenant?->name ?: 'Unknown tenant' }} - {{ $tenantSubscription->plan?->name ?: 'Custom plan' }}</p></div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('tenant_payments.create'))<a class="btn btn-success" href="{{ route('admin.tenant-payments.create', ['tenant_id' => $tenantSubscription->tenant_id, 'tenant_subscription_id' => $tenantSubscription->id]) }}">Add payment</a>@endif
            @if(auth()->user()->hasPermission('tenant_invoices.create'))<a class="btn btn-outline-primary" href="{{ route('admin.tenant-invoices.create', ['tenant_id' => $tenantSubscription->tenant_id, 'tenant_subscription_id' => $tenantSubscription->id]) }}">Create invoice</a>@endif
            @if(auth()->user()->hasPermission('tenant_subscriptions.edit'))<a class="btn btn-primary" href="{{ route('admin.tenant-subscriptions.edit', $tenantSubscription) }}">Edit</a>@endif
        </div>
    </div>

    @if(in_array($tenantSubscription->status, ['due', 'overdue', 'expired'], true))
        <div class="alert alert-warning">This subscription is {{ \App\Models\TenantSubscription::label($tenantSubscription->status) }}. Tenant status and demo expiry were not changed automatically.</div>
    @endif

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Amounts</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-6">Amount</dt><dd class="col-6 text-end">{{ number_format((float) $tenantSubscription->amount, 2) }}</dd>
                        <dt class="col-6">Discount</dt><dd class="col-6 text-end">{{ number_format((float) $tenantSubscription->discount, 2) }}</dd>
                        <dt class="col-6">Tax</dt><dd class="col-6 text-end">{{ number_format((float) $tenantSubscription->tax, 2) }}</dd>
                        <dt class="col-6">Total</dt><dd class="col-6 text-end">{{ number_format((float) $tenantSubscription->total_amount, 2) }}</dd>
                        <dt class="col-6">Paid</dt><dd class="col-6 text-end">{{ number_format((float) $tenantSubscription->paid_amount, 2) }}</dd>
                        <dt class="col-6">Due</dt><dd class="col-6 text-end mb-0">{{ number_format((float) $tenantSubscription->due_amount, 2) }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Access term</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Access type</dt><dd class="col-7">{{ \App\Models\TenantSubscription::label($tenantSubscription->accessType()) }}</dd>
                        <dt class="col-5">Term status</dt><dd class="col-7">{{ \App\Models\TenantSubscription::label($tenantSubscription->accessStatus()) }}</dd>
                        <dt class="col-5">Start</dt><dd class="col-7">{{ $tenantSubscription->start_date?->format('d M Y') ?: 'Not set' }}</dd>
                        <dt class="col-5">End</dt><dd class="col-7">{{ $tenantSubscription->end_date?->format('d M Y') ?: 'No expiry' }}</dd>
                        <dt class="col-5">Trial</dt><dd class="col-7">{{ $tenantSubscription->trial_ends_at?->format('d M Y') ?: 'Not set' }}</dd>
                        <dt class="col-5">Auto renew</dt><dd class="col-7 mb-0">{{ $tenantSubscription->auto_renew ? 'Yes' : 'No' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            @if(auth()->user()->hasPermission('tenant_subscriptions.renew'))
                <div class="card content-card mb-4">
                    <div class="card-header"><h3 class="h6 mb-0">Renew subscription</h3></div>
                    <div class="card-body p-4">
                        <form class="row g-2" method="POST" action="{{ route('admin.tenant-subscriptions.renew', $tenantSubscription) }}">
                            @csrf
                            <div class="col-md-6"><select class="form-select" name="subscription_plan_id"><option value="">Use current/custom plan</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected($tenantSubscription->subscription_plan_id === $plan->id)>{{ $plan->name }} - {{ number_format((float) $plan->price, 2) }}</option>@endforeach</select></div>
                            <div class="col-md-4"><input class="form-control" name="start_date" type="date" aria-label="Renewal start date"></div>
                            <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Renew</button></div>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Recent payments</h3></div>
                <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Payment</th><th>Status</th><th>Date</th><th class="text-end">Amount</th></tr></thead><tbody>
                    @forelse($tenantSubscription->payments as $payment)
                        <tr><td><a href="{{ route('admin.tenant-payments.show', $payment) }}">{{ $payment->payment_number }}</a><div class="small text-secondary">{{ \App\Models\TenantPayment::label($payment->payment_method) }}</div></td><td><span class="badge {{ $payment->statusBadgeClass() }}">{{ \App\Models\TenantPayment::label($payment->payment_status) }}</span></td><td>{{ $payment->payment_date?->format('d M Y') ?: 'No date' }}</td><td class="text-end">{{ number_format((float) $payment->amount, 2) }}</td></tr>
                    @empty
                        <tr><td class="py-4 text-center text-secondary" colspan="4">No payments recorded for this subscription.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Recent invoices</h3></div>
                <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Invoice</th><th>Status</th><th>Due date</th><th class="text-end">Due</th></tr></thead><tbody>
                    @forelse($tenantSubscription->invoices as $invoice)
                        <tr><td><a href="{{ route('admin.tenant-invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a></td><td><span class="badge {{ $invoice->statusBadgeClass() }}">{{ \App\Models\TenantInvoice::label($invoice->status) }}</span></td><td>{{ $invoice->due_date?->format('d M Y') ?: 'No date' }}</td><td class="text-end">{{ number_format((float) $invoice->due_amount, 2) }}</td></tr>
                    @empty
                        <tr><td class="py-4 text-center text-secondary" colspan="4">No invoices created for this subscription.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>
        </div>
    </div>
@endsection
