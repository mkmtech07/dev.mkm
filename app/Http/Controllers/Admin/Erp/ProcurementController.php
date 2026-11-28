<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Tenant;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Erp\EnterpriseAccess;
use App\Services\Erp\EnterpriseSettings;
use App\Services\Erp\ProcurementPlanning;
use App\Services\Erp\PurchaseRequisitions;
use App\Services\Inventory\InventoryAccess;
use App\Services\Pos\PosCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ProcurementController extends Controller
{
    public function __construct(
        private readonly EnterpriseAccess $access,
        private readonly ProcurementPlanning $planning,
        private readonly InventoryAccess $inventory,
        private readonly PurchaseRequisitions $requisitions,
        private readonly EnterpriseSettings $settings,
    ) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request);
        $sources = $this->access->sources($context);
        abort_unless($this->access->procurementAvailable($sources), 403);
        $data = $request->validate([
            'warehouse' => 'nullable|integer|min:1',
            'supplier' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:120',
            'view' => 'nullable|in:needed,low,all',
        ]);
        $warehouses = $this->planning->warehouses($context)->get(['id', 'branch_id', 'name', 'code'])->keyBy('id');
        $warehouse = isset($data['warehouse']) ? ($warehouses->get((int) $data['warehouse']) ?? abort(404)) : $warehouses->first();
        $preference = Schema::hasTable('erp_settings') ? $this->settings->get($context)['procurement_filter'] : 'suggested';
        $view = $data['view'] ?? ['suggested' => 'needed', 'target' => 'low', 'all' => 'all'][$preference];
        $search = $data['search'] ?? null;
        $showReservations = $sources['ecommerce'];
        $rows = $warehouse ? $this->planning->rows($context, $warehouse)
            ->when($view === 'needed', fn ($rows) => $rows->whereColumn('projected_milli', '<', 'reorder_milli'))
            ->when($view === 'low', fn ($rows) => $rows->whereColumn('available_milli', '<=', 'reorder_milli'))
            ->when($search, fn ($rows) => $rows->where(fn ($matches) => $matches
                ->whereRaw("name LIKE ? ESCAPE '!'", [PosCatalog::pattern($search)])
                ->orWhereRaw("code LIKE ? ESCAPE '!'", [PosCatalog::pattern($search)])))
            ->orderBy('name')->orderBy('id')->simplePaginate(30)->withQueryString() : null;

        $rows?->through(function ($row) use ($showReservations) {
            $fields = (array) $row;
            if (! $showReservations) {
                unset($fields['stock_milli'], $fields['reserved_milli']);
            }
            foreach ($fields as $field => $value) {
                if (str_ends_with($field, '_milli')) {
                    $fields[$field] = (int) $value;
                }
            }

            return (object) $fields;
        });

        $suppliers = $this->inventory->records($context, 'purchase_suppliers', false)->orderBy('name')->pluck('name', 'id');
        $supplier = isset($data['supplier']) ? (int) $data['supplier'] : null;
        abort_if($supplier && ! $suppliers->has($supplier), 404);
        $history = $supplier ? $this->inventory->records($context, 'purchase_orders')->where('supplier_id', $supplier)
            ->join('inventory_warehouses as warehouse', 'warehouse.id', '=', 'purchase_orders.warehouse_id')
            ->latest('purchase_orders.ordered_on')->latest('purchase_orders.id')
            ->simplePaginate(15, ['purchase_orders.id', 'purchase_orders.number', 'purchase_orders.ordered_on', 'purchase_orders.status',
                'warehouse.name as warehouse'], 'history_page')->withQueryString() : null;
        if ($request->expectsJson()) {
            return response()->json(['warehouse' => $warehouse?->id, 'rows' => $rows, 'supplier_orders' => $history])
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('admin.business.erp.procurement',
            compact('tenant', 'warehouses', 'warehouse', 'rows', 'view', 'search', 'showReservations', 'supplier', 'suppliers', 'history'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function requisitions(Request $request, Tenant $tenant, ?int $record = null): Response
    {
        $context = $this->access->context($request);
        $sources = $this->access->sources($context);
        abort_unless($this->access->procurementAvailable($sources) && Schema::hasTable('erp_purchase_requisitions'), 403);
        $canOrder = $this->access->canOrder($context, $sources);
        $query = $this->requisitions->records($context);
        $entry = $record ? (clone $query)->where('erp_purchase_requisitions.id', $record)->first() ?? abort(404) : null;
        $rows = $entry ? null : $query->latest('erp_purchase_requisitions.id')->simplePaginate(25);
        $lines = $entry ? $this->requisitions->lines($context, $entry->id)->get() : collect();
        $showForm = $canOrder && ! $entry;
        $warehouses = $showForm ? $this->planning->warehouses($context)->get(['id', 'name', 'code']) : collect();
        $suppliers = $showForm ? $this->inventory->records($context, 'purchase_suppliers', false)
            ->where('active', true)->orderBy('name')->get(['id', 'name', 'code']) : collect();
        $items = $showForm ? $context->businessRecords(BillingItem::class)->where('type', 'product')->where('active', true)
            ->where('track_inventory', true)->orderBy('name')->get(['id', 'name', 'code', 'unit']) : collect();

        return response()->view('admin.business.erp.requisitions',
            compact('tenant', 'context', 'entry', 'rows', 'lines', 'canOrder', 'showForm', 'warehouses', 'suppliers', 'items'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Tenant $tenant): Response
    {
        $id = $this->access->write($request, function (BusinessDataContext $context, array $sources) use ($request): int {
            $this->requireOrderAccess($context, $sources);
            return $this->requisitions->request($context, $request->validate([
                'request_key' => 'required|uuid',
                'warehouse_id' => 'required|integer|min:1',
                'supplier_id' => 'required|integer|min:1',
                'place_of_supply' => ['required', 'string', Rule::in(array_keys(Gst::STATES))],
                'expected_on' => 'nullable|date_format:Y-m-d',
                'notes' => 'nullable|string|max:1000',
                'lines' => 'required|array|min:1|max:100',
                'lines.*' => 'required|array:item_id,quantity,unit_price',
                'lines.*.item_id' => 'required|integer|min:1|distinct',
                'lines.*.quantity' => 'required',
                'lines.*.unit_price' => 'required',
            ]));
        });

        return $request->expectsJson() ? response()->json(['id' => $id])
            : to_route('admin.business.erp.requisitions.show', [$tenant, $id])->with('success', 'Requisition recorded.');
    }

    public function convert(Request $request, Tenant $tenant, int $record): Response
    {
        $id = $this->access->write($request, function (BusinessDataContext $context, array $sources) use ($record): int {
            $this->requireOrderAccess($context, $sources);
            return $this->requisitions->convert($context, $record);
        });

        return $request->expectsJson() ? response()->json(['purchase_order_id' => $id])
            : to_route('admin.business.purchases.documents.show', [$tenant, 'orders', $id])->with('success', 'Purchase order draft is ready for review.');
    }

    private function requireOrderAccess(BusinessDataContext $context, array $sources): void
    {
        abort_unless($this->access->canOrder($context, $sources) && Schema::hasTable('erp_purchase_requisitions'), 403);
    }
}
