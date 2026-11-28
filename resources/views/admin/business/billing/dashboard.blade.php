@php($money = \App\Services\Billing\BillingAmounts::format(...))
<section class="card content-card mb-4">
    <div class="card-header d-flex justify-content-between gap-2"><h3 class="h5 mb-0">Sales summary</h3><a href="{{ route('admin.business.billing.invoices.index', $business) }}">Sales invoices</a></div>
    <div class="card-body p-4">
        <dl class="row mb-2">
            @foreach(['today' => 'Today’s issued sales', 'month' => 'Month-to-date sales', 'payments' => 'Month-to-date net payments', 'outstanding' => 'Current outstanding'] as $key => $label)
                <dt class="col-sm-8">{{ $label }}</dt><dd class="col-sm-4">₹{{ $money($salesSummary[$key]) }}</dd>
            @endforeach
            <dt class="col-sm-8">Issued invoices / drafts</dt><dd class="col-sm-4">{{ $salesSummary['issued'] }} / {{ $salesSummary['drafts'] }}</dd>
        </dl>
        <h4 class="h6">Recent issued invoices</h4>
        @forelse($salesSummary['recent'] as $invoice)
            <div><a href="{{ route('admin.business.billing.invoices.show', [$business, $invoice]) }}">{{ $invoice->number }}</a> · {{ $invoice->invoice_date->toDateString() }} · ₹{{ $money($invoice->total_minor) }}</div>
        @empty
            <p class="text-secondary mb-0">No issued invoices in this workspace context.</p>
        @endforelse
    </div>
</section>
