<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Tenant;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Inventory\InventoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    private const PUBLIC_COLUMNS = ['id', 'code', 'name', 'description', 'type', 'barcode', 'category', 'unit', 'hsn_sac', 'selling_minor', 'tax_class', 'tax_bps', 'tax_inclusive', 'active', 'track_inventory'];

    public function __construct(private readonly BillingAccess $access, private readonly InventoryAccess $inventory) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $inventoryRoute = $request->routeIs('admin.business.inventory.*');
        $context = $this->context($request, false);
        $manageItems = $inventoryRoute ? $this->inventory->allows($context, 'operate') : $this->access->allows($context, 'manage_items');
        $inventoryEnabled = $this->inventory->enabled($context);
        $itemRoute = 'admin.business.'.($inventoryRoute ? 'inventory' : 'billing').'.items.';
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', Rule::in(['product', 'service'])], 'status' => ['nullable', Rule::in(['active', 'inactive'])], 'category' => ['nullable', 'string', 'max:100']]);
        $query = $context->businessRecords(BillingItem::class)->getQuery();
        if (! $manageItems) {
            $query->where('active', true);
        }
        if (isset($filters['search'])) {
            $pattern = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $items) => $items->whereRaw("name like ? escape '!'", [$pattern])
                ->orWhereRaw("code like ? escape '!'", [$pattern])->orWhereRaw("barcode like ? escape '!'", [$pattern]));
        }
        $items = $query->when(isset($filters['type']), fn ($items) => $items->where('type', $filters['type']))
            ->when(isset($filters['category']), fn ($items) => $items->where('category', $filters['category']))
            ->when(isset($filters['status']), fn ($items) => $items->where('active', $filters['status'] === 'active'))
            ->orderBy('name')->orderBy('id')->paginate(20, $manageItems ? ['*'] : self::PUBLIC_COLUMNS)->withQueryString();

        return view('admin.business.billing.items.index', compact('tenant', 'items', 'filters', 'manageItems', 'inventoryEnabled', 'itemRoute'));
    }

    public function create(Request $request, Tenant $tenant): View
    {
        return $this->form($request, $tenant);
    }

    public function edit(Request $request, Tenant $tenant, int $item): View
    {
        return $this->form($request, $tenant, $item);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        return $this->save($request, $tenant);
    }

    public function update(Request $request, Tenant $tenant, int $item): RedirectResponse
    {
        return $this->save($request, $tenant, $item);
    }

    private function save(Request $request, Tenant $tenant, ?int $id = null): RedirectResponse
    {
        $write = function (BusinessDataContext $context) use ($request, $id): void {
            $items = $context->businessRecords(BillingItem::class);
            $item = $id ? $items->findOrFail($id) : $items->make();
            if (is_string($request->input('code'))) {
                $request->merge(['code' => strtoupper($request->input('code'))]);
            }
            $data = $request->validate([
                'code' => ['required', 'string', 'max:48', 'regex:/\A[A-Z0-9_.\/-]+\z/', Rule::unique('billing_items')->where('tenant_id', $context->tenant()->id)->ignore($item->id)],
                'type' => ['required', Rule::in(['product', 'service'])], 'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:1000'], 'barcode' => ['nullable', 'string', 'max:64'],
                'category' => ['nullable', 'string', 'max:100'], 'unit' => ['required', 'string', 'max:24'],
                'hsn_sac' => ['nullable', 'string', 'max:8'], 'selling_price' => ['required'], 'purchase_price' => ['nullable'],
                'tax_class' => ['required', Rule::in(array_keys(BillingAmounts::TAX_CLASSES))], 'gst_rate' => ['nullable'],
                'tax_inclusive' => ['sometimes', 'boolean'], 'active' => ['sometimes', 'boolean'],
                'track_inventory' => ['sometimes', 'boolean'], 'reorder_level' => ['nullable'],
            ]);
            $rate = BillingAmounts::input($data['gst_rate'] ?? '0', 2, 'gst_rate', 3);
            if ($rate > 10000 || ($data['tax_class'] === 'taxable') !== ($rate > 0)) {
                throw ValidationException::withMessages(['gst_rate' => 'Use a positive rate up to 100% for taxable items and zero for other tax classes.']);
            }
            if (isset($data['hsn_sac']) && ! Gst::validItemCode($data['hsn_sac'], $data['type'])) {
                throw ValidationException::withMessages(['hsn_sac' => 'Enter a 4, 6 or 8-digit HSN for a product or a 6-digit SAC beginning with 99 for a service.']);
            }

            $data['selling_minor'] = BillingAmounts::input($data['selling_price'], 2, 'selling_price');
            if (array_key_exists('purchase_price', $data)) {
                $data['purchase_minor'] = $data['purchase_price'] === null ? null : BillingAmounts::input($data['purchase_price'], 2, 'purchase_price');
            }
            $data['tax_bps'] = $rate;
            if (! $this->inventory->enabled($context)) {
                unset($data['track_inventory'], $data['reorder_level']);
            }
            if (isset($data['reorder_level'])) {
                $data['reorder_milli'] = BillingAmounts::input($data['reorder_level'], 3, 'reorder_level', 5);
            }
            unset($data['purchase_price'], $data['selling_price'], $data['gst_rate'], $data['reorder_level']);
            if ($data['type'] !== 'product' && ($data['track_inventory'] ?? $item->track_inventory)) {
                throw ValidationException::withMessages(['track_inventory' => 'Inventory tracking is available for products.']);
            }
            $item->fill($data);
            if ($item->exists && $item->isDirty(['track_inventory', 'type', 'unit'])
                && (DB::table('inventory_movements')->where('item_id', $item->id)->exists()
                    || DB::table('inventory_transfer_lines')->where('item_id', $item->id)->exists()
                    || DB::table('purchase_order_lines')->where('item_id', $item->id)->exists())) {
                throw ValidationException::withMessages(['track_inventory' => 'Tracked products referenced by inventory or purchase documents retain their tracking, type and unit.']);
            }
            $item->save();
        };
        $inventoryRoute = $request->routeIs('admin.business.inventory.*');
        if ($inventoryRoute) {
            $this->inventory->write($request, 'operate', $write, branch: false);
        } else {
            $this->access->write($request, 'manage_items', false, $write);
        }

        return to_route('admin.business.'.($inventoryRoute ? 'inventory' : 'billing').'.items.index', $tenant)->with('success', 'Item saved.');
    }

    private function form(Request $request, Tenant $tenant, ?int $id = null): View
    {
        $context = $this->context($request, true);
        $item = $id ? $context->businessRecords(BillingItem::class)->findOrFail($id)
            : new BillingItem(['active' => true, 'tax_class' => 'non_gst']);
        $inventoryEnabled = $this->inventory->enabled($context);
        $itemRoute = 'admin.business.'.($request->routeIs('admin.business.inventory.*') ? 'inventory' : 'billing').'.items.';

        return view('admin.business.billing.items.form', compact('tenant', 'item', 'inventoryEnabled', 'itemRoute'));
    }

    private function context(Request $request, bool $manage): BusinessDataContext
    {
        return $request->routeIs('admin.business.inventory.*')
            ? $this->inventory->context($request, $manage ? 'operate' : 'stock')
            : $this->access->context($request, $manage ? 'manage_items' : 'items');
    }
}
