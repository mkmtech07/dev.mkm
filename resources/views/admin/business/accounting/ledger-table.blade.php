@php($money = \App\Services\Billing\BillingAmounts::format(...))
<div class="{{ $print ? '' : 'card content-card mb-3' }}"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Date and journal</th><th>Account</th><th>Narration and source</th><th class="text-end">Debit (₹)</th><th class="text-end">Credit (₹)</th><th class="text-end">Running (₹)</th>
        @unless($print)<th>Reconciliation</th>@endunless</tr></thead>
    <tbody>@forelse($data['rows'] as $row)
        <tr><td>{{ $row->journal_date }}<div class="small">
            @if($print){{ $row->number }}@else<a href="{{ route('admin.business.accounting.journal', [$tenant, $row->journal_id]) }}">{{ $row->number }}</a>@endif</div></td>
            <td>{{ $row->code }} · {{ $row->name }}</td>
            <td>{{ $row->narration }}<div class="small text-secondary">
                @if($row->source_type){{ str_replace('_',' ',$row->source_type) }} #{{ $row->source_id }} @endif
                @if($row->customer_id) · Customer #{{ $row->customer_id }} @endif @if($row->supplier_id) · Supplier #{{ $row->supplier_id }} @endif
            </div></td>
            <td class="text-end">{{ $row->amount_minor > 0 ? $money($row->amount_minor) : '—' }}</td>
            <td class="text-end">{{ $row->amount_minor < 0 ? $money(-$row->amount_minor) : '—' }}</td>
            <td class="text-end">{{ $money($row->running) }}</td>
            @unless($print)<td>
                @if($row->cleared_on){{ $row->cleared_on }}<div class="small text-secondary">{{ $row->cleared_reference }}</div>
                @elseif(in_array($row->subtype, \App\Services\Accounting\Journals::LIQUID, true))
                    @if($row->branch_id === $context->branch?->id)
                        <details><summary>Record clearance</summary><form method="POST" action="{{ route('admin.business.accounting.reconcile', [$tenant, $row->id]) }}">
                            @include('admin.business.accounting.scope')
                            <label class="small">Date<input type="date" class="form-control form-control-sm" name="cleared_on" required></label>
                            <label class="small">Statement reference<input class="form-control form-control-sm" name="reference" maxlength="160" required></label>
                            <button class="btn btn-sm btn-outline-primary mt-1">Record</button>
                        </form></details>
                    @else <span class="text-secondary small">Match in the entry’s scope</span> @endif
                @else — @endif
            </td>@endunless
        </tr>
    @empty<tr><td colspan="{{ $print ? 6 : 7 }}">No posted lines match the current scope.</td></tr>@endforelse</tbody>
</table></div>
@if(!$print && $data['rows']->hasPages())<div class="card-footer">{{ $data['rows']->links() }}</div>@endif
</div>
