<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Billing\SalesInvoice;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\SalesStock;
use App\Services\Inventory\StockOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __construct(private readonly InventoryAccess $access, private readonly StockOperations $operations) {}

    public function adjustments(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'history');
        $rows = $this->access->records($context, 'inventory_adjustments')
            ->join('inventory_movements as m', fn ($join) => $join->on('m.tenant_id', '=', 'inventory_adjustments.tenant_id')
                ->on('m.reference_id', '=', 'inventory_adjustments.id')->where('m.reference_type', 'adjustment'))
            ->join('billing_items as i', 'i.id', '=', 'inventory_adjustments.item_id')
            ->join('inventory_warehouses as w', 'w.id', '=', 'inventory_adjustments.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'inventory_adjustments.created_by')
            ->latest('inventory_adjustments.id')->paginate(20, ['i.name as item', 'w.name as warehouse', 'u.name as actor',
                'inventory_adjustments.reason', 'inventory_adjustments.notes', 'm.movement_date', 'm.before_milli', 'm.after_milli', 'm.corrects_movement_id']);

        return view('admin.business.inventory.adjustments', [
            ...$this->formData($context), 'tenant' => $tenant, 'rows' => $rows, 'reasons' => StockOperations::ADJUSTMENTS,
            'canOperate' => $context->branch && $this->access->allows($context, 'operate'),
        ]);
    }

    public function adjust(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'operate', function (BusinessDataContext $context) use ($request) {
            $this->operations->adjust($context, $request->validate([
                'warehouse_id' => ['required', 'integer', 'min:1'], 'item_id' => ['required', 'integer', 'min:1'],
                'request_key' => ['required', 'uuid'], 'quantity' => ['required'],
                'direction' => ['required', Rule::in(['increase', 'decrease'])],
                'reason' => ['required', Rule::in(array_keys(StockOperations::ADJUSTMENTS))],
                'notes' => ['required', 'string', 'max:1000'], 'unit_cost' => ['nullable'],
                'corrects_movement_id' => ['nullable', 'integer', 'min:1'],
            ]));
        });

        return to_route('admin.business.inventory.adjustments.index', $tenant)->with('success', 'Adjustment posted.');
    }

    public function transfers(Request $request, Tenant $tenant, ?int $record = null): View
    {
        $context = $this->access->context($request, 'history');
        $query = $this->access->transfers($context)
            ->join('inventory_warehouses as src', 'src.id', '=', 'inventory_transfers.warehouse_id')
            ->join('inventory_warehouses as dst', 'dst.id', '=', 'inventory_transfers.destination_warehouse_id')
            ->join('tenant_branches as sb', 'sb.id', '=', 'inventory_transfers.branch_id')
            ->join('tenant_branches as db', 'db.id', '=', 'inventory_transfers.destination_branch_id')
            ->leftJoin('users as creator', 'creator.id', '=', 'inventory_transfers.created_by')
            ->leftJoin('users as dispatcher', 'dispatcher.id', '=', 'inventory_transfers.dispatched_by')
            ->leftJoin('users as receiver', 'receiver.id', '=', 'inventory_transfers.received_by')
            ->select('inventory_transfers.*', 'src.name as source', 'dst.name as destination', 'sb.name as source_branch',
                'db.name as destination_branch', 'creator.name as creator', 'dispatcher.name as dispatcher', 'receiver.name as receiver');
        $transfer = $record ? (clone $query)->where('inventory_transfers.id', $record)->first() : null;
        abort_if($record && ! $transfer, 404);
        $lines = $transfer ? DB::table('inventory_transfer_lines as l')->join('billing_items as i', 'i.id', '=', 'l.item_id')
            ->where('transfer_id', $record)->get(['i.name', 'i.unit', 'l.quantity_milli']) : collect();
        $destinations = $this->access->records($context, 'inventory_warehouses', false)
            ->whereIn('branch_id', $this->access->branches($context)->select('tenant_branches.id'))->where('active', true)
            ->join('tenant_branches as b', 'b.id', '=', 'inventory_warehouses.branch_id')
            ->orderBy('b.name')->orderBy('inventory_warehouses.name')->get(['inventory_warehouses.id', 'inventory_warehouses.name', 'b.name as branch']);
        $rows = $query->latest('inventory_transfers.id')->paginate(20);

        return view('admin.business.inventory.transfers', [...$this->formData($context), 'tenant' => $tenant,
            'transfer' => $transfer, 'lines' => $lines, 'destinations' => $destinations, 'rows' => $rows, 'branch' => $context->branch,
            'canOperate' => $context->branch && $this->access->allows($context, 'operate')]);
    }

    public function draftTransfer(Request $request, Tenant $tenant): RedirectResponse
    {
        $id = $this->access->write($request, 'operate', fn (BusinessDataContext $context) => $this->operations->draftTransfer($context,
            $request->validate([
                'warehouse_id' => ['required', 'integer', 'min:1'], 'destination_warehouse_id' => ['required', 'integer', 'min:1'],
                'request_key' => ['required', 'uuid'], 'notes' => ['nullable', 'string', 'max:1000'],
                'lines' => ['required', 'array', 'min:1', 'max:100'], 'lines.*.item_id' => ['required', 'integer', 'min:1', 'distinct'],
                'lines.*.quantity' => ['required'],
            ])));

        return to_route('admin.business.inventory.transfers.show', [$tenant, $id])->with('success', 'Transfer draft saved.');
    }

    public function transferAction(Request $request, Tenant $tenant, int $record, string $action): RedirectResponse
    {
        $this->access->write($request, 'operate', fn (BusinessDataContext $context) => $this->operations->transfer($context, $record, $action));

        return to_route('admin.business.inventory.transfers.show', [$tenant, $record])->with('success', 'Transfer updated.');
    }

    public function restock(Request $request, Tenant $tenant, int $record, SalesStock $sales): RedirectResponse
    {
        $this->access->write($request, 'operate', function (BusinessDataContext $context) use ($request, $record, $sales) {
            abort_unless($this->access->enabled($context, 'billing'), 403);
            $invoice = $context->branchRecords(SalesInvoice::class)->where('status', 'issued')->lockForUpdate()->findOrFail($record);
            abort_if(DB::table('pos_transactions')->where('invoice_id', $invoice->id)->exists(),
                403, 'Use the original POS transaction for physical returns.');
            abort_if(DB::table('online_orders')->where('tenant_id', $invoice->tenant_id)->where('invoice_id', $invoice->id)->exists(),
                403, 'Use the original online order for physical returns.');
            $sales->restock($context, $invoice, $request->validate([
                'warehouse_id' => ['required', 'integer', 'min:1'], 'request_key' => ['required', 'uuid'], 'notes' => ['required', 'string', 'max:1000'],
                'lines' => ['required', 'array', 'min:1', 'max:100'], 'lines.*.line_id' => ['required', 'integer', 'min:1', 'distinct'],
                'lines.*.quantity' => ['required'],
            ]));
        });

        return to_route('admin.business.billing.invoices.show', [$tenant, $record])->with('success', 'Physical sales return posted.');
    }

    private function formData(BusinessDataContext $context): array
    {
        return [
            'warehouses' => $this->access->records($context, 'inventory_warehouses')->where('active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']),
            'items' => $context->businessRecords(BillingItem::class)->where('type', 'product')->where('track_inventory', true)
                ->orderBy('name')->get(['id', 'name', 'code', 'unit', 'active']),
        ];
    }
}
