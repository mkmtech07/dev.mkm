<?php

namespace App\Services\Erp;

use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\PurchaseOrders;
use App\Services\Inventory\StockLedger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PurchaseRequisitions
{
    private const TABLE = 'erp_purchase_requisitions';
    private const LINES = 'erp_purchase_requisition_lines';

    public function __construct(
        private readonly InventoryAccess $inventory,
        private readonly StockLedger $stock,
        private readonly PurchaseOrders $orders,
    ) {}

    public function records(BusinessDataContext $context): Builder
    {
        return $this->inventory->records($context, self::TABLE)
            ->join('inventory_warehouses as warehouse', 'warehouse.id', '=', self::TABLE.'.warehouse_id')
            ->join('purchase_suppliers as supplier', 'supplier.id', '=', self::TABLE.'.supplier_id')
            ->select(self::TABLE.'.id', self::TABLE.'.branch_id', self::TABLE.'.warehouse_id', self::TABLE.'.purchase_order_id',
                self::TABLE.'.expected_on', self::TABLE.'.notes', self::TABLE.'.created_at', self::TABLE.'.converted_at',
                'warehouse.name as warehouse', 'supplier.name as supplier');
    }

    public function lines(BusinessDataContext $context, int $id): Builder
    {
        return DB::table(self::LINES.' as line')->where('line.tenant_id', $context->tenant()->id)->where('line.requisition_id', $id)
            ->join('billing_items as item', 'item.id', '=', 'line.item_id')->orderBy('line.id')
            ->select('item.name', 'item.code', 'item.unit', 'line.item_id', 'line.quantity_milli', 'line.unit_price_minor');
    }

    public function request(BusinessDataContext $context, array $data): int
    {
        $tenant = $context->tenant()->id;
        $expected = $data['expected_on'] ?? null;
        $header = ['warehouse_id' => (int) $data['warehouse_id'], 'supplier_id' => (int) $data['supplier_id'],
            'place_of_supply' => $data['place_of_supply'], 'expected_on' => $expected, 'notes' => $data['notes'] ?? null];
        $lines = [];
        foreach ($data['lines'] as $index => $line) {
            $lines[] = [
                'item_id' => (int) $line['item_id'],
                'quantity_milli' => $this->stock->quantity($line['quantity'], "lines.$index.quantity"),
                'unit_price_minor' => BillingAmounts::input($line['unit_price'], 2, "lines.$index.unit_price"),
            ];
        }
        $hash = hash('sha256', json_encode([$header, $lines], JSON_THROW_ON_ERROR));
        $existing = $this->inventory->records($context, self::TABLE, false)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless($existing->branch_id === $context->requireBranch()->id && $existing->requested_by === $context->membership->user_id, 404);
            abort_unless(hash_equals($existing->request_hash, $hash), 409, 'This request key was used for a different requisition.');

            return $existing->id;
        }
        if ($expected && $expected < today(Gst::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages(['expected_on' => 'Enter a requested date from today onward.']);
        }

        $warehouse = $this->stock->warehouse($context, $header['warehouse_id']);
        $supplier = $this->orders->supplier($context, $header['supplier_id']);
        $this->orders->pricedLines($context, $supplier, [...$header, 'lines' => $this->orderLines($lines)], tracked: true);
        $id = DB::table(self::TABLE)->insertGetId([
            ...$header, ...$this->stock->scope($warehouse), 'request_key' => $data['request_key'], 'request_hash' => $hash,
            'conversion_key' => (string) Str::uuid(), 'requested_by' => $context->membership->user_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table(self::LINES)->insert(array_map(fn (array $line) => [...$line, 'tenant_id' => $tenant, 'requisition_id' => $id], $lines));

        return $id;
    }

    public function convert(BusinessDataContext $context, int $id): int
    {
        $rows = $this->inventory->records($context, self::TABLE)->where('id', $id);
        $requisition = (clone $rows)->lockForUpdate()->first() ?? abort(404);
        if ($requisition->purchase_order_id) {
            return $requisition->purchase_order_id;
        }

        $lines = $this->lines($context, $id)->get()->map(fn ($row) => (array) $row)->all();
        abort_unless($lines, 409, 'This requisition has no lines to convert.');
        $today = today(Gst::TIMEZONE)->toDateString();
        $order = $this->orders->draft($context, [
            'request_key' => $requisition->conversion_key, 'warehouse_id' => $requisition->warehouse_id,
            'supplier_id' => $requisition->supplier_id, 'notes' => $requisition->notes,
            'place_of_supply' => $requisition->place_of_supply,
            'expected_on' => $requisition->expected_on >= $today ? $requisition->expected_on : null,
            'lines' => $this->orderLines($lines),
        ]);
        $rows->update(['purchase_order_id' => $order, 'converted_by' => $context->membership->user_id, 'converted_at' => now(), 'updated_at' => now()]);

        return $order;
    }

    private function orderLines(array $lines): array
    {
        return array_map(fn (array $line) => [
            'item_id' => $line['item_id'],
            'quantity' => BillingAmounts::format($line['quantity_milli'], 3),
            'unit_price' => BillingAmounts::format($line['unit_price_minor']),
            'discount_type' => 'none',
        ], $lines);
    }
}
