<?php

namespace App\Services\Ecommerce;

use App\Models\Billing\SalesInvoice;
use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Models\TenantCustomer;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesAdjustments;
use App\Services\Billing\SalesInvoices;
use App\Services\BusinessDataContext;
use App\Services\CustomerRecords;
use App\Services\ModuleEntitlements;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class OnlineOrders
{
    public function __construct(private readonly Storefront $stores, private readonly StoreCarts $carts,
        private readonly CheckoutPricing $pricing, private readonly SalesInvoices $invoices, private readonly SalesAdjustments $payments,
        private readonly CustomerRecords $customers, private readonly ModuleEntitlements $modules,
        private readonly OnlinePayments $onlinePayments) {}

    public function place(Request $request, stdClass $store, array $data, string $key, string $quoteKey): array
    {
        $requestHash = hash('sha256', json_encode([$data, $quoteKey], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $store, $data, $key, $quoteKey, $requestHash): array {
            $tenant = $this->stores->tenant($store, lock: true);
            $store = $this->stores->resolve($store->slug);
            abort_unless($tenant->id === $store->tenant_id, 404);
            $identity = $this->carts->identity($request, $store);
            $cart = $this->carts->cart($request, $store, $identity);
            if ($cart) {
                $existing = $this->stores->scoped('online_orders', $store)->where('cart_id', $cart->id)->where('request_key', $key)->first();
                if ($existing) {
                    abort_unless(hash_equals($existing->request_hash, $requestHash), 409, 'This checkout key has already been used with different details.');

                    return [$existing, false];
                }
            }
            $branch = $this->stores->open($store, $tenant);
            $quote = $this->pricing->quote($store, $tenant, $branch, $cart, $data);
            abort_unless(hash_equals($quote['key'], $quoteKey), 409, 'The cart, price, tax or shipping changed. Review the updated quote.');

            $customer = $this->customer($store, $tenant, $identity, $data);
            $invoiceData = [...$quote['invoice_data'], 'customer_id' => $customer->id];
            $document = $this->invoices->calculateForBusiness($tenant, $invoiceData, $quote['document']['supplier']);
            $expires = now()->addMinutes($store->reservation_minutes);
            $number = 'WEB-'.strtoupper(bin2hex(random_bytes(10)));
            $location = ['tenant_id' => $store->tenant_id, 'branch_id' => $store->branch_id, 'warehouse_id' => $store->warehouse_id];
            $snapshot = [
                ...Arr::only($quote, ['shipping_name', 'shipping_kind', 'coupon_code', 'lines', 'totals', 'payment_instructions']),
                'billing' => $data['billing'], 'delivery' => $data['delivery'] ?? $data['billing'], 'email' => $data['email'],
                'invoice_data' => $invoiceData, 'document' => $document, 'currency' => 'INR',
            ];
            $orderId = DB::table('online_orders')->insertGetId([
                ...$location, 'cart_id' => $cart->id, 'customer_id' => $customer->id, 'identity_id' => $identity?->id,
                'coupon_id' => $quote['coupon_id'], 'number' => $number, 'request_key' => $key,
                'request_hash' => $requestHash, 'tracking_hash' => hash('sha256', $this->trackingToken($number, $key)),
                'status' => 'placed', 'payment_method' => $data['payment_method'], 'payment_status' => 'pending',
                'fulfillment_status' => 'pending', 'total_minor' => $document['total_minor'], 'shipping_minor' => $quote['shipping_minor'],
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($quote['lines'] as $line) {
                $item = ['tenant_id' => $store->tenant_id, 'order_id' => $orderId, 'item_id' => $line['item_id'], 'quantity_milli' => $line['quantity_milli']];
                DB::table('online_order_lines')->insert([...$item, 'snapshot' => json_encode($line, JSON_THROW_ON_ERROR),
                    'tracked' => $line['tracked'], 'is_shipping' => $line['is_shipping']]);
                if ($line['tracked']) {
                    DB::table('online_stock_reservations')->insert([...$item, ...$location, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $order = $this->stores->scoped('online_orders', $store)->find($orderId);
            $this->event($order, 'placed');
            $this->carts->lines($cart)->delete();
            DB::table('online_carts')->where('id', $cart->id)->update(['coupon_code' => null, 'updated_at' => now()]);

            return [$order, true];
        }, 3);
    }

    public function trackingToken(string $number, string $key): string
    {
        return hash_hmac('sha256', 'order:'.$number.':'.$key, config('app.key'));
    }

    private function customer(stdClass $store, Tenant $tenant, ?stdClass $identity, array $data): TenantCustomer
    {
        if ($identity?->customer_id) {
            $customer = $tenant->customers()->where('status', TenantCustomer::ACTIVE)->whereNull('gstin')->find($identity->customer_id);
            if (! $customer) {
                throw ValidationException::withMessages(['customer' => 'Contact the store about this customer account before ordering.']);
            }

            return $customer;
        }
        $address = $data['billing'];
        $customer = $this->customers->createNew($tenant->id, [
            'type' => 'individual', 'name' => $identity?->name ?? $address['name'], 'email' => $identity?->email ?? $data['email'],
            'mobile' => $address['phone'], 'billing_address' => CheckoutPricing::address($address),
            'shipping_address' => CheckoutPricing::address($data['delivery'] ?? $address), 'city' => $address['city'],
            'state' => Gst::STATES[$address['state']], 'country' => 'India', 'postal_code' => $address['pin'],
        ], $this->modules->forBusiness($tenant)['modules']['customers']['limit'] ?? null);
        if ($identity) {
            $this->stores->scoped('online_identities', $store)->where('id', $identity->id)->update(['customer_id' => $customer->id, 'updated_at' => now()]);
        }

        return $customer;
    }

    public function holds(stdClass $order): \Illuminate\Database\Query\Builder
    {
        return DB::table('online_stock_reservations')->where('online_stock_reservations.tenant_id', $order->tenant_id)->where('order_id', $order->id);
    }

    public function transition(BusinessDataContext $context, stdClass $order, string $action, array $data): void
    {
        $actor = $context->membership->user_id;
        $snapshot = $this->stores->decode($order->snapshot);
        $manual = isset(ManualPaymentProvider::METHODS[$order->payment_method]);
        $changes = match ($action) {
            'confirm' => $order->status === 'placed' && (! $order->expires_at || $order->expires_at > now()->toDateTimeString())
                && (! $manual || in_array($order->payment_status, ['paid', 'partial'], true))
                ? ['status' => 'confirmed', 'expires_at' => null] : null,
            'pack' => $order->status === 'confirmed' && $order->fulfillment_status === 'pending'
                ? ['fulfillment_status' => 'packed'] : null,
            'dispatch' => $order->fulfillment_status === 'packed' && $snapshot['shipping_kind'] !== 'pickup'
                ? ['fulfillment_status' => 'shipped', 'carrier' => $data['carrier'] ?? null, 'tracking_reference' => $data['tracking_reference'] ?? null] : null,
            'handover' => $order->fulfillment_status === 'packed' && $snapshot['shipping_kind'] === 'pickup'
                ? ['fulfillment_status' => 'delivered'] : null,
            'deliver' => $order->fulfillment_status === 'shipped' ? ['fulfillment_status' => 'delivered'] : null,
            'collect' => $order->fulfillment_status === 'delivered' && in_array($order->payment_status, ['pending', 'partial'], true)
                ? ['payment_status' => 'paid'] : null,
            'complete' => $order->status === 'confirmed' && $order->fulfillment_status === 'delivered' && $order->payment_status === 'paid'
                ? ['status' => 'completed'] : null,
            'cancel' => ! $order->invoice_id && in_array($order->status, ['placed', 'confirmed'], true)
                ? ['status' => 'cancelled', 'fulfillment_status' => 'cancelled',
                    'payment_status' => $this->onlinePayments->confirmed($order) > 0 ? 'refund_pending' : 'cancelled', 'expires_at' => null] : null,
            default => null,
        };
        if (! $changes || ($order->status !== 'confirmed' && in_array($action, ['dispatch', 'handover'], true))) {
            throw ValidationException::withMessages(['order' => 'This action is unavailable in the current order state.']);
        }
        if (in_array($action, ['dispatch', 'handover'], true)) {
            $invoice = $this->issue($context, $order, $snapshot)->refresh();
            $changes['invoice_id'] = $invoice->id;
            $this->update($order, ['invoice_id' => $invoice->id]);
            $changes['payment_status'] = $this->onlinePayments->applyAdvances($context, $order, $invoice);
        }
        if ($action === 'collect') {
            $invoice = $context->branchRecords(SalesInvoice::class)->where('status', 'issued')->lockForUpdate()->findOrFail($order->invoice_id);
            if ($invoice->balance_minor <= 0 || $invoice->credited_minor !== 0
                || $this->onlinePayments->submissions($order)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['payment' => 'Resolve pending payment submissions and verify the remaining invoice balance before confirming collection.']);
            }
            $this->payments->payment($context, $invoice, [
                'request_key' => (string) Str::uuid(), 'amount' => BillingAmounts::format($invoice->balance_minor), 'method' => 'cash',
                'payment_date' => today(Gst::TIMEZONE)->toDateString(), 'notes' => 'Collection for '.$order->number,
            ]);
        }
        if ($action === 'cancel') {
            $this->release($order);
        }
        $this->update($order, $changes);
        $this->event($order, $action, $actor, $data['note'] ?? null);
    }

    private function issue(BusinessDataContext $context, stdClass $order, array $snapshot): SalesInvoice
    {
        $closed = ! DB::table('inventory_warehouses')->where('tenant_id', $order->tenant_id)
            ->where('branch_id', $order->branch_id)->where('active', true)->where('id', $order->warehouse_id)->exists();
        if ($closed) {
            throw ValidationException::withMessages(['warehouse' => 'Restore this order’s fulfillment warehouse before issuing its invoice.']);
        }
        $invoiceData = [...$snapshot['invoice_data'], 'invoice_date' => today(Gst::TIMEZONE)->toDateString(), 'draft_key' => (string) Str::uuid()];
        $document = $this->invoices->calculate($context, $invoiceData);
        if ($document != $snapshot['document']) {
            throw ValidationException::withMessages(['invoice' => 'The agreed billing details or tax treatment changed. Review the original order before proceeding.']);
        }
        $lineItems = collect($snapshot['lines'])->keyBy('item_id');
        $tracking = DB::table('billing_items')->where('tenant_id', $order->tenant_id)->whereIn('id', $lineItems->keys())
            ->pluck('track_inventory', 'id');
        foreach ($lineItems as $item => $line) {
            if ((bool) $tracking[$item] !== $line['tracked']) {
                throw ValidationException::withMessages(['inventory' => 'The item’s stock tracking changed after checkout. Review this order before issuing.']);
            }
        }
        $expected = $lineItems->filter(fn ($line) => $line['tracked'])->map(fn ($line) => $line['quantity_milli'])->all();
        $holds = $this->holds($order)->where('status', 'active');
        if ((clone $holds)->pluck('quantity_milli', 'item_id')->all() != $expected) {
            throw ValidationException::withMessages(['inventory' => 'The original stock reservations are unavailable.']);
        }
        $invoice = $this->invoices->saveDraft($context, $invoiceData);
        $holds->update(['status' => 'consumed', 'updated_at' => now()]);

        return $this->invoices->issue($context, $invoice, $order->warehouse_id, requireStockPosting: true);
    }

    public function expire(): int
    {
        $count = 0;
        $cutoff = now();
        $candidates = DB::table('online_orders')->where('status', 'placed')->where('expires_at', '<=', $cutoff);
        foreach ($candidates->select('id', 'tenant_id')->lazyById(100) as $candidate) {
            $count += DB::transaction(function () use ($candidate, $cutoff): int {
                Tenant::withTrashed()->lockForUpdate()->findOrFail($candidate->tenant_id);
                $order = DB::table('online_orders')->where('tenant_id', $candidate->tenant_id)->where('status', 'placed')
                    ->where('expires_at', '<=', $cutoff)->lockForUpdate()->find($candidate->id);
                if (! $order) {
                    return 0;
                }
                $this->release($order);
                $this->update($order, ['status' => 'expired', 'payment_status' => 'cancelled', 'fulfillment_status' => 'cancelled', 'expires_at' => null]);
                $this->event($order, 'expired');

                return 1;
            }, 3);
        }

        return $count;
    }

    private function release(stdClass $order): void
    {
        $this->holds($order)->where('status', 'active')->update(['status' => 'released', 'updated_at' => now()]);
    }

    private function update(stdClass $order, array $changes): void
    {
        DB::table('online_orders')->where('tenant_id', $order->tenant_id)->where('id', $order->id)
            ->update([...$changes, 'updated_at' => now()]);
    }

    public function event(stdClass $order, string $kind, ?int $actor = null, ?string $note = null): void
    {
        DB::table('online_order_events')->insert(['tenant_id' => $order->tenant_id, 'order_id' => $order->id,
            'actor_id' => $actor, 'kind' => $kind, 'note' => $note, 'created_at' => now()]);
    }
}
