<?php

namespace App\Services\Ecommerce;

use App\Services\Billing\BillingAmounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use stdClass;

class StoreCarts
{
    public const MAX_LINES = 50;
    public const MAX_QUANTITY = 99999999;

    public function __construct(private readonly Storefront $stores) {}

    public function identity(Request $request, stdClass $store): ?stdClass
    {
        $session = $request->session()->get('shop.identity.'.$store->tenant_id);
        $id = is_array($session) ? ($session['id'] ?? null) : $session;
        $version = is_array($session) ? ($session['version'] ?? null) : 1;

        return $id ? $this->stores->scoped('online_identities', $store)->where('session_version', $version)
            ->find($id, ['id', 'customer_id', 'name', 'email']) : null;
    }

    public function guestKey(Request $request, stdClass $store): string
    {
        $key = 'shop.guest.'.$store->tenant_id;
        if (! $request->session()->has($key)) {
            $request->session()->put($key, bin2hex(random_bytes(32)));
        }

        return hash('sha256', $request->session()->get($key));
    }

    public function cart(Request $request, stdClass $store, ?stdClass $identity, bool $create = false): ?stdClass
    {
        $scope = ['tenant_id' => $store->tenant_id];
        $scope += $identity ? ['identity_id' => $identity->id] : ['owner_key' => $this->guestKey($request, $store), 'identity_id' => null];
        $cart = DB::table('online_carts')->where($scope)->first();
        if (! $cart && $create) {
            $id = DB::table('online_carts')->insertGetId($scope + [
                'owner_key' => bin2hex(random_bytes(32)), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $cart = DB::table('online_carts')->find($id);
        }

        return $cart;
    }

    public function lines(stdClass $cart): \Illuminate\Database\Query\Builder
    {
        return DB::table('online_cart_lines')->where('tenant_id', $cart->tenant_id)->where('cart_id', $cart->id);
    }

    public function update(stdClass $store, stdClass $cart, int $item, int $quantity): void
    {
        $lines = $this->lines($cart);
        if ($quantity === 0) {
            $lines->where('item_id', $item)->delete();

            return;
        }
        $product = $this->stores->products($store)->where('product.item_id', $item)->first();
        if (! $product || ($product->available_milli !== null && $product->available_milli < $quantity)) {
            throw ValidationException::withMessages(['quantity' => 'This product is unavailable in the requested quantity.']);
        }
        if ($lines->count() >= self::MAX_LINES && ! (clone $lines)->where('item_id', $item)->exists()) {
            throw ValidationException::withMessages(['quantity' => 'A cart can contain up to '.self::MAX_LINES.' products.']);
        }
        DB::table('online_cart_lines')->updateOrInsert(['tenant_id' => $store->tenant_id, 'cart_id' => $cart->id, 'item_id' => $item],
            ['quantity_milli' => $quantity]);
    }

    public function payload(stdClass $store, ?stdClass $cart): array
    {
        $lines = $cart ? $this->lines($cart)->orderBy('item_id')->pluck('quantity_milli', 'item_id') : collect();
        $products = $this->stores->products($store)->whereIn('product.item_id', $lines->keys())->get()->keyBy('item_id');

        return [
            'coupon_code' => $cart?->coupon_code,
            'lines' => $lines->map(function ($quantity, $itemId) use ($store, $products): array {
                $item = $products->get($itemId);

                return [
                    'item_id' => $itemId, 'quantity' => BillingAmounts::format($quantity, 3),
                    'product' => $item ? $this->stores->productPayload($store, $item) : null,
                    'gross_minor' => $item ? BillingAmounts::ratio($quantity, $item->price_minor, 1000) : 0,
                    'can_order' => $item && ($item->available_milli === null || $item->available_milli >= $quantity),
                ];
            })->values(),
        ];
    }

    /** The tenant lock protects identity creation and cart merging, including concurrent account sessions. */
    public function authenticate(Request $request, stdClass $store, array $data, bool $register, bool $merge): array
    {
        $accounts = $this->stores->scoped('online_identities', $store);
        $email = mb_strtolower($data['email']);
        $account = (clone $accounts)->where('email', $email)->first();
        if ($register) {
            if ($account) {
                throw ValidationException::withMessages(['email' => 'An account with those details cannot be registered.']);
            }
            $id = $accounts->insertGetId([
                'tenant_id' => $store->tenant_id, 'name' => $data['name'], 'email' => $email,
                'password' => Hash::make($data['password']), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $account = (object) ['id' => $id, 'name' => $data['name'], 'email' => $email, 'session_version' => 1];
        } else {
            $hash = $account?->password ?? '$2y$12$OkfQ5upbzyaFSgmbl78I0eLyDpx6xYRlXC3VeS6CpNXkCfNFY9IM6';
            $verified = Hash::check($data['password'], $hash);
            if (! $account || ! $verified) {
                throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
            }
            if (Hash::needsRehash($account->password)) {
                $accounts->where('id', $account->id)->update(['password' => Hash::make($data['password']), 'updated_at' => now()]);
            }
        }
        $guest = $merge ? $this->cart($request, $store, null) : null;
        if ($guest && $this->lines($guest)->exists()) {
            $this->merge($store, $guest, $this->cart($request, $store, $account, true));
        }

        return ['id' => $account->id, 'name' => $account->name, 'email' => $account->email, 'version' => $account->session_version];
    }

    private function merge(stdClass $store, stdClass $guest, stdClass $account): void
    {
        $existing = $this->lines($account)->pluck('quantity_milli', 'item_id');
        $visit = $this->lines($guest)->pluck('quantity_milli', 'item_id');
        $products = $this->stores->products($store)->whereIn('product.item_id', $visit->keys())->get()->keyBy('item_id');
        foreach ($visit as $id => $quantity) {
            $product = $products->get($id);
            $previous = $existing->get($id, 0);
            $next = min($previous + $quantity, $product ? ($product->available_milli ?? self::MAX_QUANTITY) : 0, self::MAX_QUANTITY);
            if ($next <= $previous || ($previous === 0 && $existing->count() >= self::MAX_LINES)) {
                continue;
            }
            $this->update($store, $account, $id, $next);
            $existing->put($id, $next);
            $guestLine = $this->lines($guest)->where('item_id', $id);
            if ($next - $previous === $quantity) {
                $guestLine->delete();
            } else {
                $guestLine->decrement('quantity_milli', $next - $previous);
            }
        }
        // Keep unapplied guest lines and coupons with the guest cart.
    }
}
