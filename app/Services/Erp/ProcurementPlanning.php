<?php

namespace App\Services\Erp;

use App\Services\BusinessDataContext;
use App\Services\Inventory\AvailableStock;
use App\Services\Inventory\InventoryAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ProcurementPlanning
{
    public function __construct(private readonly InventoryAccess $inventory) {}

    public function warehouses(BusinessDataContext $context): Builder
    {
        return $this->inventory->records($context, 'inventory_warehouses')->where('active', true)->orderByDesc('is_default')->orderBy('name')->orderBy('id');
    }

    public function rows(BusinessDataContext $context, stdClass $warehouse): Builder
    {
        $tenant = $context->tenant()->id;
        $orders = $this->inventory->records($context, 'purchase_orders')->where('purchase_orders.warehouse_id', $warehouse->id)
            ->whereIn('purchase_orders.status', ['confirmed', 'partially_received'])
            ->join('purchase_order_lines as line', 'line.order_id', '=', 'purchase_orders.id')->groupBy('line.item_id')
            ->selectRaw('line.item_id, SUM(CAST(line.quantity_milli AS SIGNED) - CAST(line.received_milli AS SIGNED)) AS ordered_milli');
        $transfers = $this->inventory->records($context, 'inventory_transfers', false)
            ->where('destination_warehouse_id', $warehouse->id)->where('destination_branch_id', $warehouse->branch_id)->where('status', 'dispatched')
            ->join('inventory_transfer_lines as line', 'line.transfer_id', '=', 'inventory_transfers.id')
            ->groupBy('line.item_id')->selectRaw('line.item_id, SUM(line.quantity_milli) AS transfer_milli');
        $held = AvailableStock::reservations($tenant)->where('warehouse_id', $warehouse->id)
            ->groupBy('item_id')->selectRaw('item_id, SUM(quantity_milli) AS reserved_milli');
        $stock = DB::table('billing_items as item')->where('item.tenant_id', $tenant)->where('item.active', true)
            ->where('item.track_inventory', true)->where('item.type', 'product')
            ->leftJoin('inventory_balances as balance', fn ($join) => $join->on('balance.tenant_id', '=', 'item.tenant_id')
                ->on('balance.item_id', '=', 'item.id')->where('balance.warehouse_id', $warehouse->id))
            ->leftJoinSub($orders, 'incoming_purchase', 'incoming_purchase.item_id', '=', 'item.id')
            ->leftJoinSub($transfers, 'incoming_transfer', 'incoming_transfer.item_id', '=', 'item.id')
            ->leftJoinSub($held, 'held', 'held.item_id', '=', 'item.id')
            ->select('item.id', 'item.code', 'item.name', 'item.unit')
            ->selectRaw('CAST(item.reorder_milli AS SIGNED) AS reorder_milli,
                COALESCE(balance.quantity_milli, 0) AS stock_milli, COALESCE(held.reserved_milli, 0) AS reserved_milli,
                CAST(COALESCE(balance.quantity_milli, 0) AS SIGNED) - CAST(COALESCE(held.reserved_milli, 0) AS SIGNED) AS available_milli,
                CAST(COALESCE(incoming_purchase.ordered_milli, 0) AS SIGNED) AS ordered_milli,
                CAST(COALESCE(incoming_transfer.transfer_milli, 0) AS SIGNED) AS transfer_milli');
        $projection = DB::query()->fromSub($stock, 'supply')->select('supply.*')
            ->selectRaw('available_milli + ordered_milli + transfer_milli AS projected_milli');

        return DB::query()->fromSub($projection, 'projection')->select('projection.*')
            ->selectRaw('CASE WHEN projected_milli < reorder_milli THEN reorder_milli - projected_milli ELSE 0 END AS suggested_milli');
    }
}
