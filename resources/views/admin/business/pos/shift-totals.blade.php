@php($money = \App\Services\Billing\BillingAmounts::format(...))
<dl class="row mb-0">
    @foreach(['Opening cash' => $shift->opening_minor, 'Cash sales' => $drawer['sale'], 'Cash refunds' => $drawer['refund'],
        'Cash in' => $drawer['cash_in'], 'Cash out' => $drawer['cash_out'], 'Expected cash' => $drawer['expected']] as $label => $amount)
        <dt class="col-7">{{ $label }}</dt><dd class="col-5 text-end">₹{{ $money((int) $amount) }}</dd>
    @endforeach
    @if($shift->closed_at)
        <dt class="col-7">Counted cash</dt><dd class="col-5 text-end">₹{{ $money($shift->counted_minor) }}</dd>
        <dt class="col-7">Difference</dt><dd class="col-5 text-end">₹{{ $money($shift->difference_minor) }}</dd>
        <dt class="col-7">Closed by</dt><dd class="col-5 text-end">{{ $shift->closer_name }}</dd>
        <dt class="col-7">Closing notes</dt><dd class="col-5 text-end">{{ $shift->closing_notes ?: '—' }}</dd>
    @endif
</dl>
