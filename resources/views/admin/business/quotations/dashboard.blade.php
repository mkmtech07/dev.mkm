<section class="card content-card mb-4">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h3 class="h5 mb-0">Quotations</h3><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.business.quotations.reports', $business) }}">Quotation reports</a>
    </div>
    <div class="card-body">
        <dl class="row g-3 mb-0">
            <div class="col-6 col-md"><dt>Open</dt><dd class="mb-0">{{ $quotationSummary['open'] }}</dd></div>
            <div class="col-6 col-md"><dt>Pending value</dt><dd class="mb-0">₹{{ \App\Services\Billing\BillingAmounts::format($quotationSummary['pending_value']) }}</dd></div>
            <div class="col-6 col-md"><dt>Accepted</dt><dd class="mb-0">{{ $quotationSummary['counts']['accepted'] }}</dd></div>
            <div class="col-6 col-md"><dt>Converted</dt><dd class="mb-0">{{ $quotationSummary['counts']['converted'] }}</dd></div>
            <div class="col-6 col-md"><dt>Expiring in 7 days</dt><dd class="mb-0">{{ $quotationSummary['upcoming_count'] }}</dd></div>
        </dl>
    </div>
</section>
