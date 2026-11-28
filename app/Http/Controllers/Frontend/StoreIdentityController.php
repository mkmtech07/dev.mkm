<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Jobs\SendStorefrontPasswordReset;
use App\Services\Ecommerce\CheckoutPricing;
use App\Services\Ecommerce\StoreCarts;
use App\Services\Ecommerce\Storefront;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

class StoreIdentityController extends Controller
{
    public function __construct(private readonly Storefront $stores, private readonly StoreCarts $carts) {}

    public function forgot(Request $request, string $slug): JsonResponse
    {
        $email = mb_strtolower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);
        $store = $this->stores->resolve($slug);
        $limit = 'shop-reset:'.$store->tenant_id.':'.hash('sha256', $email);
        if (! RateLimiter::tooManyAttempts($limit, 3) && SendStorefrontPasswordReset::mailer()) {
            RateLimiter::hit($limit, 600);
            try {
                SendStorefrontPasswordReset::dispatch($store->tenant_id, $email, $store->slug);
            } catch (Throwable) {
                logger()->warning('Storefront password recovery handoff failed.');
            }
        }

        return $this->json(['message' => 'If this account can receive a reset, a link will be sent.']);
    }

    public function reset(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed',
                fn ($field, $value, $fail) => strlen($value) > 72 ? $fail('Enter a password of at most 72 bytes.') : null],
        ]);
        $store = $this->stores->resolve($slug);
        DB::transaction(function () use ($store, $data): void {
            $this->stores->tenant($store, lock: true);
            $tokens = $this->stores->scoped('online_password_resets', $store)->where('token_hash', hash('sha256', $data['token']));
            $record = (clone $tokens)->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $record) {
                throw ValidationException::withMessages(['token' => 'This password reset link is invalid or expired.']);
            }
            $this->stores->scoped('online_identities', $store)->where('id', $record->identity_id)
                ->increment('session_version', 1, ['password' => Hash::make($data['password']), 'updated_at' => now()]);
            $tokens->delete();
        }, 3);
        $request->session()->forget('shop.identity.'.$store->tenant_id);
        $request->session()->regenerate(true);

        return $this->json(['message' => 'Password updated. Sign in with your new password.', 'csrf' => $request->session()->token()]);
    }

    public function addresses(Request $request, string $slug): JsonResponse
    {
        $store = $this->stores->resolve($slug);
        $identity = $this->carts->identity($request, $store) ?? abort(401);
        $rows = $this->addressRecords($store, $identity)->orderBy('id')->get()
            ->map(fn ($row) => ['id' => $row->id, 'label' => $row->label, 'default_billing' => (bool) $row->default_billing,
                'default_shipping' => (bool) $row->default_shipping, 'address' => $this->stores->decode($row->address)]);

        return $this->json(['addresses' => $rows]);
    }

    public function saveAddress(Request $request, string $slug, ?int $id = null): JsonResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:80'], 'default_billing' => ['required', 'boolean'],
            'default_shipping' => ['required', 'boolean'],
            'address' => ['required', 'array:name,phone,line1,line2,landmark,city,district,state,pin,country'],
            ...CheckoutPricing::addressRules('address')]);
        $this->writeAddress($request, $slug, function ($records, $store, $identity) use ($id, $data): void {
            if ($id) {
                abort_unless((clone $records)->where('id', $id)->exists(), 404);
            } elseif ((clone $records)->count() >= 20) {
                throw ValidationException::withMessages(['address' => 'This account can save up to 20 addresses.']);
            }
            $row = ['label' => $data['label'], 'address' => json_encode($data['address'], JSON_THROW_ON_ERROR), 'updated_at' => now()];
            foreach (['default_billing', 'default_shipping'] as $default) {
                $row[$default] = (bool) $data[$default];
                if ($row[$default]) {
                    (clone $records)->where($default, true)->update([$default => false, 'updated_at' => now()]);
                }
            }
            if ($id) {
                $records->where('id', $id)->update($row);
            } else {
                $records->insert([...$row, 'tenant_id' => $store->tenant_id, 'identity_id' => $identity->id, 'created_at' => now()]);
            }
        });

        return $this->addresses($request, $slug);
    }

    public function deleteAddress(Request $request, string $slug, int $id): JsonResponse
    {
        $this->writeAddress($request, $slug, function ($records) use ($id): void {
            abort_unless($records->where('id', $id)->delete() === 1, 404);
        });

        return $this->addresses($request, $slug);
    }

    private function writeAddress(Request $request, string $slug, Closure $write): void
    {
        $store = $this->stores->resolve($slug);
        DB::transaction(function () use ($request, $store, $write): void {
            $this->stores->tenant($store, lock: true);
            $identity = $this->carts->identity($request, $store) ?? abort(401);
            $write($this->addressRecords($store, $identity), $store, $identity);
        }, 3);
    }

    private function addressRecords(stdClass $store, stdClass $identity): \Illuminate\Database\Query\Builder
    {
        return $this->stores->scoped('online_addresses', $store)->where('identity_id', $identity->id);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
