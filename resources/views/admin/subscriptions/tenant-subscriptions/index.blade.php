@extends('layouts.admin')

@section('title', 'Client Subscriptions')
@section('page-title', 'Client Subscriptions')

@section('content')
    @php($filtersActive = $search !== '' || $tenantId > 0 || $status !== '' || $paymentStatus !== '' || $dateFrom !== '' || $dateTo !== '' || $expiring !== '')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div><h2 class="h5 mb-1">Client subscriptions</h2><p class="text-secondary mb-0">Manage subscription periods, due amounts, and renewal status.</p></div>
        @if(auth()->user()->hasPermission('tenant_subscriptions.create'))<a class="btn btn-primary" href="{{ route('admin.tenant-subscriptions.create') }}">Add subscription</a>@endif
    </div>
    <div class="alert alert-warning">This module tracks manual/offline payments only. Online gateway can be added later.</div>
    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.tenant-subscriptions.index') }}">
                <div class="col-md-4"><input class="form-control" name="search" value="{{ $search }}" placeholder="Search client, plan, or number"></div>
                <div class="col-md-3"><select class="form-select" name="tenant_id"><option value="">All tenants</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected($tenantId === $tenant->id)>{{ $tenant->name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select class="form-select" name="status"><option value="">All statuses</option>@foreach(\App\Models\TenantSubscription::STATUSES as $item)<option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\TenantSubscription::label($item) }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select class="form-select" name="payment_status"><option value="">Any payment</option>@foreach(\App\Models\TenantSubscription::PAYMENT_STATUSES as $item)<option value="{{ $item }}" @selected($paymentStatus === $item)>{{ \App\Models\TenantSubscription::label($item) }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><input class="form-control" name="date_from" type="date" value="{{ $dateFrom }}" aria-label="Start from"></div>
                <div class="col-6 col-md-2"><input class="form-control" name="date_to" type="date" value="{{ $dateTo }}" aria-label="End to"></div>
                <div class="col-md-2"><select class="form-select" name="expiring"><option value="">Any expiry</option><option value="7" @selected($expiring === '7')>Expiring 7 days</option></select></div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)<div class="col-auto"><a class="btn btn-light" href="{{ route('admin.tenant-subscriptions.index') }}">Clear</a></div>@endif
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Subscription</th><th>Client</th><th>Plan</th><th>Status</th><th>Dates</th><th class="text-end">Due</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    @forelse($subscriptions as $subscription)
                        <tr>
                            <td><a class="fw-semibold" href="{{ route('admin.tenant-subscriptions.show', $subscription) }}">{{ $subscription->subscription_number }}</a><div class="small text-secondary">Total {{ number_format((float) $subscription->total_amount, 2) }}</div></td>
                            <td>{{ $subscription->tenant?->name ?: 'Unknown tenant' }}@if($subscription->tenant?->client_email)<div class="small text-secondary">{{ $subscription->tenant->client_email }}</div>@endif</td>
                            <td>{{ $subscription->plan?->name ?: 'Custom plan' }}</td>
                            <td><span class="badge {{ $subscription->statusBadgeClass() }}">{{ \App\Models\TenantSubscription::label($subscription->status) }}</span><div class="mt-1"><span class="badge {{ $subscription->paymentStatusBadgeClass() }}">{{ \App\Models\TenantSubscription::label($subscription->payment_status) }}</span></div></td>
                            <td><div>{{ $subscription->start_date?->format('d M Y') ?: 'No start' }}</div><div class="small text-secondary">Ends {{ $subscription->end_date?->format('d M Y') ?: 'No expiry' }}</div></td>
                            <td class="text-end">{{ number_format((float) $subscription->due_amount, 2) }}</td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tenant-subscriptions.show', $subscription) }}">View</a>
                                @if(auth()->user()->hasPermission('tenant_subscriptions.edit'))<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.tenant-subscriptions.edit', $subscription) }}">Edit</a>@endif
                                @if(auth()->user()->hasPermission('tenant_payments.create'))<a class="btn btn-sm btn-outline-success" href="{{ route('admin.tenant-payments.create', ['tenant_id' => $subscription->tenant_id, 'tenant_subscription_id' => $subscription->id]) }}">Payment</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="7">{{ $filtersActive ? 'No subscriptions match the filters.' : 'No client subscriptions created yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($subscriptions->hasPages())<div class="card-footer py-3">{{ $subscriptions->onEachSide(1)->links('pagination::bootstrap-5') }}</div>@endif
    </div>
@endsection
