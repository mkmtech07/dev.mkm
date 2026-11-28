@php($money = \App\Services\Billing\BillingAmounts::format(...))
<section class="card content-card mb-4">
    <div class="card-header d-flex justify-content-between gap-2 align-items-center">
        <h3 class="h5 mb-0">Today's POS sales</h3>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.business.pos.reports.index', $business) }}">POS reports</a>
    </div>
    <div class="card-body">
        <dl class="row g-3 mb-0">
            @foreach(['gross' => 'Gross sales', 'cash' => 'Cash received', 'digital' => 'Digital payments', 'refunds' => 'Refunds'] as $key => $label)
                <div class="col-6 col-md-3"><dt class="small text-secondary">{{ $label }}</dt><dd class="mb-0 fs-5">₹{{ $money($posSummary[$key]) }}</dd></div>
            @endforeach
            @foreach(['counters' => 'Active counters', 'shifts' => 'Open shifts', 'held' => 'Held bills'] as $key => $label)
                <div class="col-6 col-md-3"><dt class="small text-secondary">{{ $label }}</dt><dd class="mb-0">{{ $posSummary[$key] }}</dd></div>
            @endforeach
        </dl>
    </div>
</section>
