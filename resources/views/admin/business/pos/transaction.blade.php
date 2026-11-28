@extends('layouts.admin')
@section('page-title', 'POS transaction')
@section('content')
    @include('admin.business.billing.errors')
    @php
        $money = \App\Services\Billing\BillingAmounts::format(...);
        $methods = \App\Models\Billing\SalesPayment::METHODS;
        $eligiblePayments = $invoice->payments->filter(fn ($payment) => $payment->amount_minor > $refundedByPayment->get($payment->id, 0));
        $eligibleCredits = $invoice->credits->filter(fn ($credit) => $credit->total_minor > $refundedByCredit->get($credit->id, 0));
        $counterOptions = $counters->pluck('name', 'id');
    @endphp
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div><h2 class="h4 mb-1">{{ $invoice->number }}</h2><div class="text-secondary">{{ $transaction->sale_date }} · {{ $transaction->branch_name }} · {{ $transaction->counter_name }} · {{ $transaction->cashier_name }}</div></div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light" href="{{ route('admin.business.pos.transactions.index', $tenant) }}">Transactions</a>
            <a class="btn btn-outline-primary" href="{{ route('admin.business.pos.transactions.receipt', [$tenant, $transaction->id]) }}" target="_blank" rel="noopener">Thermal receipt</a>
            @if($canPrintInvoice)<a class="btn btn-outline-secondary" href="{{ route('admin.business.billing.invoices.document', [$tenant, $invoice, 'pdf']) }}">A4 invoice PDF</a>@endif
            <a class="btn btn-outline-secondary" href="{{ route('admin.business.billing.invoices.show', [$tenant, $invoice]) }}">Billing invoice</a>
        </div>
    </div>
    <div class="card content-card mb-3"><div class="card-body">
        <div class="d-flex flex-wrap gap-4">
            <span>Gross sale <strong>₹{{ $money($invoice->total_minor) }}</strong></span>
            <span>Credits <strong>₹{{ $money($invoice->credited_minor) }}</strong></span>
            <span>Refunded <strong>₹{{ $money($invoice->payments->where('amount_minor', '>', 0)->sum('amount_minor') - $invoice->paid_minor) }}</strong></span>
            <span>Net paid <strong>₹{{ $money($invoice->paid_minor) }}</strong></span>
            @if($canViewCustomer && $invoice->customer_id)<a href="{{ route('admin.business.customers.show', [$tenant, $invoice->customer_id]) }}">{{ $invoice->recipient['name'] }} history</a>@endif
        </div>
    </div><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Item</th><th>Quantity</th><th>Unit price</th><th>Discount</th><th>Line total</th></tr></thead>
        <tbody>@foreach($invoice->lines as $line)
            <tr><td>{{ $line->item_snapshot['name'] }}</td><td>{{ $money($line->quantity_milli, 3) }} {{ $line->item_snapshot['unit'] }}</td>
                <td>₹{{ $money($line->unit_price_minor) }}</td><td>₹{{ $money($line->discount_minor) }}</td><td>₹{{ $money($line->total_minor) }}</td></tr>
        @endforeach</tbody>
    </table></div></div>
    @if($canManage && $counters->isNotEmpty())
        <div class="row g-3 mb-3">
            <section class="col-xl-6"><form class="card content-card h-100" method="POST" action="{{ route('admin.business.pos.transactions.returns', [$tenant, $transaction->id]) }}">
                <div class="card-header"><h3 class="h6 mb-0">Record return or credit</h3></div>
                <div class="card-body">
                    @csrf<input type="hidden" name="branch_id" value="{{ $context->branch->id }}"><input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    @include('admin.business.inventory.select', ['field' => 'counter_id', 'label' => 'Processing counter', 'options' => $counterOptions, 'default' => $transaction->counter_id])
                    <label class="form-label d-block mt-2">Disposition<select class="form-select" name="disposition">
                        @foreach(['financial' => 'Financial credit', 'received' => 'Physical return, no restock', 'restock' => 'Physical return to original warehouse'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('disposition') === $value)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    @foreach($invoice->lines as $line)
                        @if(max($limits[$line->id]) > 0)
                            <label class="form-label d-block">{{ $line->item_snapshot['name'] }}
                                <span class="small text-secondary">(returnable {{ $money($limits[$line->id]['physical'], 3) }}, creditable {{ $money($limits[$line->id]['credit'], 3) }})</span>
                                <input name="quantities[{{ $line->id }}]" class="form-control" type="number" min="0" step=".001" value="{{ old('quantities.'.$line->id) }}">
                            </label>
                        @endif
                    @endforeach
                    <label class="form-label d-block">Reason<textarea class="form-control" name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></label>
                    <label class="form-check"><input class="form-check-input" name="credit" type="checkbox" value="1" @checked(old('credit'))>Issue credit alongside a physical return</label>
                    @if($invoice->document_type === 'tax_invoice')
                        <label class="form-check"><input class="form-check-input" name="tax_confirmed" type="checkbox" value="1" @checked(old('tax_confirmed'))>GST credit eligibility checked, including applicable filing and recipient tax treatment</label>
                    @endif
                </div>
                <div class="card-footer"><button class="btn btn-primary">Record return or credit</button></div>
            </form></section>
            <section class="col-xl-6"><div class="card content-card h-100"><div class="card-header"><h3 class="h6 mb-0">Record actual refund</h3></div>
                @if($eligiblePayments->isNotEmpty() && $eligibleCredits->isNotEmpty())
                    <form method="POST" action="{{ route('admin.business.pos.transactions.refunds', [$tenant, $transaction->id]) }}">
                        <div class="card-body">
                            @csrf<input type="hidden" name="branch_id" value="{{ $context->branch->id }}"><input type="hidden" name="shift_id" value="{{ $activeShift?->id }}">
                            <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                            @include('admin.business.inventory.select', ['field' => 'counter_id', 'label' => 'Processing counter', 'options' => $counterOptions, 'default' => $activeShift?->counter_id ?? $transaction->counter_id])
                            <label class="form-label d-block mt-2">Credit note<select class="form-select" name="credit_note_id" required>
                                @foreach($eligibleCredits as $credit)<option value="{{ $credit->id }}" @selected(old('credit_note_id') == $credit->id)>{{ $credit->number }} · ₹{{ $money($credit->total_minor - $refundedByCredit->get($credit->id, 0)) }} eligible</option>@endforeach
                            </select></label>
                            <label class="form-label d-block">Original payment<select class="form-select" name="payment_id" required>
                                @foreach($eligiblePayments as $payment)<option value="{{ $payment->id }}" @selected(old('payment_id') == $payment->id)>{{ $methods[$payment->method] }} #{{ $payment->id }} · ₹{{ $money($payment->amount_minor - $refundedByPayment->get($payment->id, 0)) }} eligible</option>@endforeach
                            </select></label>
                            <label class="form-label">Refund amount (₹)<input class="form-control" type="number" min=".01" step=".01" name="amount" value="{{ old('amount') }}" required></label>
                            <label class="form-label d-block">Refund reason<input class="form-control" name="reason" maxlength="500" required></label>
                            <p class="form-text">Use your active shift’s counter for cash refunds. For each payment, record the refund after returning the money through its original method.</p>
                            <label class="form-check"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required>I confirm the customer has received this refund.</label>
                        </div>
                        <div class="card-footer"><button class="btn btn-primary">Record refund</button></div>
                    </form>
                @else <p class="card-body text-secondary mb-0">An eligible original payment and credit note are required.</p> @endif
            </div></section>
        </div>
    @elseif($canManage)<p class="text-secondary">An eligible counter is required to process a return or refund in this branch.</p>@endif
    <div class="row g-3">
        <section class="col-lg-6"><div class="card content-card"><div class="card-header"><h3 class="h6 mb-0">Returns and credits</h3></div>
            <ul class="list-group list-group-flush">@forelse($returns as $entry)
                <li class="list-group-item"><strong>{{ ['financial' => 'Financial credit', 'received' => 'Physical return', 'restock' => 'Restocked return'][$entry->disposition] }}</strong>
                    @if($entry->credit_note_id) · {{ $invoice->credits->firstWhere('id', $entry->credit_note_id)->number }} @endif
                    <div class="small text-secondary">{{ $entry->reason }}</div></li>
            @empty<li class="list-group-item">No recorded returns or credits.</li>@endforelse</ul>
            @if($returns->hasPages())<div class="card-footer">{{ $returns->withQueryString()->links() }}</div>@endif
        </div></section>
        <section class="col-lg-6"><div class="card content-card"><div class="card-header"><h3 class="h6 mb-0">Actual refunds</h3></div>
            <ul class="list-group list-group-flush">@forelse($refunds as $entry)
                <li class="list-group-item"><strong>₹{{ $money($entry->amount_minor) }} · {{ $methods[$entry->method] }}</strong> · {{ $entry->refund_date }}
                    <div class="small text-secondary">{{ $entry->reason }}</div></li>
            @empty<li class="list-group-item">No recorded refunds.</li>@endforelse</ul>
            @if($refunds->hasPages())<div class="card-footer">{{ $refunds->withQueryString()->links() }}</div>@endif
        </div></section>
    </div>
@endsection
