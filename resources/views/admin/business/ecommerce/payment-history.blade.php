@if($manualPayments->isNotEmpty() || $refunds->isNotEmpty())
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">Payment reviews and refunds</h2>
        @foreach($manualPayments as $entry)
            <div class="border-top py-3">
                <p>{{ \App\Services\Ecommerce\Storefront::PAYMENTS[$entry->method] }} · {{ $entry->reference }} · {{ ucfirst($entry->status) }}
                    · Submitted ₹{{ \App\Services\Billing\BillingAmounts::format($entry->submitted_minor) }}</p>
                @if($entry->receipt_date)
                    <p>Operator-confirmed ₹{{ \App\Services\Billing\BillingAmounts::format($entry->confirmed_minor) }} received on {{ $entry->receipt_date }}.
                        {{ $entry->ledger_payment_id ? 'Applied to the invoice.' : 'Unapplied advance.' }}</p>
                @endif
                @if($entry->reviewed_at)
                    <p class="small text-secondary">Reviewed at {{ $entry->reviewed_at }} by user #{{ $entry->reviewed_by }} · {{ $entry->review_note }}</p>
                @endif
                @if($canCollect && $entry->evidence_path)
                    <p><a href="{{ route('admin.business.ecommerce.payment.evidence', [$tenant, $order->id, $entry->id]) }}">Download private evidence</a></p>
                @endif
                @if($canCollect && $entry->status === 'pending')
                    <div class="row g-3">
                        @foreach(['confirm' => 'Confirm payment', 'reject' => 'Reject submission'] as $decision => $label)
                            <form class="col-lg-6" method="POST" action="{{ route('admin.business.ecommerce.payment.review', [$tenant, $order->id, $entry->id, $decision]) }}">
                                @csrf
                                @if($decision === 'confirm')
                                    <label class="d-block mb-2">Amount received (INR)<input class="form-control" name="amount" inputmode="decimal" value="{{ \App\Services\Billing\BillingAmounts::format($entry->submitted_minor) }}" required></label>
                                    <label class="d-block mb-2">Actual receipt date<input class="form-control" type="date" name="receipt_date" value="{{ today(\App\Services\Billing\Gst::TIMEZONE)->toDateString() }}"></label>
                                    <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> I confirmed the funds were received. This records an operator confirmation.</label>
                                @endif
                                <label class="d-block mb-2">Review note<input class="form-control" name="note" maxlength="500" required></label>
                                <button class="btn btn-outline-primary">{{ $label }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif
                @php($available = $entry->confirmed_minor - $refunds->where('submission_id', $entry->id)->sum('amount_minor'))
                @if($canCollect && !$order->invoice_id && $available > 0 && in_array($order->status, ['cancelled', 'expired'], true))
                    <form method="POST" action="{{ route('admin.business.ecommerce.payment.refund', [$tenant, $order->id, $entry->id]) }}">
                        @csrf
                        <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <p>Unrefunded advance ₹{{ \App\Services\Billing\BillingAmounts::format($available) }}</p>
                        <label class="d-block mb-2">Amount returned (INR)<input class="form-control" name="amount" inputmode="decimal" required></label>
                        <label class="d-block mb-2">Refund reference<input class="form-control" name="reference" maxlength="120" required></label>
                        <label class="d-block mb-2">Refund note<input class="form-control" name="note" maxlength="500" required></label>
                        <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> I confirmed the actual refund was sent.</label>
                        <button class="btn btn-outline-primary">Record advance refund</button>
                    </form>
                @endif
            </div>
        @endforeach
        @if($refunds->isNotEmpty())
            <h3 class="h6">Refund history</h3>
            <ul>
                @foreach($refunds as $refund)
                    <li>{{ $refund->refund_date }} · {{ \App\Models\Billing\SalesPayment::METHODS[$refund->method] }}
                        · ₹{{ \App\Services\Billing\BillingAmounts::format($refund->amount_minor) }} · {{ $refund->reference ?? 'Cash' }}
                        · {{ $refund->return_id ? 'Return #'.$refund->return_id : 'Advance' }} · User #{{ $refund->actor_id ?? '—' }}</li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
