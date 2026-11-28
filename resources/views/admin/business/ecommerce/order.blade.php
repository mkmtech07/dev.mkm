@extends('layouts.admin')
@section('page-title', 'Order '.$order->number)
@section('content')
    @include('admin.business.billing.errors')
    @php($pack = $order->status === 'confirmed' && $order->fulfillment_status === 'pending')
    @php($ready = $order->status === 'confirmed' && $order->fulfillment_status === 'packed')
    @php($delivered = $order->fulfillment_status === 'delivered')
    <div class="d-flex gap-2 flex-wrap mb-3">
        <a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.index', $tenant) }}">E-commerce</a>
        <a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.packing', [$tenant, $order->id]) }}">Packing slip</a>
        @if($invoice)
            <a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.invoice', [$tenant, $order->id]) }}">Invoice {{ $invoice->number }} PDF</a>
        @endif
    </div>
    <div class="row g-3 mb-3">
        <section class="col-lg-6"><div class="card content-card p-3 h-100">
            <h2 class="h5">Order status</h2>
            <dl class="row mb-0">
                <dt class="col-5">Order</dt><dd class="col-7">{{ ucfirst($order->status) }}</dd>
                <dt class="col-5">Payment</dt><dd class="col-7">{{ ucfirst(str_replace('_', ' ', $order->payment_status)) }} · {{ \App\Services\Ecommerce\Storefront::PAYMENTS[$order->payment_method] }}</dd>
                <dt class="col-5">Fulfillment</dt><dd class="col-7">{{ ucfirst($order->fulfillment_status) }} · {{ $snapshot['shipping_name'] }}</dd>
                <dt class="col-5">Invoice</dt><dd class="col-7">{{ $invoice?->number ?? 'Pending issue' }}</dd>
                @if($order->expires_at)
                    <dt class="col-5">Reservation deadline (IST)</dt><dd class="col-7">{{ \Illuminate\Support\Carbon::parse($order->expires_at)->setTimezone(\App\Services\Billing\Gst::TIMEZONE)->format('d M Y H:i') }}</dd>
                @endif
                @if($order->carrier || $order->tracking_reference)
                    <dt class="col-5">Carrier and tracking</dt><dd class="col-7">{{ $order->carrier }} {{ $order->tracking_reference }}</dd>
                @endif
            </dl>
        </div></section>
        <section class="col-lg-6"><div class="card content-card p-3 h-100">
            <h2 class="h5">Customer and delivery</h2>
            <p>{{ $snapshot['billing']['name'] }} · {{ $snapshot['email'] }} · {{ $snapshot['billing']['phone'] }}</p>
            <p class="mb-1">Billing · {{ \App\Services\Ecommerce\CheckoutPricing::address($snapshot['billing']) }}</p>
            <p class="mb-0">Delivery · {{ $snapshot['document']['recipient']['delivery_address'] }}</p>
        </div></section>
    </div>
    <div class="card content-card table-responsive mb-3"><table class="table mb-0">
        <thead><tr><th>Line</th><th>Quantity</th><th>Discount</th><th>Total</th></tr></thead>
        <tbody>
        @foreach($snapshot['lines'] as $line)
            <tr><td>{{ $line['name'] }}</td><td>{{ \App\Services\Billing\BillingAmounts::format($line['quantity_milli'], 3) }}</td>
                <td>₹{{ \App\Services\Billing\BillingAmounts::format($line['discount_minor']) }}</td><td>₹{{ \App\Services\Billing\BillingAmounts::format($line['total_minor']) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="3">Order total</th><th>₹{{ \App\Services\Billing\BillingAmounts::format($order->total_minor) }}</th></tr></tfoot>
    </table></div>
    @php($actions = [
        'confirm' => $canFulfill && $order->status === 'placed'
            && (!isset(\App\Services\Ecommerce\ManualPaymentProvider::METHODS[$order->payment_method]) || in_array($order->payment_status, ['partial', 'paid'], true)) ? 'Confirm order' : null,
        'pack' => $canFulfill && $pack ? 'Mark packed' : null,
        'dispatch' => $canFulfill && $ready && $snapshot['shipping_kind'] !== 'pickup' ? 'Issue invoice and dispatch' : null,
        'handover' => $canFulfill && $ready && $snapshot['shipping_kind'] === 'pickup' ? 'Issue invoice and hand over' : null,
        'deliver' => $canFulfill && $order->fulfillment_status === 'shipped' ? 'Mark delivered' : null,
        'collect' => $canCollect && $delivered && in_array($order->payment_status, ['pending', 'partial'], true) ? 'Record remaining cash received' : null,
        'complete' => $canFulfill && $delivered && $order->payment_status === 'paid' && $order->status === 'confirmed' ? 'Complete order' : null,
        'cancel' => $canFulfill && !$order->invoice_id && in_array($order->status, ['placed', 'confirmed'], true) ? 'Cancel order' : null,
    ])
    @foreach(array_filter($actions) as $action => $label)
        <form method="POST" class="card content-card p-3 mb-3" action="{{ route('admin.business.ecommerce.transition', [$tenant, $order->id, $action]) }}">
            @csrf
            <div class="row g-2 align-items-end">
                @if($action === 'dispatch')
                    <label class="col-sm-3">Carrier<input maxlength="120" class="form-control" name="carrier"></label>
                    <label class="col-sm-3">Tracking reference<input maxlength="120" class="form-control" name="tracking_reference"></label>
                @endif
                <label class="col-sm">Internal {{ $action === 'cancel' ? 'cancellation reason' : 'note' }}<input maxlength="1000" class="form-control" name="note" @required($action === 'cancel')></label>
                <div class="col-sm-auto"><button class="btn {{ $action === 'cancel' ? 'btn-outline-danger' : 'btn-primary' }}">{{ $label }}</button></div>
            </div>
        </form>
    @endforeach
    @include('admin.business.ecommerce.payment-history')
    @foreach($returns as $return)
        @php($returnQuantities = json_decode($return->quantities, true, flags: JSON_THROW_ON_ERROR))
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">Return request #{{ $return->id }} · {{ ucfirst($return->status) }}</h2>
            <p>{{ $return->reason }}</p>
            <ul>
                @foreach($snapshot['lines'] as $line)
                    @if(isset($returnQuantities[$line['item_id']]))
                        <li>{{ $line['name'] }} × {{ \App\Services\Billing\BillingAmounts::format($returnQuantities[$line['item_id']], 3) }}</li>
                    @endif
                @endforeach
            </ul>
            @if($credit = $invoice?->credits->firstWhere('id', $return->credit_id))
                <p>Credit {{ $credit->number }} · ₹{{ \App\Services\Billing\BillingAmounts::format($credit->total_minor) }}</p>
                <p>Remaining credit to refund ₹{{ \App\Services\Billing\BillingAmounts::format($credit->total_minor - $refunds->where('return_id', $return->id)->sum('amount_minor')) }}</p>
            @endif
            @php($returnActions = [
                'approve' => $canFulfill && $return->status === 'requested' ? 'Approve request' : null,
                'reject' => $canFulfill && in_array($return->status, ['requested', 'approved'], true) ? 'Reject request' : null,
                'receive' => $canFulfill && $return->status === 'approved' ? 'Record physical receipt' : null,
                'restock' => $canFulfill && !$return->inventory_return_id && in_array($return->status, ['received', 'credited', 'refunded', 'closed'], true)
                    && collect($snapshot['lines'])->contains(fn ($line) => $line['tracked'] && isset($returnQuantities[$line['item_id']])) ? 'Restock eligible goods' : null,
                'credit' => $canCollect && $return->status === 'received' ? 'Issue credit note' : null,
                'refund' => $canCollect && $return->status === 'credited' ? 'Record actual refund' : null,
            ])
            @foreach(array_filter($returnActions) as $action => $label)
                <form method="POST" class="border-top pt-3 mb-3" action="{{ route('admin.business.ecommerce.return.change', [$tenant, $order->id, $action, $return->id]) }}">
                    @csrf
                    <label class="d-block mb-2">Note for {{ strtolower($label) }}<input maxlength="500" class="form-control" name="note" required></label>
                    @if($action === 'credit' && $invoice?->document_type === 'tax_invoice')
                        <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="tax_confirmed" value="1" required> I verified GST eligibility for this credit note</label>
                    @elseif($action === 'refund')
                        <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <label class="d-block mb-2">Original payment
                            <select class="form-select" name="payment_id" required>
                                @foreach($invoice->payments->where('amount_minor', '>', 0) as $entry)
                                    @php($available = $entry->amount_minor - $refunds->where('original_payment_id', $entry->id)->sum('amount_minor'))
                                    @if($available > 0)
                                        <option value="{{ $entry->id }}">{{ \App\Models\Billing\SalesPayment::METHODS[$entry->method] }} · {{ $entry->reference ?: '#'.$entry->id }} · ₹{{ \App\Services\Billing\BillingAmounts::format($available) }} refundable</option>
                                    @endif
                                @endforeach
                            </select>
                        </label>
                        <label class="d-block mb-2">Amount refunded (INR)<input class="form-control" name="amount" inputmode="decimal" required></label>
                        <label class="d-block mb-2">Refund reference for UPI or bank<input class="form-control" name="reference" maxlength="120"></label>
                        <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> The amount shown was refunded to the customer.</label>
                    @endif
                    <button class="btn btn-outline-primary">{{ $label }}</button>
                </form>
            @endforeach
        </section>
    @endforeach
    <div class="row g-3">
        <section class="col-lg-4"><div class="card content-card p-3 h-100"><h2 class="h5">Timeline</h2><ul class="mb-0 ps-3">
            @foreach($events as $event)
                <li>{{ ucfirst(str_replace('_', ' ', $event->kind)) }} · {{ \Illuminate\Support\Carbon::parse($event->created_at)->setTimezone(\App\Services\Billing\Gst::TIMEZONE)->format('d M H:i') }} IST
                    @if($event->actor_id) · User #{{ $event->actor_id }}@endif
                    @if($event->note)<div>{{ $event->note }}</div>@endif
                </li>
            @endforeach
        </ul></div></section>
        <section class="col-lg-4"><div class="card content-card p-3 h-100"><h2 class="h5">Reservations</h2><ul class="mb-0 ps-3">
            @forelse($holds as $hold)
                <li>{{ $hold->code }} · {{ \App\Services\Billing\BillingAmounts::format($hold->quantity_milli, 3) }} · {{ ucfirst($hold->status) }}</li>
            @empty <li>No tracked lines.</li> @endforelse
        </ul></div></section>
        <section class="col-lg-4"><div class="card content-card p-3 h-100"><h2 class="h5">Billing payments</h2><ul class="mb-0 ps-3">
            @forelse($invoice?->payments ?? [] as $payment)
                <li>{{ $payment->payment_date->format('d M Y') }} · {{ ucfirst($payment->method) }} · ₹{{ \App\Services\Billing\BillingAmounts::format($payment->amount_minor) }}</li>
            @empty <li>No posted payments.</li> @endforelse
        </ul></div></section>
    </div>
@endsection
