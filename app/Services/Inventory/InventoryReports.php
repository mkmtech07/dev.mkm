<?php

namespace App\Services\Inventory;

use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class InventoryReports
{
    public function __construct(private readonly InventoryAccess $access) {}

    public function stock(BusinessDataContext $context, array $filters, bool $costs): Builder
    {
        $balances = $this->access->records($context, 'inventory_balances');
        $this->filter($balances, 'inventory_balances', $filters, ['branch_id', 'warehouse_id', 'item_id']);
        $balances->select('item_id')->selectRaw('SUM(quantity_milli) as quantity')->groupBy('item_id');
        if ($costs) {
            $balances->selectRaw('SUM(value_minor) as value');
        }
        $stock = DB::table('billing_items as i')->where('i.tenant_id', $context->tenant()->id)->where('i.type', 'product')
            ->where('i.track_inventory', true)->leftJoinSub($balances, 's', 's.item_id', '=', 'i.id')
            ->where(fn ($query) => $query->where('i.active', true)->orWhere('s.quantity', '>', 0))
            ->select('i.code', 'i.name', 'i.unit', 'i.reorder_milli')->selectRaw('COALESCE(s.quantity, 0) as quantity_milli');
        $this->filter($stock, 'i', $filters, ['item_id' => 'id']);
        if ($costs) {
            $stock->selectRaw('COALESCE(s.value, 0) as value_minor');
        }
        return match ($filters['view'] ?? 'items') {
            'low' => $stock->where('s.quantity', '>', 0)->whereColumn('s.quantity', '<=', 'i.reorder_milli'),
            'out' => $stock->whereRaw('COALESCE(s.quantity, 0) = 0'),
            default => $stock,
        };
    }

    public function locations(BusinessDataContext $context, array $filters, bool $costs): Builder
    {
        $warehouse = $filters['view'] === 'warehouses';
        $table = 'inventory_balances';
        $rows = $this->access->records($context, $table)->join('billing_items as i', 'i.id', '=', $table.'.item_id')
            ->join('tenant_branches as b', 'b.id', '=', $table.'.branch_id')->where($table.'.quantity_milli', '>', 0)
            ->select('b.name as branch', 'i.code', 'i.name', 'i.unit')->selectRaw('SUM('.$table.'.quantity_milli) as quantity_milli')
            ->groupBy('b.id', 'b.name', 'i.id', 'i.code', 'i.name', 'i.unit');
        if ($warehouse) {
            $rows->join('inventory_warehouses as w', 'w.id', '=', $table.'.warehouse_id')->addSelect('w.name as warehouse')->groupBy('w.id', 'w.name');
        }
        if ($costs) {
            $rows->selectRaw('SUM('.$table.'.value_minor) as value_minor');
        }
        $this->filter($rows, $table, $filters, ['branch_id', 'warehouse_id', 'item_id']);

        return $rows->orderBy('b.name')->orderBy('i.name')->orderBy('i.code')->when($warehouse, fn ($query) => $query->orderBy('w.id'));
    }

    public function movements(BusinessDataContext $context, array $filters, bool $costs): Builder
    {
        $table = 'inventory_movements';
        $rows = $this->access->records($context, $table)
            ->join('billing_items as i', 'i.id', '=', $table.'.item_id')
            ->join('inventory_warehouses as w', 'w.id', '=', $table.'.warehouse_id')
            ->join('tenant_branches as b', 'b.id', '=', $table.'.branch_id')
            ->leftJoin('users as u', 'u.id', '=', $table.'.created_by')
            ->select('i.name', 'i.unit', 'w.name as warehouse', 'b.name as branch', 'u.name as actor',
                $table.'.kind', $table.'.notes', $table.'.reference_type', $table.'.reference_id', $table.'.reference_line_id',
                $table.'.id as movement_id', $table.'.corrects_movement_id',
                $table.'.movement_date', $table.'.quantity_milli', $table.'.before_milli', $table.'.after_milli');
        if ($costs) {
            $rows->addSelect($table.'.unit_cost_minor', $table.'.value_minor');
        }
        $this->filter($rows, $table, $filters, ['branch_id', 'warehouse_id', 'item_id', 'kind'], 'movement_date');

        return $rows->latest($table.'.movement_date')->latest($table.'.id');
    }

    public function transit(BusinessDataContext $context, array $filters, bool $costs): Builder
    {
        $table = 'inventory_transfers';
        $rows = $this->access->transfers($context)->where($table.'.status', 'dispatched')
            ->join('inventory_transfer_lines as l', 'l.transfer_id', '=', $table.'.id')
            ->join('billing_items as i', 'i.id', '=', 'l.item_id')
            ->join('inventory_warehouses as s', 's.id', '=', $table.'.warehouse_id')
            ->join('inventory_warehouses as d', 'd.id', '=', $table.'.destination_warehouse_id')
            ->select($table.'.number', $table.'.dispatched_at', 's.name as source', 'd.name as destination', 'i.name', 'i.unit', 'l.quantity_milli');
        foreach (['branch_id', 'warehouse_id'] as $field) {
            if (isset($filters[$field])) {
                $selected = $this->access->selectedBranches($context);
                $rows->where(fn ($query) => $query
                    ->where(fn ($source) => $source->where($table.'.'.$field, $filters[$field])->whereIn($table.'.branch_id', $selected))
                    ->orWhere(fn ($destination) => $destination->where($table.'.destination_'.$field, $filters[$field])
                        ->whereIn($table.'.destination_branch_id', $selected)));
            }
        }
        $this->filter($rows, 'l', $filters, ['item_id']);
        $this->filter($rows, $table, $filters, [], 'dispatched_at');
        if ($costs) {
            $rows->addSelect('l.dispatched_value_minor as value_minor');
        }

        return $rows->latest($table.'.id')->orderBy('l.id');
    }

    public function purchases(BusinessDataContext $context, array $filters): Builder
    {
        $table = 'purchase_invoices';
        $rows = $this->access->records($context, $table)->join('purchase_suppliers as s', 's.id', '=', $table.'.supplier_id')
            ->join('tenant_branches as b', 'b.id', '=', $table.'.branch_id')
            ->join('inventory_warehouses as w', 'w.id', '=', $table.'.warehouse_id');
        $this->filter($rows, $table, $filters, ['supplier_id', 'branch_id', 'warehouse_id'], 'invoice_date');
        if (isset($filters['item_id'])) {
            $rows->whereExists(DB::table('purchase_invoice_lines as l')->selectRaw('1')->whereColumn('l.invoice_id', $table.'.id')->where('l.item_id', $filters['item_id']));
        }
        if (($filters['view'] ?? '') === 'outstanding') {
            return $rows->where($table.'.balance_minor', '>', 0)->select('s.code', 's.name as supplier')
                ->selectRaw('COUNT(*) as invoices, SUM('.$table.'.balance_minor) as balance_minor')
                ->groupBy('s.id', 's.code', 's.name')->orderBy('s.name')->orderBy('s.code');
        }

        return $rows->select($table.'.number', $table.'.invoice_date', $table.'.supplier_reference', 's.name as supplier',
            'b.name as branch', 'w.name as warehouse', $table.'.taxable_minor', $table.'.total_minor', $table.'.paid_minor',
            $table.'.credited_minor', $table.'.balance_minor')
            ->selectRaw('cgst_minor + sgst_minor + utgst_minor + igst_minor as gst_minor')->latest($table.'.invoice_date')->latest($table.'.id');
    }

    public function dashboard(BusinessDataContext $context, bool $purchases, bool $finance): array
    {
        $stock = $this->stock($context, [], $finance);
        $stockRows = DB::query()->fromSub($stock, 'stock');
        $inventory = (clone $stockRows)->selectRaw('COUNT(*) as tracked, SUM(CASE WHEN quantity_milli > 0 AND quantity_milli <= reorder_milli THEN 1 ELSE 0 END) as low_stock,
            SUM(CASE WHEN quantity_milli = 0 THEN 1 ELSE 0 END) as out_of_stock');
        if ($finance) {
            $inventory->selectRaw('SUM(value_minor) as value_minor');
        }
        $result = (array) $inventory->first();
        $result['units'] = $stockRows->select('unit')->selectRaw('SUM(quantity_milli) as quantity_milli')->groupBy('unit')->orderBy('unit')->get();
        $result['transit'] = DB::query()->fromSub($this->transit($context, [], false)->reorder(), 'transit')
            ->select('unit')->selectRaw('SUM(quantity_milli) as quantity_milli')->groupBy('unit')->orderBy('unit')->get();
        if ($purchases) {
            $result['pending'] = $this->access->records($context, 'purchase_orders')->whereIn('status', ['draft', 'confirmed', 'partially_received'])->count();
            if ($finance) {
                $result['outstanding'] = $this->access->records($context, 'purchase_invoices')->sum('balance_minor');
            }
        }

        return $result;
    }

    private function filter(Builder $query, string $table, array $filters, array $fields, ?string $date = null): void
    {
        foreach ($fields as $key => $column) {
            $key = is_int($key) ? $column : $key;
            if (isset($filters[$key])) {
                $query->where($table.'.'.$column, $filters[$key]);
            }
        }
        if ($date && isset($filters['from'])) {
            $query->whereDate($table.'.'.$date, '>=', $filters['from']);
        }
        if ($date && isset($filters['to'])) {
            $query->whereDate($table.'.'.$date, '<=', $filters['to']);
        }
    }
}
