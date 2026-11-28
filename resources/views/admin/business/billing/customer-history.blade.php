@php($money = \App\Services\Billing\BillingAmounts::format(...))
<section class="card content-card mt-4">
    <div class="card-header"><h3 class="h5 mb-0">Customer invoices</h3></div>
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Invoice</th><th>Date</th><th>Total (INR)</th><th>Outstanding (INR)</th></tr></thead>
        <tbody>@forelse($billingHistory['invoices'] as $invoice)
            <tr><td><a href="{{ route('admin.business.billing.invoices.show', [$tenant, $invoice]) }}">{{ $invoice->number }}</a></td>
                <td>{{ $invoice->invoice_date->toDateString() }}</td><td>{{ $money($invoice->total_minor) }}</td><td>{{ $money($invoice->balance_minor) }}</td></tr>
        @empty<tr><td colspan="4" class="p-3 text-secondary">No issued invoices for this customer in the current context.</td></tr>@endforelse</tbody>
    </table></div>
    @if($billingHistory['invoices']->hasPages())<div class="card-footer">{{ $billingHistory['invoices']->links('pagination::simple-bootstrap-5') }}</div>@endif
</section>
<section class="card content-card mt-4">
    <div class="card-header"><h3 class="h5 mb-0">Customer payments</h3></div>
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Receipt</th><th>Invoice</th><th>Date</th><th>Method</th><th>Amount (INR)</th></tr></thead>
        <tbody>@forelse($billingHistory['payments'] as $payment)
            <tr><td><a href="{{ route('admin.business.billing.payments.document', [$tenant, $payment, 'print']) }}">{{ $payment->reverses_id ? 'Reversal #' : 'Receipt #' }}{{ $payment->id }}</a></td>
                <td>{{ $payment->invoice->number }}</td><td>{{ $payment->payment_date->toDateString() }}</td><td>{{ \App\Models\Billing\SalesPayment::METHODS[$payment->method] }}</td><td>{{ $money($payment->amount_minor) }}</td></tr>
        @empty<tr><td colspan="5" class="p-3 text-secondary">No payments for this customer in the current context.</td></tr>@endforelse</tbody>
    </table></div>
    @if($billingHistory['payments']->hasPages())<div class="card-footer">{{ $billingHistory['payments']->links('pagination::simple-bootstrap-5') }}</div>@endif
</section>
