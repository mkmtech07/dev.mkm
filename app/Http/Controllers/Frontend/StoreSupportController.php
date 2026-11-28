<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\SupportAccess;
use App\Services\Crm\SupportTickets;
use App\Services\Ecommerce\StoreCarts;
use App\Services\Ecommerce\Storefront;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StoreSupportController extends Controller
{
    public function __construct(private readonly Storefront $stores, private readonly StoreCarts $carts,
        private readonly CrmAccess $crm, private readonly SupportAccess $access, private readonly SupportTickets $tickets) {}

    public function index(Request $request, string $slug): Response
    {
        $store = $this->stores->resolve($slug);
        $tenant = $this->stores->tenant($store);
        if (! $identity = $this->carts->identity($request, $store)) {
            return to_route('shop.account.page', $slug);
        }
        $settings = $this->settings($tenant);
        $owned = $this->owned($store, $identity);
        $enabled = $this->accepts($store, $tenant, $settings);
        abort_unless($enabled || (clone $owned)->exists(), 404);
        $rows = $owned->latest('id')->simplePaginate(15, ['id', 'reference', 'subject', 'status', 'created_at'], 'ticket_page');
        $categories = $enabled ? $this->crm->business($tenant->id, 'crm_support_categories')->where('active', true)->orderBy('name')->pluck('name', 'id') : collect();
        $orders = $enabled ? $this->orders($store, $identity)->latest('id')->simplePaginate(25, ['number'], 'order_page')->withQueryString() : null;
        $key = (string) Str::uuid();

        return $this->page('shop.support.index', compact('store', 'rows', 'enabled', 'categories', 'orders', 'key'));
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $data = $request->validate(['category_id' => 'required|integer|min:1', 'subject' => 'required|string|max:160',
            'description' => 'required|string|max:6000', 'order_number' => 'nullable|regex:/^WEB-[A-F0-9]{20}$/',
            'request_key' => 'required|uuid', 'attachment' => SupportingDocuments::RULE]);
        $id = $this->tickets->withUpload($request->file('attachment'), fn ($upload, $digest) => $this->write($request, $slug,
            function ($store, $tenant, $identity, $settings) use ($data, $upload, $digest) {
                abort_unless($this->accepts($store, $tenant, $settings), 403);
                $order = isset($data['order_number']) ? $this->orders($store, $identity)->where('number', $data['order_number'])->first() ?? abort(404) : null;
                $branch = (int) ($order?->branch_id ?? $store->branch_id);
                abort_unless($tenant->branches()->active()->whereKey($branch)->exists(), 403);

                return $this->tickets->create($settings, $branch, [...$data, 'order_id' => $order?->id, 'customer_id' => $identity->customer_id],
                    null, $identity->id, $upload, $digest);
            }));

        return to_route('shop.support.show', [$slug, $id])->with('success', 'Support ticket opened.');
    }

    public function show(Request $request, string $slug, int $id): Response
    {
        [$store, $ticket] = $this->scopeTicket($request, $slug, $id);
        $rows = $this->tickets->messages($ticket, true)->latest('id')->simplePaginate(20, ['id', 'body', 'kind', 'attachment', 'created_at']);

        return $this->page('shop.support.show', compact('store', 'ticket', 'rows'));
    }

    public function reply(Request $request, string $slug, int $id): RedirectResponse
    {
        $data = $request->validate(['body' => 'required|string|max:6000', 'attachment' => SupportingDocuments::RULE]);
        $this->tickets->withUpload($request->file('attachment'), fn ($upload) => $this->write($request, $slug,
            function ($store, $tenant, $identity) use ($id, $data, $upload): void {
                $ticket = $this->owned($store, $identity)->lockForUpdate()->find($id) ?? abort(404);
                $this->tickets->reply($ticket, 'customer', $data['body'], $upload, null, $identity->id);
            }));

        return to_route('shop.support.show', [$slug, $id])->with('success', 'Reply sent.');
    }

    public function download(Request $request, string $slug, int $id, int $message): StreamedResponse
    {
        [, $ticket] = $this->scopeTicket($request, $slug, $id);

        $response = $this->tickets->download($ticket, $message, true);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function scopeTicket(Request $request, string $slug, int $id): array
    {
        $store = $this->stores->resolve($slug);
        $this->settings($this->stores->tenant($store));
        $identity = $this->carts->identity($request, $store) ?? abort(401);

        return [$store, $this->owned($store, $identity)->find($id) ?? abort(404)];
    }

    private function write(Request $request, string $slug, Closure $action): mixed
    {
        $store = $this->stores->resolve($slug);
        $identity = $this->carts->identity($request, $store) ?? abort(401);
        abort_unless(RateLimiter::attempt('shop-support:'.$store->tenant_id.':'.$identity->id, 12, fn () => true, 60), 429);

        return DB::transaction(function () use ($request, $slug, $store, $identity, $action) {
            $tenant = $this->stores->tenant($store, lock: true);
            $fresh = $this->stores->resolve($slug);
            abort_unless($fresh->tenant_id === $store->tenant_id, 401);
            $current = $this->carts->identity($request, $fresh);
            abort_unless($current?->id === $identity->id, 401);

            return $action($fresh, $tenant, $current, $this->settings($tenant));
        }, 3);
    }

    private function settings(Tenant $tenant): stdClass
    {
        abort_unless($tenant->isPubliclyAvailable(), 404);

        return $this->access->settings($tenant->id) ?? abort(404);
    }

    private function accepts(stdClass $store, Tenant $tenant, stdClass $settings): bool
    {
        return $settings->enabled && $settings->storefront_enabled && $this->crm->granted($tenant) && $this->stores->acceptsOrders($store, $tenant);
    }

    private function owned(stdClass $store, stdClass $identity): Builder
    {
        return $this->stores->scoped('crm_support_tickets', $store)->where('identity_id', $identity->id);
    }

    private function orders(stdClass $store, stdClass $identity): Builder
    {
        return $this->stores->scoped('online_orders', $store)->where('identity_id', $identity->id)
            ->whereIn('branch_id', DB::table('tenant_branches')->where('tenant_id', $store->tenant_id)->where('status', 'active')->select('id'));
    }

    private function page(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
