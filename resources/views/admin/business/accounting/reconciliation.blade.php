@php($money = \App\Services\Billing\BillingAmounts::format(...))
<section class="card content-card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">Current operational controls</h2></div>
    @include('admin.business.accounting.control-table', ['comparisons' => $data['comparisons'], 'preview' => false])
    <div class="card-footer">{{ $data['unbalanced'] }} invalid posted journals · {{ $data['pending'] }} queued or failed sources</div>
</section>
<section class="card content-card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">Historical records without captured accounting events</h2></div>
    <div class="card-body">
        <p class="small text-secondary">Check these counts against opening schedules. Historical issues, receipts and payments retain their original documents.</p>
        <dl class="row mb-0">@foreach($data['historical'] as $source => $count)
            <dt class="col-sm-6"><a href="{{ route('admin.business.accounting.historical', [$tenant,$source]) }}">{{ ucfirst(str_replace('_',' ',$source)) }}</a></dt><dd class="col-sm-6">{{ $count }}</dd>
        @endforeach</dl>
    </div>
</section>
<section class="card content-card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <h2 class="h6 mb-0">Queued sources</h2>
        @if($canManage)
            <form method="POST" action="{{ route('admin.business.accounting.catch-up', $tenant) }}">
                @include('admin.business.accounting.scope')
                <button class="btn btn-sm btn-primary">Post next batch across business</button>
            </form>
        @endif
    </div>
    <div class="table-responsive"><table class="table mb-0 align-middle">
        <thead><tr><th>Date</th><th>Source</th><th>Status</th><th>Review</th></tr></thead>
        <tbody>@forelse($data['sources'] as $source)
            <tr><td>{{ $source->source_date }}</td><td>{{ str_replace('_',' ',$source->source_type) }} #{{ $source->source_id }}</td><td>{{ ucfirst($source->status) }}</td>
                <td>{{ $source->error }}
                    @if($canManage && $source->source_date < $settings->starts_on && $source->status !== 'historical')
                        <form class="d-flex flex-wrap gap-2" method="POST" action="{{ route('admin.business.accounting.acknowledge', [$tenant,$source->id]) }}">
                            @include('admin.business.accounting.scope')
                            <input class="form-control w-auto" name="reason" aria-label="Opening reconciliation evidence" placeholder="Opening reconciliation evidence" required maxlength="400">
                            <button class="btn btn-outline-primary">Record as historical</button>
                        </form>
                    @endif
                </td></tr>
        @empty<tr><td colspan="4">No queued, failed or acknowledged sources in this scope.</td></tr>@endforelse</tbody>
    </table></div>
    @if($data['sources']->hasPages())<div class="card-footer">{{ $data['sources']->links() }}</div>@endif
</section>
<section class="card content-card">
    <div class="card-header"><h2 class="h6 mb-0">Unadjusted POS cash differences</h2></div>
    <ul class="list-group list-group-flush">@forelse($data['variances'] as $shift)
        <li class="list-group-item">Shift #{{ $shift->id }} · Branch #{{ $shift->branch_id }} · Difference ₹{{ $money($shift->difference_minor) }}
            @if($canManage && $context->branch?->id === $shift->branch_id)
                <form method="POST" class="d-flex flex-wrap gap-2 mt-2" action="{{ route('admin.business.accounting.variance', [$tenant,$shift->id]) }}">
                    @include('admin.business.accounting.scope')
                    <input class="form-control w-auto" type="date" name="journal_date" aria-label="Adjustment date" required>
                    <input class="form-control w-auto" name="reason" aria-label="Adjustment reason" placeholder="Reason" required maxlength="400">
                    <button class="btn btn-outline-primary">Post cash difference</button>
                </form>
            @endif
        </li>
    @empty<li class="list-group-item">No unadjusted differences in captured shifts.</li>@endforelse</ul>
</section>
