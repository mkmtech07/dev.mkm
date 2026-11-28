<?php

namespace App\Services\Ecommerce;

use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesInvoices;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

class CheckoutPricing
{
    public function __construct(private readonly Storefront $stores, private readonly StoreCarts $carts,
        private readonly SalesInvoices $invoices, private readonly BillingProfiles $profiles,
        private readonly RetailPaymentProvider $payments) {}

    public static function rules(): array
    {
        $rules = [
            'shipping_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::in(array_keys(Storefront::PAYMENTS))],
            'email' => ['required', 'email', 'max:255'],
            'billing' => ['required', 'array:name,phone,line1,line2,landmark,city,district,state,pin,country'],
            'delivery' => ['nullable', 'array:name,phone,line1,line2,landmark,city,district,state,pin,country'],
        ];
        foreach (['billing', 'delivery'] as $address) {
            $required = $address === 'billing' ? 'required' : 'required_with:delivery';
            $rules += self::addressRules($address, $required);
        }

        return $rules;
    }

    public static function addressRules(string $address, string $required = 'required'): array
    {
        return [
                "$address.name" => [$required, 'string', 'max:160'],
                "$address.phone" => [$required, 'string', 'regex:/\A(?:\+91)?[6-9][0-9]{9}\z/'],
                "$address.line1" => [$required, 'string', 'max:120'],
                "$address.line2" => ['nullable', 'string', 'max:120'],
                "$address.landmark" => ['nullable', 'string', 'max:60'],
                "$address.city" => [$required, 'string', 'max:60'],
                "$address.district" => ['nullable', 'string', 'max:60'],
                "$address.state" => [$required, 'string', 'regex:/\A[0-9]{2}\z/', Rule::in(array_keys(Gst::STATES))],
                "$address.pin" => [$required, 'string', 'regex:/\A[1-9][0-9]{5}\z/'],
                "$address.country" => [$required, 'string', Rule::in(['IN'])],
        ];
    }

    public function quote(stdClass $store, Tenant $tenant, TenantBranch $branch, ?stdClass $cart, array $data): array
    {
        $quantities = $cart ? $this->carts->lines($cart)->orderBy('item_id')->pluck('quantity_milli', 'item_id') : collect();
        $eligible = $this->stores->products($store)->whereIn('product.item_id', $quantities->keys())->get()->keyBy('item_id');
        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Add products to your cart before checkout.']);
        }
        $lines = [];
        $gross = [];
        foreach ($quantities as $id => $quantity) {
            $product = $eligible->get($id);
            if (! $product || ($product->available_milli !== null && $product->available_milli < $quantity)) {
                throw ValidationException::withMessages(['cart' => 'A cart product is unavailable in the requested quantity. Review your cart.']);
            }
            $gross[$id] = BillingAmounts::ratio($quantity, $product->price_minor, 1000);
            $lines[$id] = [
                'item_id' => $id, 'quantity' => BillingAmounts::format($quantity, 3),
                'unit_price' => BillingAmounts::format((int) $product->price_minor), 'discount_type' => 'none',
            ];
        }

