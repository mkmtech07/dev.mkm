@extends('layouts.admin')

@section('title', 'Tenant Invoices')
@section('page-title', 'Invoices')

@section('content')
    @php($filtersActive = $search !== '' || $tenantId > 0 || $status !== '' || $dateFrom !== '' || $dateTo !== '')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div><h2 class="h5 mb-1">Invoices</h2><p class="text-secondary mb-0">Create manual invoices and print client-ready records.</p></div>
        @if(auth()->user()->hasPermission('tenant_invoices.create'))<a class="btn btn-primary" href="{{ route('admin.tenant-invoices.create') }}">Create invoice</a>@endif
    </div>
    <div class="alert alert-warning">This module tracks manual/offline payments only. Online gateway can be added later.</div>
    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.tenant-invoices.index') }}">
                <div class="col-md-4"><input class="form-control" name="search" value="{{ $search }}" placeholder="Search invoice or client"></div>
                <div class="col-md-3"><select class="form-select" name="tenant_id"><option value="">All tenants</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected($tenantId === $tenant->id)>{{ $tenant->name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select class="form-select" name="status"><option value="">All statuses</option>@foreach(\App\Models\TenantInvoice::STATUSES as $item)<option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\TenantInvoice::label($item) }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><input class="form-control" name="date_from" type="date" value="{{ $dateFrom }}"></div>
                <div class="col-6 col-md-2"><input class="form-control" name="date_to" type="date" value="{{ $dateTo }}"></div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)<div class="col-auto"><a class="btn btn-light" href="{{ route('admin.tenant-invoices.index') }}">Clear</a></div>@endif
            </form>
        </div>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Invoice</th><th>Client</th><th>Subscription</th><th>Status</th><th>Due date</th><th class="text-end">Total</th><th class="text-end">Due</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($invoices as $invoice)
                <tr>
                    <td><a class="fw-semibold" href="{{ route('admin.tenant-invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a><div class="small text-secondary">{{ $invoice->invoice_date?->format('d M Y') ?: 'No date' }}</div></td>
                    <td>{{ $invoice->tenant?->name ?: 'Unknown tenant' }}</td>
                    <td>{{ $invoice->subscription?->subscription_number ?: 'Unassigned' }}</td>
                    <td><span class="badge {{ $invoice->statusBadgeClass() }}">{{ \App\Models\TenantInvoice::label($invoice->status) }}</span></td>
                    <td>{{ $invoice->due_date?->format('d M Y') ?: 'No date' }}</td>
                    <td class="text-end">{{ number_format((float) $invoice->total, 2) }}</td>
                    <td class="text-end">{{ number_format((float) $invoice->due_amount, 2) }}</td>
                    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tenant-invoices.show', $invoice) }}">View</a>@if(auth()->user()->hasPermission('tenant_invoices.print'))<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.tenant-invoices.print', $invoice) }}" target="_blank" rel="noopener">Print</a>@endif</td>
                </tr>
            @empty
                <tr><td class="py-5 text-center text-secondary" colspan="8">{{ $filtersActive ? 'No invoices match the filters.' : 'No invoices created yet.' }}</td></tr>
            @endforelse
        </tbody></table></div>
        @if($invoices->hasPages())<div class="card-footer py-3">{{ $invoices->onEachSide(1)->links('pagination::bootstrap-5') }}</div>@endif
    </div>
@endsection
