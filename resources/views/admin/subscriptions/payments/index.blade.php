@extends('layouts.admin')

@section('title', 'Tenant Payments')
@section('page-title', 'Payments')

@section('content')
    @php($filtersActive = $search !== '' || $tenantId > 0 || $method !== '' || $status !== '' || $dateFrom !== '' || $dateTo !== '')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div><h2 class="h5 mb-1">Manual payments</h2><p class="text-secondary mb-0">Record offline payments and update subscription balances.</p></div>
        @if(auth()->user()->hasPermission('tenant_payments.create'))<a class="btn btn-primary" href="{{ route('admin.tenant-payments.create') }}">Add payment</a>@endif
    </div>
    <div class="alert alert-warning">This module tracks manual/offline payments only. Online gateway can be added later.</div>
    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.tenant-payments.index') }}">
                <div class="col-md-4"><input class="form-control" name="search" value="{{ $search }}" placeholder="Search payment, transaction, client"></div>
                <div class="col-md-3"><select class="form-select" name="tenant_id"><option value="">All tenants</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected($tenantId === $tenant->id)>{{ $tenant->name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select class="form-select" name="method"><option value="">All methods</option>@foreach(\App\Models\TenantPayment::PAYMENT_METHODS as $item)<option value="{{ $item }}" @selected($method === $item)>{{ \App\Models\TenantPayment::label($item) }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select class="form-select" name="status"><option value="">All statuses</option>@foreach(\App\Models\TenantPayment::PAYMENT_STATUSES as $item)<option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\TenantPayment::label($item) }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><input class="form-control" name="date_from" type="date" value="{{ $dateFrom }}"></div>
                <div class="col-6 col-md-2"><input class="form-control" name="date_to" type="date" value="{{ $dateTo }}"></div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)<div class="col-auto"><a class="btn btn-light" href="{{ route('admin.tenant-payments.index') }}">Clear</a></div>@endif
            </form>
        </div>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Payment</th><th>Client</th><th>Subscription</th><th>Method</th><th>Status</th><th class="text-end">Amount</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($payments as $payment)
                <tr>
                    <td><a class="fw-semibold" href="{{ route('admin.tenant-payments.show', $payment) }}">{{ $payment->payment_number }}</a><div class="small text-secondary">{{ $payment->payment_date?->format('d M Y') ?: 'No date' }}</div></td>
                    <td>{{ $payment->tenant?->name ?: 'Unknown tenant' }}</td>
                    <td>{{ $payment->subscription?->subscription_number ?: 'Unassigned' }}</td>
                    <td>{{ \App\Models\TenantPayment::label($payment->payment_method) }}@if($payment->transaction_id)<div class="small text-secondary">{{ $payment->transaction_id }}</div>@endif</td>
                    <td><span class="badge {{ $payment->statusBadgeClass() }}">{{ \App\Models\TenantPayment::label($payment->payment_status) }}</span></td>
                    <td class="text-end">{{ number_format((float) $payment->amount, 2) }}</td>
                    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tenant-payments.show', $payment) }}">View</a>@if(auth()->user()->hasPermission('tenant_payments.edit'))<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.tenant-payments.edit', $payment) }}">Edit</a>@endif</td>
                </tr>
            @empty
                <tr><td class="py-5 text-center text-secondary" colspan="7">{{ $filtersActive ? 'No payments match the filters.' : 'No payments recorded yet.' }}</td></tr>
            @endforelse
        </tbody></table></div>
        @if($payments->hasPages())<div class="card-footer py-3">{{ $payments->onEachSide(1)->links('pagination::bootstrap-5') }}</div>@endif
    </div>
@endsection
