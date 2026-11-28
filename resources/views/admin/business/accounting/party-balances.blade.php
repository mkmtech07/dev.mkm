@if(isset($data['party_balances']))
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <div class="{{ $print ? '' : 'card content-card mb-3' }}"><div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th>Party balance account</th><th class="text-end">Opening (debit less credit)</th><th class="text-end">Closing (debit less credit)</th></tr></thead>
            <tbody>@forelse($data['party_balances'] as $balance)
                <tr><td>{{ $balance->name }}</td><td class="text-end">{{ $money((int) $balance->opening) }}</td><td class="text-end">{{ $money((int) $balance->closing) }}</td></tr>
            @empty<tr><td colspan="3">No posted balances for this party and scope.</td></tr>@endforelse</tbody>
        </table>
    </div></div>
@endif
