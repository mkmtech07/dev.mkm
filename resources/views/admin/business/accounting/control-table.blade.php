@php($money = \App\Services\Billing\BillingAmounts::format(...))
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Control</th><th class="text-end">Source records (₹)</th>@unless($preview)<th class="text-end">Posted ledger (₹)</th><th class="text-end">Difference (₹)</th>@endunless</tr></thead>
    <tbody>@foreach($comparisons as $label => [$source, $book])
        <tr><th>{{ $label }}</th><td class="text-end">{{ $money($source) }}</td>
            @unless($preview)<td class="text-end">{{ $money($book) }}</td><td class="text-end {{ $source !== $book ? 'text-danger' : '' }}">{{ $money($source - $book) }}</td>@endunless
        </tr>
    @endforeach</tbody>
</table></div>
