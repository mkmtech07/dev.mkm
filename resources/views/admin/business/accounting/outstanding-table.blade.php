@php($money = \App\Services\Billing\BillingAmounts::format(...))
<section class="{{ $print ? '' : 'card content-card mb-3' }}">
    <div class="card-header"><h2 class="h6 mb-0">Outstanding invoices and current aging</h2></div>
    <p class="small text-secondary mx-3 mt-2">Current source balances for invoices in the selected date range.
        {{ $report === 'suppliers' ? 'Age is measured from the supplier invoice date.' : 'Age uses the due date where available.' }}</p>
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Invoice</th><th>Party</th><th>Due or invoice date</th><th>Age</th><th class="text-end">Outstanding (₹)</th></tr></thead>
        <tbody>@forelse($data['outstanding'] as $row)
            <tr><td>{{ $row->number }}</td><td>{{ $row->party_name ?? 'Walk-in' }} @if($row->party_id)<span class="text-secondary">#{{ $row->party_id }}</span>@endif</td>
                <td>{{ $row->due_on }}</td><td>{{ $row->aging }}</td><td class="text-end">{{ $money($row->balance_minor) }}</td></tr>
        @empty<tr><td colspan="5">No outstanding balances match these filters.</td></tr>@endforelse</tbody>
    </table></div>
    @if(!$print && $data['outstanding']->hasPages())<div class="card-footer">{{ $data['outstanding']->links() }}</div>@endif
</section>
