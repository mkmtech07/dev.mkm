@extends('layouts.admin')
@section('page-title', 'POS transactions')
@section('content')
    @include('admin.business.pos.report-filters', ['invoiceSearch' => true])
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <div class="card content-card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Invoice</th><th>Sale date (IST)</th><th>Branch and counter</th><th>Cashier</th><th class="text-end">Gross sale</th><th></th></tr></thead>
        <tbody>@forelse($transactions as $sale)
            <tr><td><a href="{{ route('admin.business.pos.transactions.show', [$tenant, $sale->id]) }}">{{ $sale->number }}</a></td><td>{{ $sale->sale_date }}</td>
                <td>{{ $sale->branch_name }}<div class="small text-secondary">{{ $sale->counter_name }}</div></td><td>{{ $sale->cashier_name }}</td>
                <td class="text-end">₹{{ $money($sale->total_minor) }}</td>
                <td><a href="{{ route('admin.business.pos.transactions.receipt', [$tenant, $sale->id]) }}" target="_blank" rel="noopener">Receipt</a></td></tr>
        @empty<tr><td colspan="6">No matching transactions.</td></tr>@endforelse</tbody>
    </table></div></div>
    <div class="mt-3">{{ $transactions->links() }}</div>
@endsection
