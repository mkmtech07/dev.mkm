<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Billing\SalesInvoice;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\Gst;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\SupportAccess;
use App\Services\Ecommerce\CheckoutPricing;
use App\Services\Ecommerce\OnlineOrders;
use App\Services\Ecommerce\OnlinePayments;
use App\Services\Ecommerce\OnlineReturns;
use App\Services\Ecommerce\StoreCarts;
use App\Services\Ecommerce\Storefront;
use App\Services\Accounting\SupportingDocuments;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

class ShopController extends Controller
{
    public function __construct(private readonly Storefront $stores, private readonly StoreCarts $carts,
        private readonly CheckoutPricing $pricing, private readonly OnlineOrders $orders, private readonly OnlineReturns $returns,
        private readonly OnlinePayments $payments) {}

    public function page(Request $request, string $slug): Response
    {
        if ($request->routeIs('shop.account.page')) {
            $store = $this->stores->resolve($slug);
            if (! $this->stores->acceptsOrders($store, $this->stores->tenant($store))) {
                return $this->privatePage($slug, 'Account', 'shop.account.page', $this->supportLink($request, $store, false));
            }
        }
        $store = $this->store($slug);
        $product = $request->route('product');
        $product = $product ? $this->stores->productPayload($store, $this->stores->products($store)->where('product.slug', $product)->first() ?? abort(404)) : null;
        $this->carts->guestKey($request, $store);
        $settings = $this->stores->publicSettings($store);
        $policy = $request->route('policy');
        if ($policy && empty($settings['appearance'][$policy])) {
            abort(404);
        }
        $title = $product ? $product['title'].' | '.$store->name : ($policy ? Storefront::POLICIES[$policy].' | '.$store->name : $store->name);
        $description = Str::limit($product['summary'] ?? ($settings['appearance']['description'] ?? ''), 155);
        $canonical = match (true) {
            $product !== null => route('shop.product', [$slug, $product['slug']]),
            $policy !== null => route('shop.policy', [$slug, $policy]),
            default => route('shop.home', $slug),
        };
        $private = $request->routeIs('shop.cart.page', 'shop.account.page', 'shop.track.page');
        $navigation = $this->stores->categories($store)
            ->orderByDesc('featured')->orderBy('display_order')->orderBy('name')->limit(6)->get(['slug', 'name']);
        $cart = $private ? null : $this->carts->cart($request, $store, $this->carts->identity($request, $store));
        $initial = [
            'store' => $settings, 'base' => route('shop.home', $slug), 'product' => $product, 'policy' => $policy,
            'page' => $request->route()->getName(), 'states' => Gst::STATES, 'policyLabels' => Storefront::POLICIES,
            'support' => $request->routeIs('shop.account.page') && $this->supportLink($request, $store, true),
            'navigation' => $navigation, 'cartCount' => $cart ? $this->carts->lines($cart)->count() : 0,
        ];
        $structured = $product ? [
            '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product['title'], 'sku' => $product['sku'],
            'description' => $product['summary'], 'image' => $product['images'], 'offers' => [
                '@type' => 'Offer', 'url' => $canonical, 'priceCurrency' => 'INR', 'price' => BillingAmounts::format($product['price_minor']),
                'availability' => 'https://schema.org/'.($product['available'] ? 'InStock' : 'OutOfStock'),
            ],
        ] : null;

        return response()->view('shop.app', compact('initial', 'title', 'description', 'canonical', 'private', 'structured'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function trackingPage(string $slug): Response
    {
        $this->stores->resolve($slug);

        return $this->privatePage($slug, 'Track order', 'shop.track.page');
    }

    private function privatePage(string $slug, string $title, string $page, bool $support = false): Response
    {
        $initial = ['base' => route('shop.home', $slug), 'page' => $page, 'store' => null, 'states' => Gst::STATES, 'support' => $support];

        return response()->view('shop.app', ['initial' => $initial, 'title' => $title, 'private' => true])
            ->header('Cache-Control', 'private, no-store');
    }

    private function supportLink(Request $request, stdClass $store, bool $open): bool
    {
        $settings = app(SupportAccess::class)->settings($store->tenant_id);
        if (! $settings || ! ($tenant = $this->stores->tenant($store))->isPubliclyAvailable()) {
            return false;
        }
        if ($open && $settings->enabled && $settings->storefront_enabled && app(CrmAccess::class)->granted($tenant)) {
            return true;
        }
        $identity = $this->carts->identity($request, $store);

        return $identity && $this->stores->scoped('crm_support_tickets', $store)->where('identity_id', $identity->id)->exists();
    }

    public function catalog(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'string', 'max:80'],
            'brand' => ['nullable', 'string', 'max:80'], 'sort' => ['nullable', Rule::in(['featured', 'title', 'price_low', 'price_high'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $rows = $this->stores->listing($store, $filters)->paginate(16);
        $categories = $this->stores->categories($store)
            ->orderBy('display_order')->orderBy('name')->get(['id', 'parent_id', 'slug', 'name', 'featured', 'image'])
            ->map(fn ($row) => [...(array) $row, 'image' => $this->stores->imageUrl($store, $row->image)]);

        return $this->json([
            'products' => $rows->getCollection()->map(fn ($product) => $this->stores->productPayload($store, $product)),
            'page' => $rows->currentPage(), 'pages' => $rows->lastPage(), 'total' => $rows->total(), 'categories' => $categories,
            'brands' => $this->stores->scoped('online_brands', $store)->where('active', true)->orderBy('name')->get(['slug', 'name']),
        ]);
    }

    public function product(string $slug, string $product): JsonResponse
    {
        $store = $this->store($slug);
        $query = $this->stores->products($store);
        $selected = (clone $query)->where('product.slug', $product)->first() ?? abort(404);
        $group = $selected->group_id ? $this->stores->scoped('online_groups', $store)->where('active', true)->find($selected->group_id) : null;
        $variants = $group ? (clone $query)->where('product.group_id', $group->id)->orderBy('product.title')->limit(50)->get() : collect();
        $related = $query->where('product.slug', '!=', $product)->where('product.category_id', $selected->category_id)->orderByDesc('product.featured')->limit(4)->get();

        return $this->json([
            'product' => $this->stores->productPayload($store, $selected),
            'variants' => $variants->map(fn ($row) => $this->stores->productPayload($store, $row)),
            'related' => $related->map(fn ($row) => $this->stores->productPayload($store, $row)),
        ]);
    }

    public function image(string $slug, string $image): Response
    {
        $store = $this->store($slug);
        $disk = Storage::disk('local');
        $path = 'online-store/'.$store->tenant_id.'/'.$image;
        $appearance = Arr::only($this->stores->decode($store->appearance), ['logo', 'favicon', 'banner', 'promotion']);
        abort_unless($disk->exists($path) && (in_array($image, $appearance, true)
            || $this->stores->products($store)->whereJsonContains('product.images', $image)->exists()
            || $this->stores->scoped('online_categories', $store)->where('active', true)->where('image', $image)->exists()), 404);
        $type = match (Str::afterLast($image, '.')) {
            'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg',
        };

        return $disk->response($path, headers: ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function sitemap(string $slug): Response
    {
        $store = $this->store($slug);
        $urls = [route('shop.home', $slug)];
        $appearance = $this->stores->decode($store->appearance);
        foreach (Storefront::POLICIES as $key => $label) {
            if (! empty($appearance[$key])) {
                $urls[] = route('shop.policy', [$slug, $key]);
            }
        }
        foreach ($this->stores->products($store)->orderBy('product.id')->limit(49990)->pluck('product.slug') as $product) {
            $urls[] = route('shop.product', [$slug, $product]);
        }

        return response()->view('shop.sitemap', compact('urls'))->header('Content-Type', 'application/xml');
    }

    public function cart(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $identity = $this->carts->identity($request, $store);
        $methods = $this->stores->decode($store->appearance)['payments'] ?? [];
        $shipping = $this->stores->scoped('online_shipping_methods', $store)->where('active', true)
            ->whereIn('kind', Storefront::shippingKinds($methods))->orderBy('id')->get(['id', 'name', 'kind']);

        return $this->json([
            ...$this->carts->payload($store, $this->carts->cart($request, $store, $identity)), 'identity' => $identity ? Arr::only((array) $identity, ['name', 'email']) : null,
            'shipping' => $shipping, 'payment_methods' => Arr::only(Storefront::PAYMENTS, $methods),
        ]);
    }

    public function line(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['item_id' => ['required', 'integer', 'min:1'], 'quantity' => ['required'],
            'operation' => ['nullable', Rule::in(['add', 'set'])]]);
        $quantity = BillingAmounts::input($data['quantity'], 3, 'quantity', 5);
        $this->write($slug, function ($store) use ($request, $data, $quantity): void {
            $cart = $this->carts->cart($request, $store, $this->carts->identity($request, $store), true);
            $total = ($data['operation'] ?? 'set') === 'add'
                ? $quantity + (int) $this->carts->lines($cart)->where('item_id', $data['item_id'])->value('quantity_milli') : $quantity;
            abort_if($total > StoreCarts::MAX_QUANTITY, 422, 'The quantity exceeds the supported limit.');
            $this->carts->update($store, $cart, $data['item_id'], $total);
        });

        return $this->cart($request, $slug);
    }

    public function coupon(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['code' => ['nullable', 'string', 'max:40', 'regex:/\A[a-zA-Z0-9_-]+\z/']]);
        $this->write($slug, function ($store) use ($request, $data): void {
            $cart = $this->carts->cart($request, $store, $this->carts->identity($request, $store), true);
            $this->stores->scoped('online_carts', $store)->where('id', $cart->id)->update(['coupon_code' => isset($data['code']) ? strtoupper($data['code']) : null, 'updated_at' => now()]);
        });

        return $this->cart($request, $slug);
    }

    public function quote(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(CheckoutPricing::rules());
        $quote = $this->write($slug, fn ($store, $tenant, $branch) => $this->pricing->quote($store, $tenant, $branch,
            $this->carts->cart($request, $store, $this->carts->identity($request, $store)), $data));

        return $this->json(Arr::only($quote, ['key', 'lines', 'totals', 'shipping_minor', 'shipping_name', 'coupon_code']));
    }

    public function place(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([...CheckoutPricing::rules(), 'request_key' => ['required', 'uuid'],
            'quote_key' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']]);
        $store = $this->stores->resolve($slug);
        [$order, $created] = $this->orders->place($request, $store, Arr::except($data, ['request_key', 'quote_key']), $data['request_key'], $data['quote_key']);

        return $this->confirmation($request, $store, $order, $created ? 201 : 200);
    }

    public function recover(Request $request, string $slug): JsonResponse
    {
        $key = $request->validate(['request_key' => ['required', 'uuid']])['request_key'];
        $store = $this->stores->resolve($slug);
        $cart = $this->carts->cart($request, $store, $this->carts->identity($request, $store)) ?? abort(404);
        $order = $this->stores->scoped('online_orders', $store)->where('cart_id', $cart->id)->where('request_key', $key)->first() ?? abort(404);

        return $this->confirmation($request, $store, $order);
    }

    private function confirmation(Request $request, stdClass $store, stdClass $order, int $status = 200): JsonResponse
    {
        if ($order->identity_id === null) {
            $this->rememberOrder($request, $store, $order);
        }

        return $this->json(['order' => $this->orderPayload($store, $order),
            'tracking_token' => $order->identity_id === null ? $this->orders->trackingToken($order->number, $order->request_key) : null], $status);
    }

    public function authenticate(Request $request, string $slug): JsonResponse
    {
        $register = $request->routeIs('shop.register');
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['bail', 'required', 'string', $register ? 'min:12' : 'min:1', 'max:72',
                fn ($field, $value, $fail) => strlen($value) > 72 ? $fail('Enter a password of at most 72 bytes.') : null],
            ...($register ? ['name' => ['required', 'string', 'max:160']] : []),
        ]);
        $account = $this->write($slug, fn ($store, $tenant) => $this->carts->authenticate(
            $request, $store, $data, $register, $this->stores->acceptsOrders($store, $tenant),
        ), requireOpen: $register);
        $store = $this->stores->resolve($slug);
        $request->session()->regenerate(true);
        $request->session()->put('shop.identity.'.$store->tenant_id, Arr::only($account, ['id', 'version']));

        return $this->json(['identity' => Arr::only($account, ['name', 'email']), 'csrf' => $request->session()->token()], $register ? 201 : 200);
    }

    public function logout(Request $request, string $slug): JsonResponse
    {
        $store = $this->stores->resolve($slug);
        $request->session()->forget(['shop.identity.'.$store->tenant_id, 'shop.orders.'.$store->tenant_id]);
        $request->session()->regenerate(true);

        return $this->json(['csrf' => $request->session()->token()]);
    }

    public function history(Request $request, string $slug): JsonResponse
    {
        $store = $this->stores->resolve($slug);
        $identity = $this->carts->identity($request, $store) ?? abort(401);
        $records = $this->stores->scoped('online_orders', $store)->where('identity_id', $identity->id)->latest('id')
            ->paginate(15, ['number', 'status', 'fulfillment_status', 'payment_status', 'total_minor', 'created_at']);

        return $this->json(['orders' => $records->items(), 'page' => $records->currentPage(), 'pages' => $records->lastPage(),
            'identity' => Arr::only((array) $identity, ['name', 'email'])]);
    }

    public function track(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['number' => ['required', 'string', 'regex:/\AWEB-[A-F0-9]{20}\z/'],
            'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']]);
        $store = $this->stores->resolve($slug);
        $order = $this->stores->scoped('online_orders', $store)->whereNull('identity_id')->where('number', $data['number'])->first();
        abort_unless(hash_equals($order->tracking_hash ?? str_repeat('0', 64), hash('sha256', $data['token'])) && $order, 404);
        $this->rememberOrder($request, $store, $order);

        return $this->json($this->orderPayload($store, $order));
    }

    public function order(Request $request, string $slug, string $number): JsonResponse
    {
        [$store, $order] = $this->authorizedOrder($request, $slug, $number);

        return $this->json($this->orderPayload($store, $order));
    }

    public function invoice(Request $request, string $slug, string $number, BillingDocuments $documents): Response
    {
        [, $order] = $this->authorizedOrder($request, $slug, $number);
        $invoice = SalesInvoice::query()->where('tenant_id', $order->tenant_id)->where('branch_id', $order->branch_id)
            ->where('status', 'issued')->findOrFail($order->invoice_id);

        return $documents->render($invoice, 'pdf')->header('X-Robots-Tag', 'noindex');
    }

    public function requestReturn(Request $request, string $slug, string $number): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'request_key' => ['sometimes', 'uuid'],
            'quantities' => ['required', 'array', 'min:1', 'max:50'], 'quantities.*' => ['nullable']]);
        $store = $this->stores->resolve($slug);
        $order = DB::transaction(function () use ($request, $slug, $number, $data, $store) {
            $tenant = $this->stores->tenant($store, lock: true);
            [$fresh, $order] = $this->authorizedOrder($request, $slug, $number);
            abort_unless($fresh->tenant_id === $tenant->id, 404);
            $this->returns->request($order, $data);

            return $order;
        }, 3);

        return $this->json($this->orderPayload($store, $order));
    }

