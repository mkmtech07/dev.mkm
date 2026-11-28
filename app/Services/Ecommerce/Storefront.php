<?php

namespace App\Services\Ecommerce;

use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Services\Billing\Gst;
use App\Services\Inventory\AvailableStock;
use App\Services\ModuleEntitlements;
use App\Services\Pos\PosCatalog;
use App\Support\SafeMedia;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class Storefront
{
    public const PAYMENTS = ['cod' => 'Cash on delivery', 'pickup' => 'Pay at pickup', ...ManualPaymentProvider::METHODS];

    public const POLICIES = [
        'about' => 'About', 'shipping' => 'Shipping policy', 'returns' => 'Return and refund policy',
        'privacy' => 'Privacy policy', 'terms' => 'Terms and conditions',
    ];

    public const SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public const RESERVED = ['admin', 'api', 'install', 'assets', 'build', 'uploads', 'storage', 'shop', 'login', 'register',
        'logout', 'profile', 'dashboard', 'password', 'robots', 'sitemap', 'vendor', 'www'];

    public function __construct(private readonly ModuleEntitlements $modules) {}

    public function resolve(string $slug): stdClass
    {
        abort_unless(Schema::hasTable('online_stores'), 404);

        return DB::table('online_stores')->where('slug', $slug)->first() ?? abort(404);
    }

    public function tenant(stdClass $store, bool $lock = false): Tenant
    {
        return Tenant::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($store->tenant_id);
    }

    public function open(stdClass $store, Tenant $tenant): TenantBranch
    {
        abort_unless($store->published, 404);
        abort_unless($this->acceptsOrders($store, $tenant), 503, 'This store is temporarily unavailable.');
        $branch = $tenant->branches()->active()->find($store->branch_id);
        abort_unless($branch && $this->scoped('inventory_warehouses', $store)->where('branch_id', $branch->id)
            ->where('active', true)->where('id', $store->warehouse_id)->exists(), 503, 'This store is temporarily unavailable.');

        return $branch;
    }

    public function acceptsOrders(stdClass $store, Tenant $tenant): bool
    {
        return $store->published && ! $store->maintenance && $tenant->isPubliclyAvailable()
            && ($this->modules->forBusiness($tenant)['modules']['ecommerce']['enabled'] ?? false);
    }

    public static function shippingKinds(array $payments): array
    {
        if (array_intersect($payments, array_keys(ManualPaymentProvider::METHODS))) {
            return ['pickup', 'standard', 'local'];
        }

        return [...(in_array('pickup', $payments, true) ? ['pickup'] : []), ...(in_array('cod', $payments, true) ? ['standard', 'local'] : [])];
    }

    public function scoped(string $table, stdClass $store): Builder
    {
        return DB::table($table)->where('tenant_id', $store->tenant_id);
    }

    public function products(stdClass $store): Builder
    {
        $query = DB::table('online_products as product')
            ->join('billing_items', fn ($join) => $join->on('billing_items.tenant_id', '=', 'product.tenant_id')->on('billing_items.id', '=', 'product.item_id'))
            ->leftJoin('online_categories as category', fn ($join) => $join->on('category.tenant_id', '=', 'product.tenant_id')->on('category.id', '=', 'product.category_id'))
            ->leftJoin('online_brands as brand', fn ($join) => $join->on('brand.tenant_id', '=', 'product.tenant_id')->on('brand.id', '=', 'product.brand_id'))
            ->where('product.tenant_id', $store->tenant_id)->where('product.published', true)
            ->where('billing_items.active', true)->where('billing_items.type', 'product')
            ->where(fn ($rows) => $rows->whereNull('product.category_id')->orWhere('category.active', true))
            ->where(fn ($rows) => $rows->whereNull('product.brand_id')->orWhere('brand.active', true))
            ->select('product.slug', 'product.item_id', 'product.title', 'product.summary', 'product.description', 'product.images',
                'product.compare_minor', 'product.featured', 'product.group_id', 'product.variant', 'product.category_id',
                'category.name as category', 'brand.name as brand', 'billing_items.code', 'billing_items.unit',
                'billing_items.tax_class', 'billing_items.tax_bps', 'billing_items.tax_inclusive')
            ->selectRaw('COALESCE(product.price_minor, billing_items.selling_minor) AS price_minor');

        return AvailableStock::catalog($query, $store->tenant_id, $store->warehouse_id);
    }

    public function categories(stdClass $store): Builder
    {
        return $this->scoped('online_categories', $store)->where('active', true);
    }

    public function listing(stdClass $store, array $filters): Builder
    {
        $query = $this->products($store)->when(isset($filters['category']), fn ($rows) => $rows->where('category.slug', $filters['category']))
            ->when(isset($filters['brand']), fn ($rows) => $rows->where('brand.slug', $filters['brand']))
            ->when(isset($filters['search']), function ($rows) use ($filters): void {
                $pattern = PosCatalog::pattern($filters['search']);
                $rows->where(fn ($matches) => $matches->whereRaw("product.title like ? escape '!'", [$pattern])
                    ->orWhereRaw("billing_items.code like ? escape '!'", [$pattern])
                    ->orWhereRaw("billing_items.barcode like ? escape '!'", [$pattern]));
            });
        match ($filters['sort'] ?? 'featured') {
            'price_low' => $query->orderBy('price_minor'),
            'price_high' => $query->orderByDesc('price_minor'),
            'title' => $query->orderBy('product.title'),
            default => $query->orderByDesc('product.featured')->orderByDesc('product.id'),
        };

        return $query->orderBy('product.id');
    }

    public function productPayload(stdClass $store, stdClass $product): array
    {
        return [
            'item_id' => (int) $product->item_id, 'slug' => $product->slug, 'title' => $product->title,
            'summary' => $product->summary, 'description' => $product->description, 'sku' => $product->code, 'unit' => $product->unit,
            'price_minor' => (int) $product->price_minor,
            'compare_minor' => $product->compare_minor > $product->price_minor ? (int) $product->compare_minor : null,
            'tax_bps' => (int) $product->tax_bps, 'tax_inclusive' => (bool) $product->tax_inclusive,
            'category' => $product->category, 'brand' => $product->brand, 'variant' => $product->variant,
            'featured' => (bool) $product->featured,
            'available' => $product->available_milli === null || $product->available_milli > 0,
            'images' => array_map(fn ($image) => $this->imageUrl($store, $image), $this->decode($product->images)),
        ];
    }

    public function appearance(stdClass $store): array
    {
        $appearance = $this->decode($store->appearance);
        unset($appearance['manual_payment']);
        foreach (['logo', 'favicon', 'banner', 'promotion'] as $field) {
            $appearance[$field] = $this->imageUrl($store, $appearance[$field] ?? null);
        }

        return $appearance;
    }

    public function imageUrl(stdClass $store, ?string $image): ?string
    {
        return $image ? route('shop.image', [$store->slug, $image]) : null;
    }

    public function upload(stdClass $store, UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || ! SafeMedia::isSafeFile($file->getRealPath(), $ext)) {
            throw ValidationException::withMessages(['image' => 'Upload a JPEG, PNG or WebP image.']);
        }
        $name = Str::uuid().'.'.$ext;
        abort_unless($file->storeAs('online-store/'.$store->tenant_id, $name, 'local'), 500);

        return $name;
    }

    public function decode(string $json): array
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function publicSettings(stdClass $store): array
    {
        return [
            'name' => $store->name, 'slug' => $store->slug, 'appearance' => $this->appearance($store),
            'currency' => 'INR', 'timezone' => Gst::TIMEZONE,
        ];
    }
}
