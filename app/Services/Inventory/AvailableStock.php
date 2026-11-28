<?php

namespace App\Services\Inventory;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class AvailableStock
{
    public static function reservations(int $tenant): Builder
    {
        return DB::table('online_stock_reservations')->where('tenant_id', $tenant)->where('status', 'active');
    }

    public static function reserved(int $tenant, int $warehouse, int $item): int
    {
        return (int) self::reservations($tenant)->where('warehouse_id', $warehouse)->where('item_id', $item)->sum('quantity_milli');
    }

    public static function catalog(Builder $query, int $tenant, int $warehouse): Builder
    {
        $held = self::reservations($tenant)->where('warehouse_id', $warehouse)->groupBy('item_id')
            ->selectRaw('item_id, SUM(quantity_milli) AS held_milli');

        return $query
            ->leftJoin('inventory_balances as stock', function (JoinClause $join) use ($warehouse): void {
                $join->on('stock.item_id', '=', 'billing_items.id')->on('stock.tenant_id', '=', 'billing_items.tenant_id')
                    ->where('stock.warehouse_id', $warehouse);
            })
            ->leftJoinSub($held, 'held', 'held.item_id', '=', 'billing_items.id')
            ->selectRaw('CASE WHEN billing_items.track_inventory AND billing_items.type = ?
                THEN COALESCE(stock.quantity_milli, 0) - COALESCE(held.held_milli, 0) ELSE NULL END AS available_milli', ['product']);
    }
}
