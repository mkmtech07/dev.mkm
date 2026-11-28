<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Ecommerce\StoreAccess;
use App\Services\Ecommerce\Storefront;
use App\Services\Ecommerce\ManualPaymentProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StoreSettingsController extends Controller
{
    private const APPEARANCE = ['description', 'email', 'phone', 'address', 'announcement', 'footer', 'primary', 'secondary',
        'instagram', 'facebook', 'payments', 'manual_payment', 'about', 'shipping', 'returns', 'privacy', 'terms'];

    public function __construct(private readonly StoreAccess $access, private readonly Storefront $stores) {}

    public function settings(Request $request, Tenant $tenant): View
    {
        $this->access->context($request, 'configure', true);
        $store = DB::table('online_stores')->where('tenant_id', $tenant->id)->first();
        $appearance = $store ? $this->stores->decode($store->appearance) : [];
        $warehouses = DB::table('inventory_warehouses as warehouse')->join('tenant_branches as branch', 'branch.id', '=', 'warehouse.branch_id')
            ->where('warehouse.tenant_id', $tenant->id)->where('warehouse.active', true)->where('branch.status', 'active')
            ->orderBy('branch.name')->orderBy('warehouse.name')->get(['warehouse.id', 'warehouse.name', 'branch.name as branch_name']);

        return view('admin.business.ecommerce.settings', compact('tenant', 'store', 'appearance', 'warehouses'));
    }

    public function saveSettings(Request $request, Tenant $tenant, BillingProfiles $profiles, ManualPaymentProvider $payments): RedirectResponse
    {
        $this->access->write($request, 'configure', true, function (BusinessDataContext $context) use ($request, $tenant, $profiles, $payments): void {
            $table = DB::table('online_stores')->where('tenant_id', $tenant->id);
            $store = $table->first();
            $data = $request->validate([
                'slug' => ['required', 'string', 'max:80', 'regex:/\A'.Storefront::SLUG.'\z/', Rule::notIn(Storefront::RESERVED),
                    Rule::unique('online_stores')->ignore($tenant->id, 'tenant_id')],
                'name' => ['required', 'string', 'max:160'],
                'warehouse_id' => ['required', 'integer', 'min:1'], 'published' => ['sometimes', 'boolean'],
                'maintenance' => ['sometimes', 'boolean'], 'reservation_minutes' => ['required', 'integer', 'between:5,1440'],
                'description' => ['nullable', 'string', 'max:1200'], 'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:500'],
                'announcement' => ['nullable', 'string', 'max:200'], 'footer' => ['nullable', 'string', 'max:500'],
                'primary' => ['nullable', 'regex:/\A#[a-fA-F0-9]{6}\z/'], 'secondary' => ['nullable', 'regex:/\A#[a-fA-F0-9]{6}\z/'],
                'instagram' => ['nullable', 'url:https', 'max:255'], 'facebook' => ['nullable', 'url:https', 'max:255'],
                'payments' => ['required', 'array', 'min:1', 'max:4'], 'payments.*' => ['distinct', Rule::in(array_keys(Storefront::PAYMENTS))],
                'manual_payment' => ['nullable', 'array:instructions,upi_id,bank_name,bank_holder,bank_number,bank_ifsc'],
                'manual_payment.instructions' => ['nullable', 'string', 'max:500'],
                'manual_payment.upi_id' => ['nullable', 'string', 'max:120', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*@[A-Za-z0-9._-]+\z/'],
                'manual_payment.bank_name' => ['nullable', 'string', 'max:120'],
                'manual_payment.bank_holder' => ['nullable', 'string', 'max:120'],
                'manual_payment.bank_number' => ['nullable', 'string', 'regex:/\A[0-9]{6,34}\z/'],
                'manual_payment.bank_ifsc' => ['nullable', 'string', 'regex:/\A[A-Z]{4}0[A-Z0-9]{6}\z/'],
                ...array_fill_keys(array_keys(Storefront::POLICIES), ['nullable', 'string', 'max:12000']),
                ...array_fill_keys(['logo', 'favicon', 'banner', 'promotion'], ['nullable', 'file', 'image', 'max:5120']),
            ]);
            $warehouse = DB::table('inventory_warehouses')->where('tenant_id', $tenant->id)->where('active', true)->find($data['warehouse_id']);
            $branch = $warehouse ? $context->tenant()->branches()->active()->find($warehouse->branch_id) : null;
            if (! $branch) {
                throw ValidationException::withMessages(['warehouse_id' => 'Select an active warehouse from this business.']);
            }
            if ($store && $store->slug !== $data['slug'] && DB::table('online_orders')->where('tenant_id', $tenant->id)->exists()) {
                throw ValidationException::withMessages(['slug' => 'Keep the existing store address so customers can access their orders.']);
            }
            if ($data['published'] ?? false) {
                $profiles->forLocation($context->tenant(), $branch);
                if (! $store) {
                    throw ValidationException::withMessages(['published' => 'Save the store with Published unchecked, then add an active shipping or pickup method.']);
                }

                $methods = $this->stores->scoped('online_shipping_methods', $store)->where('active', true);
                if (! (clone $methods)->whereIn('kind', Storefront::shippingKinds($data['payments']))->exists()) {
                    $message = 'Add an active shipping or pickup method that matches your accepted payments before publishing.';
                    if ((clone $methods)->where('kind', 'pickup')->exists()) {
                        $message = 'Enable Pay at pickup under Accepted payments to use Store pickup, or add active Standard shipping or Local delivery for Cash on delivery.';
                    } elseif ($methods->whereIn('kind', ['standard', 'local'])->exists()) {
                        $message = 'Enable Cash on delivery under Accepted payments to use your delivery methods, or add active Store pickup for Pay at pickup.';
                    }

                    throw ValidationException::withMessages(['published' => $message]);
                }
            }
            $appearance = $store ? $this->stores->decode($store->appearance) : [];
            $appearance = [...$appearance, ...array_fill_keys(self::APPEARANCE, null), ...Arr::only($data, self::APPEARANCE)];
            foreach (array_intersect($data['payments'], array_keys(ManualPaymentProvider::METHODS)) as $method) {
                $payments->initiate((object) ['appearance' => json_encode($appearance, JSON_THROW_ON_ERROR)], $method);
            }
            foreach (['logo', 'favicon', 'banner', 'promotion'] as $image) {
                if ($request->hasFile($image)) {
                    $appearance[$image] = $this->stores->upload((object) ['tenant_id' => $tenant->id], $request->file($image));
                }
            }
            $row = [
                'slug' => $data['slug'], 'name' => $data['name'], 'warehouse_id' => $warehouse->id, 'branch_id' => $branch->id,
                'published' => $data['published'] ?? false, 'maintenance' => $data['maintenance'] ?? false,
                'reservation_minutes' => $data['reservation_minutes'], 'appearance' => json_encode($appearance, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ];
            if ($store) {
                $table->update($row);
            } else {
                $table->insert([...$row, 'tenant_id' => $tenant->id, 'created_at' => now()]);
            }
        });

        return back()->with('success', 'Store settings saved.');
    }

    public function catalog(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'catalog', true);
        $store = $this->store($context, 'catalog');
        $query = DB::table('billing_items as item')->leftJoin('online_products as product', fn ($join) => $join->on('product.item_id', '=', 'item.id')->on('product.tenant_id', '=', 'item.tenant_id'))
            ->where('item.tenant_id', $tenant->id)->where('item.type', 'product')
            ->select('item.id', 'item.code', 'item.name', 'item.active', 'item.selling_minor', 'product.title', 'product.slug', 'product.published');
        $items = $query->orderBy('item.name')->orderBy('item.id')->paginate(20);

        return view('admin.business.ecommerce.catalog', compact('tenant', 'store', 'items'));
    }

    public function product(Request $request, Tenant $tenant, int $item): View
    {
        $context = $this->access->context($request, 'catalog', true);
        $store = $this->store($context, 'catalog');
        $catalogItem = $this->stores->scoped('billing_items', $store)->where('type', 'product')->find($item) ?? abort(404);
        $product = $this->stores->scoped('online_products', $store)->where('item_id', $item)->first();
        $directories = $this->directories($store);
        $canPrice = $context->membership->hasBusinessWideAccess();

        return view('admin.business.ecommerce.product', compact('tenant', 'store', 'catalogItem', 'product', 'directories', 'canPrice'));
    }

    public function saveProduct(Request $request, Tenant $tenant, int $item): RedirectResponse
    {
        $this->access->write($request, 'catalog', true, function (BusinessDataContext $context) use ($request, $item): void {
            $store = $this->store($context, 'catalog');
            $catalogItem = $this->stores->scoped('billing_items', $store)->where('type', 'product')->find($item) ?? abort(404);
            $table = $this->stores->scoped('online_products', $store)->where('item_id', $item);
            $product = $table->first();
            $data = $request->validate([
                'slug' => $this->slug('online_products', $store->tenant_id, $product?->id),
                'title' => ['required', 'string', 'max:160'], 'summary' => ['nullable', 'string', 'max:300'],
                'description' => ['nullable', 'string', 'max:12000'], 'variant' => ['nullable', 'string', 'max:100'],
                'price' => ['nullable'], 'compare' => ['nullable'], 'published' => ['sometimes', 'boolean'], 'featured' => ['sometimes', 'boolean'],
                'category_id' => $this->relation('online_categories', $store->tenant_id), 'brand_id' => $this->relation('online_brands', $store->tenant_id),
                'group_id' => $this->relation('online_groups', $store->tenant_id),
                'images' => ['nullable', 'array', 'max:6'], 'images.*' => ['file', 'image', 'max:5120'], 'replace_images' => ['sometimes', 'boolean'],
            ]);
            abort_if(($data['published'] ?? false) && ! $catalogItem->active, 422, 'Activate this billing item before publishing it.');
            $price = isset($data['price']) ? BillingAmounts::input($data['price'], 2, 'price') : null;
            $compare = isset($data['compare']) ? BillingAmounts::input($data['compare'], 2, 'compare') : null;
            if ($compare !== null && $compare <= ($price ?? $catalogItem->selling_minor)) {
                throw ValidationException::withMessages(['compare' => 'Enter a compare-at price above the online selling price.']);
            }
            // Only business-wide administrators can approve a price override.
            if (! $context->membership->hasBusinessWideAccess()) {
                abort_if($price !== ($product?->price_minor === null ? null : (int) $product->price_minor)
                    || $compare !== ($product?->compare_minor === null ? null : (int) $product->compare_minor), 403);
            }
            $images = $product && ! ($data['replace_images'] ?? false) ? $this->stores->decode($product->images) : [];
            abort_if(count($images) + count($request->file('images', [])) > 6, 422, 'A product can have up to six images.');
            foreach ($request->file('images', []) as $image) {
                $images[] = $this->stores->upload($store, $image);
            }
            $this->save($table, $product, [
                ...Arr::except($data, ['price', 'compare', 'images', 'replace_images']), 'price_minor' => $price, 'compare_minor' => $compare,
                'images' => json_encode($images, JSON_THROW_ON_ERROR), 'published' => $data['published'] ?? false, 'featured' => $data['featured'] ?? false,
            ], ['tenant_id' => $store->tenant_id, 'item_id' => $item]);
        });

        return back()->with('success', 'Online product saved.');
    }

    public function directory(Request $request, Tenant $tenant, string $kind): View
    {
        $store = $this->store($this->access->context($request, 'configure', true));
        $rows = $this->stores->scoped('online_'.$kind, $store)->orderBy('name')->paginate(20);
        $directories = $this->directories($store);

        return view('admin.business.ecommerce.directory', compact('tenant', 'kind', 'rows', 'directories'));
    }

    public function saveDirectory(Request $request, Tenant $tenant, string $kind, ?int $record = null): RedirectResponse
    {
        $this->access->write($request, 'configure', true, function (BusinessDataContext $context) use ($request, $kind, $record): void {
            $store = $this->store($context);
            $table = $this->stores->scoped('online_'.$kind, $store);
            $row = $record ? (clone $table)->find($record) ?? abort(404) : null;
            $data = $request->validate([
                'name' => ['required', 'string', 'max:160'], 'slug' => $this->slug('online_'.$kind, $store->tenant_id, $record),
                'active' => ['sometimes', 'boolean'],
                ...($kind === 'categories' ? [
                    'parent_id' => $this->relation('online_categories', $store->tenant_id), 'display_order' => ['required', 'integer', 'between:0,99999'],
                    'featured' => ['sometimes', 'boolean'], 'image' => ['nullable', 'file', 'image', 'max:5120'],
                ] : []),
            ]);
            if ($kind === 'categories') {
                $parents = (clone $table)->pluck('parent_id', 'id');
                for ($parent = $data['parent_id'] ?? null; $parent !== null; $parent = $parents[$parent]) {
                    if ((int) $parent === $record) {
                        throw ValidationException::withMessages(['parent_id' => 'The parent would create a category cycle.']);
                    }
                }
                $data['featured'] = $data['featured'] ?? false;
                if ($request->hasFile('image')) {
                    $data['image'] = $this->stores->upload($store, $request->file('image'));
                }
            }
            $this->save($table, $row, [...$data, 'active' => $data['active'] ?? false], ['tenant_id' => $store->tenant_id]);
        });

        return back()->with('success', 'Online directory saved.');
    }

    public function options(Request $request, Tenant $tenant, string $kind): View
    {
        $store = $this->store($this->access->context($request, 'configure', true));
        $rows = $this->stores->scoped('online_'.$kind, $store)->orderBy('id')->paginate(20);
        $directories = $this->directories($store);
        $services = $this->stores->scoped('billing_items', $store)->where('type', 'service')->where('active', true)->orderBy('name')->get(['id', 'code', 'name']);

        return view('admin.business.ecommerce.options', compact('tenant', 'kind', 'rows', 'directories', 'services'));
    }

    public function saveOptions(Request $request, Tenant $tenant, string $kind, ?int $record = null): RedirectResponse
    {
        $this->access->write($request, 'configure', true, function (BusinessDataContext $context) use ($request, $kind, $record): void {
            $store = $this->store($context);
            $table = $this->stores->scoped('online_'.$kind, $store);
            $row = $record ? (clone $table)->find($record) ?? abort(404) : null;
            $data = $kind === 'coupons' ? $this->coupon($request, $store->tenant_id, $record) : $this->shipping($request, $store->tenant_id);
            $this->save($table, $row, [...$data, 'active' => $data['active'] ?? false], ['tenant_id' => $store->tenant_id]);
        });

        return back()->with('success', 'Checkout option saved.');
    }

    private function shipping(Request $request, int $tenant): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'kind' => ['required', Rule::in(['pickup', 'standard', 'local'])],
            'active' => ['sometimes', 'boolean'], 'amount' => ['required'], 'free_from' => ['nullable'],
            'charge_item_id' => ['nullable', 'integer', Rule::exists('billing_items', 'id')->where('tenant_id', $tenant)->where('type', 'service')->where('active', true)],
            'states' => ['nullable', 'array', 'max:37'], 'states.*' => ['string', 'distinct', 'regex:/\A[0-9]{2}\z/', Rule::in(array_keys(Gst::STATES))],
            'pins' => ['nullable', 'string', 'max:4000', 'regex:/\A[1-9][0-9]{5}(?:\s*,\s*[1-9][0-9]{5})*\z/'],
        ]);
        $fee = BillingAmounts::input($data['amount'], 2, 'amount');
        if ($fee && ($data['kind'] === 'pickup' || empty($data['charge_item_id']))) {
            throw ValidationException::withMessages(['amount' => 'Pickup is free. For paid delivery, select a billing service.']);
        }
        if ($data['kind'] === 'local' && empty($data['pins'])) {
            throw ValidationException::withMessages(['pins' => 'Enter the eligible PIN codes for local delivery.']);
        }

        return [...Arr::except($data, ['amount', 'free_from']),
            'amount_minor' => $fee, 'free_from_minor' => isset($data['free_from']) ? BillingAmounts::input($data['free_from'], 2, 'free_from') : null,
            'pins' => json_encode(isset($data['pins']) ? preg_split('/\s*,\s*/', $data['pins']) : [], JSON_THROW_ON_ERROR),
            'states' => json_encode($data['states'] ?? [], JSON_THROW_ON_ERROR),
        ];
    }

    private function coupon(Request $request, int $tenant, ?int $record): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/\A[A-Z0-9_-]+\z/', Rule::unique('online_coupons')->where('tenant_id', $tenant)->ignore($record)],
            'kind' => ['required', Rule::in(['fixed', 'percent'])], 'value' => ['required'], 'minimum' => ['required'],
            'cap' => ['nullable'], 'usage_limit' => ['nullable', 'integer', 'between:1,1000000'], 'active' => ['sometimes', 'boolean'],
            'category_id' => $this->relation('online_categories', $tenant), 'item_id' => $this->relation('billing_items', $tenant),
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $value = BillingAmounts::input($data['value'], 2, 'value');
        if ($value === 0 || ($data['kind'] === 'percent' && $value > 10000)) {
            throw ValidationException::withMessages(['value' => 'Enter a positive amount or a percentage up to 100.']);
        }
        if (isset($data['starts_at'], $data['ends_at']) && $data['starts_at'] >= $data['ends_at']) {
            throw ValidationException::withMessages(['ends_at' => 'Enter an end time after the start time.']);
        }

        return [...Arr::except($data, ['minimum', 'cap']), 'value' => $value,
            'starts_at' => isset($data['starts_at']) ? \Illuminate\Support\Carbon::parse($data['starts_at'], Gst::TIMEZONE)->setTimezone(config('app.timezone')) : null,
            'ends_at' => isset($data['ends_at']) ? \Illuminate\Support\Carbon::parse($data['ends_at'], Gst::TIMEZONE)->setTimezone(config('app.timezone')) : null,
            'minimum_minor' => BillingAmounts::input($data['minimum'], 2, 'minimum'),
            'cap_minor' => isset($data['cap']) ? BillingAmounts::input($data['cap'], 2, 'cap') : null,
        ];
    }

    private function store(BusinessDataContext $context, string $ability = 'configure'): object
    {
        $store = DB::table('online_stores')->where('tenant_id', $context->tenant()->id)->first() ?? abort(404, 'Save the store settings first.');
        abort_unless($ability !== 'catalog' || $context->membership->hasBusinessWideAccess() || $context->branch?->id === $store->branch_id, 403);

        return $store;
    }

    private function directories(object $store): array
    {
        $directory = [];
        foreach (['categories', 'brands', 'groups'] as $kind) {
            $directory[$kind] = $this->stores->scoped('online_'.$kind, $store)->orderBy('name')->get(['id', 'name', 'slug']);
        }

        return $directory;
    }

    private function slug(string $table, int $tenant, ?int $id): array
    {
        return ['required', 'string', 'max:80', 'regex:/\A'.Storefront::SLUG.'\z/', Rule::unique($table)->where('tenant_id', $tenant)->ignore($id)];
    }

    private function relation(string $table, int $tenant): array
    {
        return ['nullable', 'integer', Rule::exists($table, 'id')->where('tenant_id', $tenant)];
    }

    private function save($table, ?object $existing, array $data, array $scope): void
    {
        $data['updated_at'] = now();
        if ($existing) {
            $table->where('id', $existing->id)->update($data);
        } else {
            $table->insert([...$data, ...$scope, 'created_at' => now()]);
        }
    }
}