        $coupon = $this->coupon($store, $cart, $eligible, $gross, $lines);
        $profile = $this->profiles->forLocation($tenant, $branch);
        $supplier = [...$profile->details, 'branch_name' => $branch->name];
        $shipping = $this->stores->scoped('online_shipping_methods', $store)->where('active', true)->find($data['shipping_id']);
        $billing = $data['billing'];
        $delivery = $data['delivery'] ?? $billing;
        $manual = isset(ManualPaymentProvider::METHODS[$data['payment_method']]);
        if (! $shipping || (! $manual && ($shipping->kind === 'pickup') !== ($data['payment_method'] === 'pickup'))
            || ! in_array($data['payment_method'], $this->stores->decode($store->appearance)['payments'] ?? [], true)) {
            throw ValidationException::withMessages(['shipping_id' => 'Choose an available fulfillment and payment combination.']);
        }
        $pickup = $shipping->kind === 'pickup';
        $place = $pickup ? $supplier['state_code'] : $delivery['state'];
        $deliveryAddress = $pickup ? $supplier['address'] : self::address($delivery);
        $states = $this->stores->decode($shipping->states);
        $pins = $this->stores->decode($shipping->pins);
        if (! $pickup && (($states && ! in_array($place, $states, true)) || ($pins && ! in_array($delivery['pin'], $pins, true)))) {
            throw ValidationException::withMessages(['shipping_id' => 'This method does not serve the delivery address.']);
        }
        $fee = $shipping->free_from_minor !== null && array_sum($gross) >= $shipping->free_from_minor ? 0 : (int) $shipping->amount_minor;
        if ($fee > 0) {
            $service = $this->stores->scoped('billing_items', $store)->where('active', true)->where('type', 'service')->find($shipping->charge_item_id);
            if (! $service) {
                throw ValidationException::withMessages(['shipping_id' => 'This shipping charge needs an active billing service.']);
            }
            $lines[$service->id] = ['item_id' => $service->id, 'quantity' => '1.000', 'unit_price' => BillingAmounts::format($fee), 'discount_type' => 'none'];
        }
        $invoiceData = [
            'branch_id' => $branch->id, 'recipient_name' => $billing['name'], 'recipient_address' => self::address($billing),
            'delivery_address' => $deliveryAddress, 'place_of_supply' => $place, 'lines' => array_values($lines),
        ];
        $document = $this->invoices->calculateForBusiness($tenant, $invoiceData, $supplier);
        $paymentInstructions = [];
        if ($manual) {
            OnlinePayments::validateAdvanceTax($document);
            $paymentInstructions = $this->payments->initiate($store, $data['payment_method']);
        }
        $display = array_map(function (array $line) use ($eligible, $shipping): array {
            $product = $eligible->get($line['item_id']);

            return [
                ...Arr::only($line, ['item_id', 'quantity_milli', 'unit_price_minor', ...BillingAmounts::COMPONENTS]),
                'name' => $product?->title ?? $shipping->name, 'tracked' => $product && $product->available_milli !== null,
                'is_shipping' => ! $product,
            ];
        }, $document['lines']);
        $shippingTotal = $fee ? end($display)['total_minor'] : 0;
        $terms = ['shipping_id' => $shipping->id, 'shipping_name' => $shipping->name, 'shipping_kind' => $shipping->kind,
            'payment_method' => $data['payment_method'], 'shipping_minor' => $shippingTotal, 'coupon_id' => $coupon?->id,
            'coupon_code' => $coupon?->code, 'warehouse_id' => $store->warehouse_id];
        $quoteKey = hash_hmac('sha256', json_encode([$terms, $document, $display, $data, $paymentInstructions], JSON_THROW_ON_ERROR), config('app.key'));

        return [
            ...$terms, 'key' => $quoteKey, 'lines' => $display, 'totals' => Arr::only($document, BillingAmounts::COMPONENTS),
            'invoice_data' => $invoiceData, 'document' => $document,
            'payment_instructions' => $paymentInstructions,
        ];
    }

    public static function address(array $data): string
    {
        return implode(', ', array_filter([
            $data['line1'], $data['line2'] ?? null, $data['landmark'] ?? null, $data['city'], $data['district'] ?? null,
            Gst::STATES[$data['state']], $data['pin'], 'India',
        ]));
    }

    private function coupon(stdClass $store, stdClass $cart, Collection $products, array $gross, array &$lines): ?stdClass
    {
        if (! $cart->coupon_code) {
            return null;
        }
        $coupon = $this->stores->scoped('online_coupons', $store)->where('code', $cart->coupon_code)->where('active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))->first();
        if (! $coupon || array_sum($gross) < $coupon->minimum_minor || ($coupon->usage_limit !== null
            && $this->stores->scoped('online_orders', $store)->where('coupon_id', $coupon->id)->count() >= $coupon->usage_limit)) {
            throw ValidationException::withMessages(['coupon' => 'This coupon is unavailable for this order.']);
        }
        $amounts = array_filter($gross, fn ($id) => (! $coupon->item_id || $coupon->item_id === $id)
            && (! $coupon->category_id || $products[$id]->category_id === $coupon->category_id), ARRAY_FILTER_USE_KEY);
        $base = array_sum($amounts);
        if ($base <= 0) {
            throw ValidationException::withMessages(['coupon' => 'This coupon does not apply to these products.']);
        }
        $discount = $coupon->kind === 'percent' ? BillingAmounts::ratio($base, $coupon->value, 10000) : $coupon->value;
        $remaining = min($discount, $coupon->cap_minor ?? $discount, $base);
        foreach ($amounts as $id => $grossLine) {
            if ($remaining === 0 || $grossLine === 0) {
                continue;
            }
            $allocation = BillingAmounts::ratio($grossLine, $remaining, $base);
            $base -= $grossLine;
            $remaining -= $allocation;
            $lines[$id]['discount_type'] = 'fixed';
            $lines[$id]['discount'] = BillingAmounts::format($allocation);
        }

        return $coupon;
    }
}
