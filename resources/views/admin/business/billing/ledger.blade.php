@extends('layouts.admin')
@section('page-title', $credit ? 'Credit Notes' : 'Payments')
@section('content')
    @php($prefix = $credit ? 'credits' : 'payments')
    <div class="card content-card table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>{{ $credit ? 'Credit note' : 'Receipt' }}</th><th>Invoice</th><th>Date</th><th>{{ $credit ? 'Reason' : 'Payment method' }}</th><th>Amount (INR)</th><th>Documents</th></tr></thead>
            <tbody>@forelse($entries as $entry)
                <tr><td>{{ $credit ? $entry->number : ($entry->reverses_id ? 'Reversal #' : ($entry->amount_minor < 0 ? 'Refund #' : 'Receipt #')).$entry->id }}</td>
                    <td><a href="{{ route('admin.business.billing.invoices.show', [$tenant, $entry->invoice_id]) }}">{{ $entry->invoice->number }}</a></td>
                    <td class="text-nowrap">{{ ($credit ? $entry->credit_date : $entry->payment_date)->toDateString() }}</td>
                    <td>{{ $credit ? $entry->reason : \App\Models\Billing\SalesPayment::METHODS[$entry->method] }}</td>
                    <td>{{ \App\Services\Billing\BillingAmounts::format($credit ? $entry->total_minor : $entry->amount_minor) }}</td>
                    <td><a href="{{ route('admin.business.billing.'.$prefix.'.document', [$tenant, $entry, 'print']) }}">Print</a><a class="ms-2" href="{{ route('admin.business.billing.'.$prefix.'.document', [$tenant, $entry, 'pdf']) }}">PDF</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-4 text-center text-secondary">No {{ $credit ? 'credit notes' : 'payments' }} in this workspace context.</td></tr>
            @endforelse</tbody>
        </table>
        @if($entries->hasPages())<div class="card-footer">{{ $entries->links('pagination::bootstrap-5') }}</div>@endif
    </div>
@endsection
