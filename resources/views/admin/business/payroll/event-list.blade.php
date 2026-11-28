<div class="table-responsive"><table class="table table-sm">
    <thead><tr><th>Date</th><th>Movement</th><th>Reference</th><th>Method</th><th>Amount</th>@if($canCorrect ?? false)<th>Correction</th>@endif</tr></thead>
    <tbody>@forelse($events as $event)
        <tr><td>{{ $event->event_on }}</td><td>{{ ucfirst(str_replace('_', ' ', $event->kind)) }}</td><td>{{ $event->reference }}</td>
            <td>{{ $event->method }} @if(($event->method ?? null) && !($personal ?? false) && $event->account_id) · Account #{{ $event->account_id }}@endif</td>
            <td>₹{{ number_format($event->amount_minor / 100, 2) }}</td>
            @if($canCorrect ?? false)<td>
                @if(in_array($event->kind, ['salary_payment', 'liability_payment', 'disbursement', 'repayment'], true) && !in_array($event->id, $events->pluck('reverses_id')->all(), true))
                    <details><summary>Reverse recorded movement</summary>
                        <form method="post" action="{{ route('admin.business.payroll.event.reverse', [$tenant, $event->id]) }}">
                            @include('admin.business.payroll.scope')
                            <div class="row g-2">@include('admin.business.payroll.money-fields', ['money' => false])</div>
                            <button class="btn btn-sm btn-outline-danger mt-2">Record reversal</button>
                        </form>
                    </details>
                @endif
            </td>@endif
        </tr>
    @empty<tr><td colspan="{{ ($canCorrect ?? false) ? 6 : 5 }}">No recorded movements.</td></tr>@endforelse</tbody>
</table></div>
{{ $events->links() }}
