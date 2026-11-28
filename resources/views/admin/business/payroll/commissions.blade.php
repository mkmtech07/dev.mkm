@extends('layouts.admin')
@section('title', 'Commission Review')
@section('page-title', 'Commission Review')
@section('content')
@include('admin.business.billing.errors')
<p>Review issued invoices attributed to a won opportunity through a linked quotation. Net sales exclude tax and applicable credit notes.</p>
@forelse($sources as $source)
    <div class="card content-card p-3 mb-3">
        <h2 class="h5">{{ $source->invoice_number }} · {{ $source->employee_name }}</h2>
        <p class="mb-2">Opportunity {{ $source->opportunity }} · Quotation #{{ $source->quotation_id }} · Invoice date {{ $source->invoice_date }}</p>
        <p class="mb-2">Estimated opportunity ₹{{ number_format($source->estimated_minor / 100, 2) }} · Issued sales ₹{{ number_format($source->invoice_minor / 100, 2) }}
            · {{ $source->credit_count }} credit note(s) ₹{{ number_format($source->credits_minor / 100, 2) }} · Net sales ₹{{ number_format($source->net_minor / 100, 2) }}</p>
        @if($creditNotes->has($source->invoice_id))
            <details class="mb-2"><summary>Review applicable credit notes</summary>
                <ul>@foreach($creditNotes[$source->invoice_id] as $note)
                    <li>{{ $note->number }} · {{ $note->credit_date }} · ₹{{ number_format($note->taxable_minor / 100, 2) }}</li>
                @endforeach</ul>
            </details>
        @endif
        @if($source->approved_id)
            <p class="mb-0">Reviewed claim #{{ $source->approved_id }}</p>
        @elseif($source->net_minor > 0 && $runs->isNotEmpty())
            <form class="row g-2" method="post" action="{{ route('admin.business.payroll.commissions.decide', [$tenant, $runs->first()->id]) }}">
                @include('admin.business.payroll.scope')
                <input type="hidden" name="invoice_id" value="{{ $source->invoice_id }}">
                <label class="col-md-3">Reviewed commission in paise <input name="amount_minor" type="number" min="1" max="{{ $source->net_minor }}" class="form-control" required></label>
                <label class="col-md-5">Approval reason <input name="reason" class="form-control" maxlength="500" required></label>
                <div class="col-md-4 align-self-end">
                    @foreach($runs as $run)<button class="btn btn-outline-primary mb-1" formaction="{{ route('admin.business.payroll.commissions.decide', [$tenant, $run->id]) }}">Approve for {{ substr($run->period, 0, 7) }}</button>@endforeach
                </div>
            </form>
        @endif
    </div>
@empty
    <p>No issued sales with eligible salesperson attribution.</p>
@endforelse
{{ $sources->withQueryString()->links() }}
@if($claims->isNotEmpty())
    <h2 class="h5">Open-run approvals</h2>
    @foreach($claims as $claim)
        <form class="card content-card p-3 mb-2" method="post" action="{{ route('admin.business.payroll.commissions.decide', [$tenant, $claim->run_id, $claim->id]) }}">
            @include('admin.business.payroll.scope')
            <p class="mb-2">Claim #{{ $claim->id }} · Invoice #{{ $claim->invoice_id }} · ₹{{ number_format($claim->amount_minor / 100, 2) }}</p>
            <label>Withdrawal reason <input name="reason" class="form-control" maxlength="500" required></label>
            <button class="btn btn-outline-danger align-self-start mt-2">Withdraw claim</button>
        </form>
    @endforeach
    {{ $claims->withQueryString()->links() }}
@endif
@endsection
