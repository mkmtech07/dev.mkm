@extends('layouts.admin')
@section('page-title', 'Quotation and invoice attribution')
@section('content')
    @include('admin.business.billing.errors')
    <p>Dates select opportunities by creation. Quotations use the latest numbered revision per family. Issued and net amounts exclude GST and reflect linked invoices and credits.</p>
    @include('admin.business.crm.transaction-filters')
    <div class="row g-2 mb-3">
        @foreach($fields as $field => $label)
            <div class="col-6 col-lg-4"><div class="card content-card p-3 h-100">{{ $label }} <strong>₹{{ $money($report['totals']->{$field}) }}</strong></div></div>
        @endforeach
    </div>
    <p>{{ $report['unattributed']->total }} unattributed issued invoices with ₹{{ $money($report['unattributed']->value_minor) }} in taxable value, for the selected invoice dates and branches.</p>
    <p><a href="{{ route('admin.business.crm.attribution', [$tenant, ...$filters, 'format' => 'csv']) }}">Export opportunity attribution CSV</a></p>
    <div class="card content-card p-3"><div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Opportunity</th><th>Assigned user</th><th>Quote families</th><th>Invoice drafts</th><th>Issued invoices</th>@foreach($fields as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>@forelse($rows as $row)
            <tr><td><a href="{{ route('admin.business.crm.record', [$tenant, 'opportunities', $row->id]) }}">{{ $row->name }}</a></td>
                <td>{{ $row->assignee }}</td><td>{{ $row->quote_count }}</td><td>{{ $row->drafts }}</td><td>{{ $row->issued }}</td>
                @foreach($fields as $field => $label)<td>₹{{ $money($row->{$field}) }}</td>@endforeach
            </tr>
        @empty<tr><td colspan="11">No opportunities in this scope.</td></tr>@endforelse</tbody>
    </table></div>{{ $rows->links() }}</div>
    <section class="card content-card p-3 mt-3"><h2 class="h5">Unattributed issued invoices</h2>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Invoice</th><th>Invoice date</th><th>Taxable value</th></tr></thead>
            <tbody>@forelse($unattributed as $invoice)
                <tr><td><a href="{{ route('admin.business.billing.invoices.show', [$tenant, $invoice->id]) }}">{{ $invoice->number }}</a></td>
                    <td>{{ $invoice->invoice_date }}</td><td>₹{{ $money($invoice->taxable_minor) }}</td></tr>
            @empty<tr><td colspan="3">No unattributed invoices for these invoice dates and branches.</td></tr>@endforelse</tbody>
        </table></div>{{ $unattributed->links() }}
    </section>
@endsection
