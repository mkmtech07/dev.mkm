@extends('layouts.admin')

@section('title', $tenantInvoice->invoice_number)
@section('page-title', 'Invoice Details')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div><a class="small text-decoration-none" href="{{ route('admin.tenant-invoices.index') }}">&larr; Invoices</a><div class="d-flex align-items-center gap-2 mt-2"><h2 class="h4 mb-0">{{ $tenantInvoice->invoice_number }}</h2><span class="badge {{ $tenantInvoice->statusBadgeClass() }}">{{ \App\Models\TenantInvoice::label($tenantInvoice->status) }}</span></div><p class="text-secondary mb-0">{{ $tenantInvoice->tenant?->name ?: 'Unknown tenant' }}</p></div>
        <div class="d-flex gap-2">@if(auth()->user()->hasPermission('tenant_invoices.print'))<a class="btn btn-outline-primary" href="{{ route('admin.tenant-invoices.print', $tenantInvoice) }}" target="_blank" rel="noopener">Print</a>@endif @if(auth()->user()->hasPermission('tenant_invoices.edit'))<a class="btn btn-primary" href="{{ route('admin.tenant-invoices.edit', $tenantInvoice) }}">Edit</a>@endif @if(auth()->user()->hasPermission('tenant_invoices.delete'))<form method="POST" action="{{ route('admin.tenant-invoices.destroy', $tenantInvoice) }}" onsubmit="return confirm('Delete this invoice?')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete</button></form>@endif</div>
    </div>
    <div class="row g-4">
        <div class="col-xl-7">
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Invoice information</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Client</dt><dd class="col-sm-8">{{ $tenantInvoice->tenant?->name ?: 'Unknown tenant' }}@if($tenantInvoice->tenant?->client_email)<div class="small text-secondary">{{ $tenantInvoice->tenant->client_email }}</div>@endif</dd>
                        <dt class="col-sm-4">Subscription</dt><dd class="col-sm-8">@if($tenantInvoice->subscription)<a href="{{ route('admin.tenant-subscriptions.show', $tenantInvoice->subscription) }}">{{ $tenantInvoice->subscription->subscription_number }}</a>@else Unassigned @endif</dd>
                        <dt class="col-sm-4">Invoice date</dt><dd class="col-sm-8">{{ $tenantInvoice->invoice_date?->format('d M Y') ?: 'No date' }}</dd>
                        <dt class="col-sm-4">Due date</dt><dd class="col-sm-8">{{ $tenantInvoice->due_date?->format('d M Y') ?: 'No due date' }}</dd>
                        <dt class="col-sm-4">Notes</dt><dd class="col-sm-8"><div style="white-space:pre-wrap">{{ $tenantInvoice->notes ?: 'No notes.' }}</div></dd>
                        <dt class="col-sm-4">Terms</dt><dd class="col-sm-8 mb-0"><div style="white-space:pre-wrap">{{ $tenantInvoice->terms ?: 'No terms.' }}</div></dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Amounts</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-6">Subtotal</dt><dd class="col-6 text-end">{{ number_format((float) $tenantInvoice->subtotal, 2) }}</dd>
                        <dt class="col-6">Discount</dt><dd class="col-6 text-end">{{ number_format((float) $tenantInvoice->discount, 2) }}</dd>
                        <dt class="col-6">Tax</dt><dd class="col-6 text-end">{{ number_format((float) $tenantInvoice->tax, 2) }}</dd>
                        <dt class="col-6">Total</dt><dd class="col-6 text-end">{{ number_format((float) $tenantInvoice->total, 2) }}</dd>
                        <dt class="col-6">Paid</dt><dd class="col-6 text-end">{{ number_format((float) $tenantInvoice->paid_amount, 2) }}</dd>
                        <dt class="col-6">Due</dt><dd class="col-6 text-end mb-0">{{ number_format((float) $tenantInvoice->due_amount, 2) }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
