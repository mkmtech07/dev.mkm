@extends('layouts.admin')
@section('page-title', 'Sales Invoice')
@section('content')
    @php
        $money = \App\Services\Billing\BillingAmounts::format(...);
        $today = today(\App\Services\Billing\Gst::TIMEZONE)->toDateString();
        $key = fn () => (string) \Illuminate\Support\Str::uuid();
    @endphp
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div><h2 class="h4 mb-1">{{ $invoice->number ?? 'Draft #'.$invoice->id }}</h2><div class="text-secondary">{{ $invoice->supplier['branch_name'] }} · {{ $invoice->recipient['name'] }} · {{ $invoice->invoice_date->toDateString() }}</div></div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <a class="btn btn-light" href="{{ route('admin.business.billing.invoices.index', $tenant) }}">Invoices</a>
            @if($documentAllowed)
                <a class="btn btn-outline-secondary" href="{{ route('admin.business.billing.invoices.document', [$tenant, $invoice, 'print']) }}">Print</a>
                <a class="btn btn-outline-secondary" href="{{ route('admin.business.billing.invoices.document', [$tenant, $invoice, 'pdf']) }}">Download PDF</a>
            @endif
            @if($posLink)<a class="btn btn-outline-primary" href="{{ route('admin.business.pos.transactions.show', [$tenant, $posId]) }}">POS transaction</a>@endif
            @if($sourceOrderId)<a class="btn btn-outline-primary" href="{{ route('admin.business.ecommerce.order', [$tenant, $sourceOrderId]) }}">Source online order</a>@endif
            @if($sourceQuoteId)<a class="btn btn-outline-primary" href="{{ route('admin.business.quotations.show', [$tenant, $sourceQuoteId]) }}">Source quotation {{ $invoice->quotation_terms['number'] }}</a>@endif
            @if($invoice->status === 'draft' && $abilities['write_invoice'] && !($invoice->quotation_terms['withdrawn'] ?? false))
                @unless($invoice->quotation_terms)<a class="btn btn-outline-primary" href="{{ route('admin.business.billing.invoices.edit', [$tenant, $invoice]) }}">Edit draft</a>@endunless
                <form class="d-flex gap-2 align-items-end" method="POST" action="{{ route('admin.business.billing.invoices.issue', [$tenant, $invoice]) }}" onsubmit="return confirm('Issue this invoice and lock its details?');">
                    @csrf
                    @if($issueWithStock)
                        <div>@include('admin.business.inventory.select', ['field' => 'warehouse_id', 'label' => 'Stock warehouse',
                            'options' => $stockWarehouses->pluck('name', 'id'), 'default' => $stockWarehouses->firstWhere('is_default', true)?->id])</div>
                    @endif
                    <button class="btn btn-primary">Issue invoice</button>
                </form>
            @endif
        </div>
    </div>
    @if($invoice->quotation_terms)
        <div class="alert alert-info">
            From quotation {{ $invoice->quotation_terms['number'] }}.
            @if($invoice->quotation_terms['withdrawn'] ?? false) This invoice draft was withdrawn when its quotation was revised.
            @elseif($invoice->status === 'draft') Review the agreed terms and issue the invoice when ready. Changes require a quotation revision. @endif
        </div>
    @endif
    @include('admin.business.billing.errors')
    <section class="card content-card mb-4">
        <div class="card-header"><h3 class="h6 mb-0">Invoice lines</h3></div>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Item</th><th>Quantity</th><th>Unit price</th><th>Discount</th><th>Value before GST</th><th>GST</th><th class="text-end">Total</th></tr></thead>
            <tbody>@foreach($invoice->lines as $line)
                <tr><td>{{ $line->item_snapshot['name'] }}<div class="small text-secondary">{{ $line->item_snapshot['hsn_sac'] ?: $line->item_snapshot['code'] }}</div></td>
                    <td>{{ $money($line->quantity_milli, 3) }} {{ $line->item_snapshot['unit'] }}</td><td>{{ $money($line->unit_price_minor) }}</td><td>{{ $money($line->discount_minor) }}</td>
                    <td>{{ $money($line->taxable_minor) }}</td>
                    <td>@if($line->tax_bps){{ $money($line->tax_bps) }}% · {{ $money($line->cgst_minor + $line->sgst_minor + $line->utgst_minor + $line->igst_minor) }}@else{{ \App\Services\Billing\BillingAmounts::TAX_CLASSES[$line->tax_class] }}@endif</td>
                    <td class="text-end">{{ $money($line->total_minor) }}</td>
                </tr>
            @endforeach</tbody>
        </table></div>
        <div class="card-footer d-flex flex-wrap gap-3">
            <span>Grand total <strong>₹{{ $money($invoice->total_minor) }}</strong></span>
            @if($invoice->status === 'issued')
                <span>Paid <strong>₹{{ $money($invoice->paid_minor) }}</strong></span>
                <span>Credited <strong>₹{{ $money($invoice->credited_minor) }}</strong></span>
                <span>Outstanding <strong>₹{{ $money($invoice->balance_minor) }}</strong></span>
                <span class="badge text-bg-light">{{ ['unpaid' => 'Unpaid', 'partial' => 'Partially paid', 'paid' => 'Paid / settled'][$invoice->payment_status] }}</span>
            @endif
        </div>
    </section>
    @if($invoice->status === 'issued')
        <div class="row g-4">
            <div class="col-xl-6">
                <section class="card content-card">
                    <div class="card-header"><h3 class="h6 mb-0">Payments</h3></div>
                    <div class="card-body">
                        @forelse($invoice->payments as $payment)
                            <div class="py-2 border-bottom">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <span>{{ $payment->payment_date->toDateString() }} · {{ \App\Models\Billing\SalesPayment::METHODS[$payment->method] }} @if($payment->reverses_id) · Reversal @elseif($payment->amount_minor < 0) · Refund @endif</span>
                                    <strong>₹{{ $money($payment->amount_minor) }}</strong>
                                </div>
                                @if($documentAllowed)
                                    <a href="{{ route('admin.business.billing.payments.document', [$tenant, $payment, 'print']) }}">Print receipt</a>
                                    <a class="ms-2" href="{{ route('admin.business.billing.payments.document', [$tenant, $payment, 'pdf']) }}">PDF</a>
                                @endif
                                @if($abilities['reverse'] && !$payment->reverses_id && !$payment->reversal)
                                    <details class="mt-2"><summary>Record reversal</summary>
                                        <form class="d-flex flex-wrap gap-2 my-2" method="POST" action="{{ route('admin.business.billing.payments.reverse', [$tenant, $invoice, $payment]) }}">
                                            @csrf<input type="hidden" name="request_key" value="{{ $key() }}">
                                            <input class="form-control" aria-label="Reversal date" type="date" name="payment_date" value="{{ $today }}" required>
                                            <input class="form-control" aria-label="Reversal reason" name="notes" maxlength="1000" placeholder="Reason" required>
                                            <button class="btn btn-sm btn-outline-danger">Record reversal</button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        @empty
                            <p class="text-secondary mb-0">No payments recorded.</p>
                        @endforelse
                        @if($abilities['payments'] && $invoice->balance_minor > 0)
                            <form class="mt-4" method="POST" action="{{ route('admin.business.billing.payments.store', [$tenant, $invoice]) }}">
                                @csrf
                                <input type="hidden" name="request_key" value="{{ $key() }}">
                                <div class="row g-2">
                                    <div class="col-sm-6"><label class="form-label" for="amount">Amount (INR)</label><input class="form-control" id="amount" name="amount" inputmode="decimal" required></div>
                                    <div class="col-sm-6"><label class="form-label" for="method">Method</label><select class="form-select" id="method" name="method">@foreach(\App\Models\Billing\SalesPayment::METHODS as $method => $label)<option value="{{ $method }}">{{ $label }}</option>@endforeach</select></div>
                                    <div class="col-sm-6"><label class="form-label" for="payment_date">Payment date</label><input class="form-control" id="payment_date" type="date" name="payment_date" value="{{ $today }}" required></div>
                                    <div class="col-sm-6"><label class="form-label" for="reference">Transaction reference</label><input class="form-control" id="reference" name="reference" maxlength="120"></div>
                                    <div class="col-12"><label class="form-label" for="payment_notes">Notes</label><textarea class="form-control" id="payment_notes" name="notes" rows="2" maxlength="1000"></textarea></div>
                                </div>
                                <button class="btn btn-primary mt-2">Record payment</button>
                            </form>
                        @endif
                    </div>
                </section>
            </div>
            @if($canReadCredits)
                <div class="col-xl-6">
                    <section class="card content-card">
                        <div class="card-header"><h3 class="h6 mb-0">Credit notes</h3></div>
                        <div class="card-body">
                            @forelse($invoice->credits as $credit)
                                <div class="d-flex justify-content-between flex-wrap border-bottom py-2 gap-2">
                                    <span>{{ $credit->number }} · ₹{{ $money($credit->total_minor) }}</span>
                                    <div><a href="{{ route('admin.business.billing.credits.document', [$tenant, $credit, 'print']) }}">Print</a><a class="ms-2" href="{{ route('admin.business.billing.credits.document', [$tenant, $credit, 'pdf']) }}">PDF</a></div>
                                </div>
                            @empty
                                <p class="text-secondary mb-0">No credit notes issued.</p>
                            @endforelse
                            @if($abilities['credits'] && $invoice->balance_minor > 0)
                                @php($credited = $invoice->credits->flatMap->lines->groupBy('invoice_line_id'))
                                <form class="mt-4" method="POST" action="{{ route('admin.business.billing.credits.store', [$tenant, $invoice]) }}">
                                    @csrf<input type="hidden" name="request_key" value="{{ $key() }}">
                                    <p class="form-text">Credit quantities reduce the unpaid balance. This records no cash refund.</p>
                                    @foreach($invoice->lines as $line)
                                        @php($remaining = $line->quantity_milli - $credited->get($line->id, collect())->sum('quantity_milli'))
                                        @if($remaining > 0)
                                            <div class="mb-2"><label class="form-label" for="credit-{{ $line->id }}">{{ $line->item_snapshot['name'] }} ({{ $money($remaining, 3) }} {{ $line->item_snapshot['unit'] }} available)</label><input class="form-control" id="credit-{{ $line->id }}" name="quantities[{{ $line->id }}]" type="number" step="0.001" min="0" max="{{ $money($remaining, 3) }}"></div>
                                        @endif
                                    @endforeach
                                    <div class="mb-2"><label class="form-label" for="credit_date">Credit date</label><input class="form-control" type="date" id="credit_date" name="credit_date" value="{{ $today }}" required></div>
                                    <div class="mb-2"><label class="form-label" for="reason">Reason</label><textarea class="form-control" id="reason" name="reason" maxlength="500" rows="2" required></textarea></div>
                                    @if($invoice->document_type === 'tax_invoice')
                                        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="tax_confirmed" name="tax_confirmed" value="1" required><label class="form-check-label" for="tax_confirmed">I verified GST credit eligibility, including the filing deadline and the recipient’s tax treatment.</label></div>
                                    @endif
                                    <button class="btn btn-outline-primary">Issue credit note</button>
                                </form>
                            @endif
                        </div>
                    </section>
                </div>
            @endif
        </div>
    @endif
    @if($restockLines->isNotEmpty() || $salesReturns->isNotEmpty())
        <section class="card content-card mt-4">
            <h2 class="h6 card-header">Physical sales returns</h2>
            @if($salesReturns->isNotEmpty())
                <ul class="list-group list-group-flush">
                    @foreach($salesReturns as $return)
                        <li class="list-group-item">{{ $return->number }} · {{ $return->created_at }} · {{ $return->notes }}</li>
                    @endforeach
                </ul>
            @endif
            @if($restockLines->isNotEmpty() && $stockWarehouses->isNotEmpty())
                <form class="card-body row g-3" method="POST" action="{{ route('admin.business.inventory.sales-returns.store', [$tenant, $invoice]) }}">
                    @csrf
                    @include('admin.business.inventory.request-key')
                    <div class="col-md-6">@include('admin.business.inventory.select', ['field' => 'warehouse_id', 'label' => 'Restock warehouse',
                        'options' => $stockWarehouses->pluck('name', 'id')])</div>
                    <div class="col-12">@include('admin.business.inventory.line-editor', ['lineType' => 'quantity',
                        'lineOptions' => $restockLines->map(fn ($line) => $line['name'].' · '.$money($line['remaining'], 3).' '.$line['unit'].' remaining')])</div>
                    <label class="col-12"><span class="form-label d-block">Return reason</span><textarea class="form-control" name="notes" maxlength="1000" required>{{ old('notes') }}</textarea></label>
                    <div class="col-12"><button class="btn btn-primary">Post stock return</button></div>
                </form>
            @endif
        </section>
    @endif
@endsection
