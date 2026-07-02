@extends('layouts.admin')

@section('title', 'Subscription Dashboard')
@section('page-title', 'Subscriptions')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Client subscription dashboard</h2>
            <p class="text-secondary mb-0">Track plan expiry, manual payments, due amounts, and invoices.</p>
        </div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('tenant_payments.create'))<a class="btn btn-outline-primary" href="{{ route('admin.tenant-payments.create') }}">Add payment</a>@endif
            @if(auth()->user()->hasPermission('tenant_subscriptions.create'))<a class="btn btn-primary" href="{{ route('admin.tenant-subscriptions.create') }}">Add subscription</a>@endif
        </div>
    </div>

    <div class="alert alert-warning">
        This module tracks manual/offline payments only. Online gateway can be added later.
    </div>

    <div class="row g-3 mb-4">
        @foreach([
            ['Total active clients', $stats['total_active_clients'], 'success'],
            ['Trial clients', $stats['trial_clients'], 'info'],
            ['Due subscriptions', $stats['due_subscriptions'], 'warning'],
            ['Overdue subscriptions', $stats['overdue_subscriptions'], 'danger'],
            ['Expired subscriptions', $stats['expired_subscriptions'], 'secondary'],
            ['Monthly revenue', number_format($stats['monthly_revenue'], 2), 'primary'],
            ['Total paid amount', number_format($stats['total_paid_amount'], 2), 'success'],
            ['Total due amount', number_format($stats['total_due_amount'], 2), 'danger'],
            ['Today payments', number_format($stats['today_payments'], 2), 'info'],
            ['This month payments', number_format($stats['this_month_payments'], 2), 'primary'],
        ] as [$label, $value, $color])
            <div class="col-6 col-lg-4 col-xxl-2">
                <div class="card content-card h-100 border-start border-4 border-{{ $color }}">
                    <div class="card-body">
                        <div class="small text-secondary mb-1">{{ $label }}</div>
                        <div class="h4 mb-0">{{ $value }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-6">
            <div class="card content-card h-100">
                <div class="card-header"><h3 class="h6 mb-0">Recent payments</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Payment</th><th>Client</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @forelse($stats['recent_payments'] as $payment)
                                <tr>
                                    <td><a href="{{ route('admin.tenant-payments.show', $payment) }}">{{ $payment->payment_number }}</a><div class="small text-secondary">{{ $payment->payment_date?->format('d M Y') ?: 'No date' }}</div></td>
                                    <td>{{ $payment->tenant?->name ?: 'Unknown tenant' }}</td>
                                    <td><span class="badge {{ $payment->statusBadgeClass() }}">{{ \App\Models\TenantPayment::label($payment->payment_status) }}</span></td>
                                    <td class="text-end">{{ number_format((float) $payment->amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="4">No payments recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card content-card h-100">
                <div class="card-header"><h3 class="h6 mb-0">Expiring within 7 days</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Client</th><th>Plan</th><th>End date</th><th class="text-end">Due</th></tr></thead>
                        <tbody>
                            @forelse($stats['expiring_subscriptions'] as $subscription)
                                <tr>
                                    <td><a href="{{ route('admin.tenant-subscriptions.show', $subscription) }}">{{ $subscription->tenant?->name ?: 'Unknown tenant' }}</a></td>
                                    <td>{{ $subscription->plan?->name ?: 'Custom plan' }}</td>
                                    <td>{{ $subscription->end_date?->format('d M Y') ?: 'No expiry' }}</td>
                                    <td class="text-end">{{ number_format((float) $subscription->due_amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="4">No subscriptions expire in the next 7 days.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card content-card h-100">
                <div class="card-header"><h3 class="h6 mb-0">Overdue clients</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Client</th><th>Status</th><th>End date</th><th class="text-end">Due</th></tr></thead>
                        <tbody>
                            @forelse($stats['overdue_clients'] as $subscription)
                                <tr>
                                    <td><a href="{{ route('admin.tenant-subscriptions.show', $subscription) }}">{{ $subscription->tenant?->name ?: 'Unknown tenant' }}</a></td>
                                    <td><span class="badge {{ $subscription->statusBadgeClass() }}">{{ \App\Models\TenantSubscription::label($subscription->status) }}</span></td>
                                    <td>{{ $subscription->end_date?->format('d M Y') ?: 'No expiry' }}</td>
                                    <td class="text-end">{{ number_format((float) $subscription->due_amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="4">No overdue clients.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card content-card h-100">
                <div class="card-header"><h3 class="h6 mb-0">Recent invoices</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Invoice</th><th>Client</th><th>Status</th><th class="text-end">Due</th></tr></thead>
                        <tbody>
                            @forelse($stats['recent_invoices'] as $invoice)
                                <tr>
                                    <td><a href="{{ route('admin.tenant-invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a><div class="small text-secondary">{{ $invoice->invoice_date?->format('d M Y') ?: 'No date' }}</div></td>
                                    <td>{{ $invoice->tenant?->name ?: 'Unknown tenant' }}</td>
                                    <td><span class="badge {{ $invoice->statusBadgeClass() }}">{{ \App\Models\TenantInvoice::label($invoice->status) }}</span></td>
                                    <td class="text-end">{{ number_format((float) $invoice->due_amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="4">No invoices created yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
