@extends('layouts.admin')
@section('page-title', 'Sales Invoices')
@section('content')
    @php($index = route('admin.business.billing.invoices.index', $tenant))
    @if($canCreate)<div class="d-flex justify-content-end mb-3"><a class="btn btn-primary" href="{{ route('admin.business.billing.invoices.create', $tenant) }}">Create invoice</a></div>@endif
    <section class="card content-card">
        @include('admin.business.billing.errors')
        <form class="card-body row g-2 align-items-end" method="GET" action="{{ $index }}">
            <div class="col-sm-4"><label for="invoice-search" class="form-label">Invoice number or customer</label><input id="invoice-search" class="form-control" type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}"></div>
            @foreach(['status' => ['draft' => 'Draft', 'issued' => 'Issued'], 'payment_status' => ['unpaid' => 'Unpaid', 'partial' => 'Partially paid', 'paid' => 'Paid / settled']] as $field => $options)
                <div class="col-sm"><label for="{{ $field }}" class="form-label">{{ $field === 'status' ? 'Invoice status' : 'Payment status' }}</label><select id="{{ $field }}" class="form-select" name="{{ $field }}"><option value="">Any</option>@foreach($options as $key => $label)<option value="{{ $key }}" @selected(($filters[$field] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
            @endforeach
            @foreach(['from', 'to'] as $field)<div class="col-sm"><label class="form-label" for="{{ $field }}">{{ ucfirst($field) }}</label><input class="form-control" type="date" name="{{ $field }}" id="{{ $field }}" value="{{ $filters[$field] ?? '' }}"></div>@endforeach
            <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
        </form>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Invoice</th><th>Customer</th><th>Branch</th><th>Date</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Outstanding</th></tr></thead>
            <tbody>
                @forelse($invoices as $invoice)
                    <tr>
                        <td><a href="{{ route('admin.business.billing.invoices.show', [$tenant, $invoice]) }}">{{ $invoice->number ?? 'Draft #'.$invoice->id }}</a></td>
                        <td>{{ $invoice->recipient['name'] }}</td><td>{{ $invoice->branch->name }}</td><td class="text-nowrap">{{ $invoice->invoice_date->toDateString() }}</td>
                        <td>{{ $invoice->status === 'draft' ? 'Draft' : \Illuminate\Support\Str::headline($invoice->payment_status) }}</td>
                        <td class="text-end">₹{{ \App\Services\Billing\BillingAmounts::format($invoice->total_minor) }}</td><td class="text-end">{{ $invoice->status === 'issued' ? '₹'.\App\Services\Billing\BillingAmounts::format($invoice->balance_minor) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center p-4 text-secondary">No invoices match your filters. Select an active branch to create a new invoice.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($invoices->hasPages())<div class="card-footer">{{ $invoices->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection
