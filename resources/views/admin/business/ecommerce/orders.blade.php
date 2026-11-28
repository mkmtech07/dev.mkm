@extends('layouts.admin')
@section('page-title', 'E-commerce')
@section('content')
    @include('admin.business.billing.errors')
    <div class="d-flex flex-wrap gap-2 mb-4">
        @if($canConfigure)
            <a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.customer-links', $tenant) }}">Customer links</a>
            <a class="btn btn-primary" href="{{ route('admin.business.ecommerce.settings', $tenant) }}">Store settings</a>
            @if($store)
                @foreach(['categories' => 'Categories', 'brands' => 'Brands', 'groups' => 'Variant groups'] as $kind => $label)
                    <a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.directory', [$tenant, $kind]) }}">{{ $label }}</a>
                @endforeach
                @foreach(['shipping_methods' => 'Shipping', 'coupons' => 'Coupons'] as $kind => $label)
                    <a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.options', [$tenant, $kind]) }}">{{ $label }}</a>
                @endforeach
            @endif
        @endif
        @if($canCatalog)<a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.products', $tenant) }}">Online products</a>@endif
        @if($store?->published && $enabled)<a class="btn btn-outline-secondary" href="{{ route('shop.home', $store->slug) }}">View storefront</a>@endif
        <a class="btn btn-outline-secondary" href="{{ route('admin.business.ecommerce.export', [$tenant, ...request()->only(['search','from','to','status','payment_method','branch_id','warehouse_id','item_id','customer_id'])]) }}">Export orders CSV</a>
    </div>
    @unless($enabled)
        <div class="alert alert-info">E-commerce access has ended. Authorized users can still process and reconcile existing orders.</div>
    @endunless
    <div class="row g-3 mb-4">
        @php($money = fn ($amount) => '₹'.\App\Services\Billing\BillingAmounts::format((int) $amount))
        @foreach([
            'Orders' => $summary->order_count, 'Order value' => $money($summary->order_value),
            'Invoiced value after credits (incl. tax)' => $money($summary->invoiced),
            'Invoiced sales before GST, net of credits' => $money($summary->sales_value),
            'Order shipping charges (incl. tax)' => $money($summary->shipping_value),
            'Average order value' => $money($summary->order_count ? intdiv($summary->order_value, $summary->order_count) : 0),
            'Awaiting confirmation' => $summary->unconfirmed, 'Awaiting collection' => $summary->awaiting_payment,
            'Paid' => $summary->paid, 'Packed' => $summary->packed, 'Completed' => $summary->completed,
            'Cancelled' => $summary->cancelled, 'Active reservation lines' => $summary->active_count,
            'Return requests' => $summary->return_count, 'Refunds recorded' => $money($summary->refund_minor),
        ] as $label => $value)
            <div class="col-6 col-lg-3"><div class="card content-card h-100 p-3">
                <span class="small text-secondary">{{ $label }}</span><strong class="fs-5">{{ $value }}</strong>
            </div></div>
        @endforeach
    </div>
    <h2 class="h5">Orders</h2>
    <form method="GET" class="row g-2 align-items-end mb-3">
        <label class="col-sm-3">Order reference<input name="search" class="form-control" value="{{ request('search') }}"></label>
        @foreach(['from' => 'From (IST)', 'to' => 'Through (IST)'] as $field => $label)
            <label class="col-sm-2">{{ $label }}<input type="date" name="{{ $field }}" class="form-control" value="{{ request($field) }}"></label>
        @endforeach
        <label class="col-sm-2">Status<select name="status" class="form-select"><option value="">All</option>
            @foreach(['placed', 'confirmed', 'completed', 'cancelled', 'expired'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select></label>
        <label class="col-sm-3">Payment method<select name="payment_method" class="form-select"><option value="">All</option>
            @foreach(\App\Services\Ecommerce\Storefront::PAYMENTS as $key => $label)
                <option value="{{ $key }}" @selected(request('payment_method') === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
        @foreach(['branch_id' => 'Branch ID', 'warehouse_id' => 'Warehouse ID', 'customer_id' => 'Customer ID', 'item_id' => 'Billing item ID'] as $field => $label)
            <label class="col-sm-2">{{ $label }}<input min="1" type="number" name="{{ $field }}" class="form-control" value="{{ request($field) }}"></label>
        @endforeach
        <div class="col-auto"><button class="btn btn-outline-primary">Filter orders</button></div>
    </form>
    <div class="card content-card table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Order</th><th>Placed (IST)</th><th>Order status</th><th>Payment</th><th>Fulfillment</th><th>Order value</th></tr></thead>
        <tbody>
        @forelse($orders as $order)
            <tr><td><a href="{{ route('admin.business.ecommerce.order', [$tenant, $order->id]) }}">{{ $order->number }}</a></td>
                <td>{{ \Illuminate\Support\Carbon::parse($order->created_at)->setTimezone(\App\Services\Billing\Gst::TIMEZONE)->format('d M Y H:i') }}</td>
                <td>{{ ucfirst($order->status) }}</td><td>{{ ucfirst($order->payment_status) }}</td>
                <td>{{ ucfirst($order->fulfillment_status) }}</td><td>{{ $money($order->total_minor) }}</td></tr>
        @empty
            <tr><td colspan="6">No online orders match these filters.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-3">{{ $orders->links() }}</div>
    @if($payments->isNotEmpty())
        <h2 class="h5 mt-4">Orders by selected payment method</h2>
        <div class="card content-card table-responsive"><table class="table mb-0">
            <thead><tr><th>Method</th><th>Payment status</th><th>Orders</th><th>Order value</th><th>Net collected on invoices</th><th>Advance balance</th></tr></thead>
            <tbody>
                @foreach($payments as $payment)
                    <tr><td>{{ \App\Services\Ecommerce\Storefront::PAYMENTS[$payment->payment_method] }}</td>
                        <td>{{ ucfirst(str_replace('_', ' ', $payment->payment_status)) }}</td><td>{{ $payment->order_count }}</td>
                        <td>{{ $money($payment->order_value) }}</td><td>{{ $money($payment->net_collected) }}</td><td>{{ $money($payment->advance_balance) }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
    @include('admin.business.ecommerce.reconciliation')
    @if($couponUsage->isNotEmpty())
        <h2 class="h5 mt-4">Coupon redemptions</h2>
        <ul class="list-group">
            @foreach($couponUsage as $coupon)
                <li class="list-group-item d-flex justify-content-between">{{ $coupon->code }} <span>{{ $coupon->redemptions }}</span></li>
            @endforeach
        </ul>
    @endif
    @if($products->isNotEmpty())
        <h2 class="h5 mt-4">Top invoiced products by quantity</h2>
        <div class="card content-card table-responsive"><table class="table mb-0">
            <thead><tr><th>Product</th><th>Invoiced quantity</th><th>Credited quantity</th><th>Net sales before GST</th></tr></thead>
            <tbody>@foreach($products as $item)
                <tr><td>{{ $item->name }} ({{ $item->code }})</td><td>{{ \App\Services\Billing\BillingAmounts::format($item->quantity_milli, 3) }}</td>
                    <td>{{ \App\Services\Billing\BillingAmounts::format($item->credited_milli, 3) }}</td><td>{{ $money($item->sales_minor) }}</td></tr>
            @endforeach</tbody>
        </table></div>
    @endif
@endsection