    public function submitPayment(Request $request, string $slug, string $number): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'], 'amount' => ['required'],
            'reference' => ['required', 'string', OnlinePayments::REFERENCE], 'attachment' => SupportingDocuments::RULE,
        ]);
        [$store, $order] = $this->write($slug, function () use ($request, $slug, $number, $data): array {
            [$store, $order] = $this->authorizedOrder($request, $slug, $number);
            $this->payments->submit($order, $data, $request->file('attachment'));

            return [$store, $order];
        }, requireOpen: false);

        return $this->json($this->orderPayload($store, $order));
    }

    public function paymentEvidence(Request $request, string $slug, string $number, int $id): Response
    {
        [, $order] = $this->authorizedOrder($request, $slug, $number);
        $entry = $this->payments->submissions($order)->find($id) ?? abort(404);

        $response = SupportingDocuments::download($entry->evidence_path, $this->payments->evidenceDirectory($order), 'payment-'.$id);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function authorizedOrder(Request $request, string $slug, string $number): array
    {
        $store = $this->stores->resolve($slug);
        $order = $this->stores->scoped('online_orders', $store)->where('number', $number)->first() ?? abort(404);
        $identity = $this->carts->identity($request, $store);
        abort_unless(($identity && $order->identity_id === $identity->id)
            || in_array($number, $request->session()->get('shop.orders.'.$store->tenant_id, []), true), 404);

        return [$store, $order];
    }

    private function rememberOrder(Request $request, stdClass $store, stdClass $order): void
    {
        $key = 'shop.orders.'.$store->tenant_id;
        $request->session()->put($key, array_slice(array_values(array_unique([$order->number, ...$request->session()->get($key, [])])), 0, 20));
    }

    private function orderPayload(stdClass $store, stdClass $order): array
    {
        $snapshot = $this->stores->decode($order->snapshot);
        $returns = $this->returns->records($order)->orderByDesc('id')->get(['id', 'status', 'created_at']);
        $returnable = $this->returns->eligible($order) ? $this->returns->remaining($order) : [];
        $payments = $this->payments->submissions($order)->orderBy('id')
            ->get(['id', 'method', 'reference', 'status', 'submitted_minor', 'confirmed_minor', 'receipt_date', 'reviewed_at', 'verification_mode']);
        $canSubmitPayment = $this->payments->canSubmit($order);

        return [
            ...Arr::only((array) $order, ['number', 'status', 'payment_status', 'fulfillment_status', 'total_minor', 'carrier', 'tracking_reference', 'created_at']),
            ...Arr::only($snapshot, ['shipping_name', 'lines', 'totals']),
            'events' => $this->stores->scoped('online_order_events', $store)->where('order_id', $order->id)->orderBy('id')->get(['kind', 'created_at']),
            'invoice' => $order->invoice_id ? route('shop.invoice', [$store->slug, $order->number]) : null,
            'return_status' => $returns->first()?->status,
            'returns' => $returns,
            'returnable' => $returnable,
            'can_request_return' => array_sum($returnable) > 0,
            'payments' => $payments,
            'refunds' => $this->payments->refunds($order)->orderBy('id')->get(['method', 'amount_minor', 'refund_date']),
            'can_submit_payment' => $canSubmitPayment,
            'payment_instructions' => $canSubmitPayment ? ($snapshot['payment_instructions'] ?? []) : [],
        ];
    }

    private function store(string $slug): stdClass
    {
        $store = $this->stores->resolve($slug);
        $this->stores->open($store, $this->stores->tenant($store));

        return $store;
    }

    private function write(string $slug, Closure $action, bool $requireOpen = true): mixed
    {
        $resolved = $this->stores->resolve($slug);

        return DB::transaction(function () use ($resolved, $slug, $action, $requireOpen) {
            $tenant = $this->stores->tenant($resolved, lock: true);
            $store = $this->stores->resolve($slug);
            abort_unless($store->tenant_id === $tenant->id, 404);

            return $action($store, $tenant, $requireOpen ? $this->stores->open($store, $tenant) : null);
        }, 3);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
