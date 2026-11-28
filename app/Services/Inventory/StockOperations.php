<?php

namespace App\Services\Inventory;

use App\Services\Billing\BillingAmounts;
use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOperations
{
    public const ADJUSTMENTS = ['opening' => 'Opening stock', 'damaged' => 'Damaged stock', 'lost' => 'Lost stock',
        'physical' => 'Physical stock correction', 'other' => 'Other documented adjustment'];

    public function __construct(private readonly InventoryAccess $access, private readonly StockLedger $ledger) {}

    public function adjust(BusinessDataContext $context, array $data): void
    {
        $warehouse = $this->ledger->warehouse($context, $data['warehouse_id']);
        $existing = $this->access->records($context, 'inventory_adjustments', false)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless((int) $existing->warehouse_id === $warehouse->id, 404);

            return;
        }
        $item = $this->ledger->trackedItem($context, $data['item_id'], active: $data['direction'] === 'increase');
        $quantity = $this->ledger->quantity($data['quantity']);
        $increase = $data['direction'] === 'increase';
        $opening = $data['reason'] === 'opening';
        if (($opening && ! $increase) || ($increase && in_array($data['reason'], ['damaged', 'lost'], true))) {
            throw ValidationException::withMessages(['direction' => 'Opening stock requires an increase. Damaged or lost stock requires a decrease.']);
        }
        if ($opening && $this->access->records($context, 'inventory_movements')->where('warehouse_id', $warehouse->id)->where('item_id', $item->id)->exists()) {
            throw ValidationException::withMessages(['reason' => 'This product already has warehouse movement history. Use a documented adjustment.']);
        }
        $corrects = $data['corrects_movement_id'] ?? null;
        if ($corrects && ($opening || ! $this->access->records($context, 'inventory_movements')->where('id', $corrects)
            ->where('warehouse_id', $warehouse->id)->where('item_id', $item->id)->exists())) {
            throw ValidationException::withMessages(['corrects_movement_id' => 'Choose an earlier movement for this warehouse and item on a stock correction.']);
        }
        $cost = null;
        if ($opening && ! isset($data['unit_cost'])) {
            throw ValidationException::withMessages(['unit_cost' => 'Enter the opening unit cost. Zero is accepted.']);
        }
        if ($increase && isset($data['unit_cost'])) {
            $cost = BillingAmounts::ratio($quantity, BillingAmounts::input($data['unit_cost'], 2, 'unit_cost'), 1000);
        }
        $id = DB::table('inventory_adjustments')->insertGetId([
            ...$this->ledger->scope($warehouse), 'item_id' => $item->id, 'request_key' => $data['request_key'],
            'created_by' => $context->membership->user_id, 'created_at' => now(), 'notes' => $data['notes'], 'reason' => $data['reason'],
        ]);
        $kind = $opening ? 'opening' : ($increase ? 'adjustment_in' : 'adjustment_out');
        $this->ledger->post($context, $warehouse, $item->id, $increase ? $quantity : -$quantity, $kind, 'adjustment',
            $id, 0, $cost, $data['notes'], $corrects);
    }

    public function draftTransfer(BusinessDataContext $context, array $data): int
    {
        $source = $this->ledger->warehouse($context, $data['warehouse_id']);
        $destination = $this->ledger->warehouse($context, $data['destination_warehouse_id'], otherBranch: true);
        if ($source->id === $destination->id) {
            throw ValidationException::withMessages(['destination_warehouse_id' => 'Select a different destination warehouse.']);
        }
        $existing = $this->access->records($context, 'inventory_transfers', false)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless((int) $existing->warehouse_id === $source->id, 404);

            return $existing->id;
        }
        $id = DB::table('inventory_transfers')->insertGetId([
            ...$this->ledger->scope($source), 'request_key' => $data['request_key'], 'number' => $this->ledger->next($context, 'TR'),
            'destination_branch_id' => $destination->branch_id, 'destination_warehouse_id' => $destination->id,
            'status' => 'draft', 'notes' => $data['notes'] ?? null, 'created_by' => $context->membership->user_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($data['lines'] as $line) {
            $item = $this->ledger->trackedItem($context, $line['item_id'], active: false);
            DB::table('inventory_transfer_lines')->insert(['tenant_id' => $source->tenant_id, 'transfer_id' => $id,
                'item_id' => $item->id, 'quantity_milli' => $this->ledger->quantity($line['quantity'])]);
        }

        return $id;
    }

    public function transfer(BusinessDataContext $context, int $id, string $action): void
    {
        $query = $this->access->transfers($context)->where('id', $id);
        $transfer = (clone $query)->lockForUpdate()->first();
        abort_unless($transfer, 404);
        $receive = $action === 'receive';
        $cancel = $action === 'cancel';
        $branch = $context->requireBranch()->id;
        abort_unless($branch === (int) ($receive ? $transfer->destination_branch_id : $transfer->branch_id), 403);
        $warehouse = $this->ledger->warehouse($context, $receive ? $transfer->destination_warehouse_id : $transfer->warehouse_id);
        if ($transfer->status !== ($receive ? 'dispatched' : 'draft')) {
            throw ValidationException::withMessages(['transfer' => 'This action is unavailable in the current transfer state.']);
        }
        if (! $receive && ! $cancel) {
            $this->ledger->warehouse($context, $transfer->destination_warehouse_id, otherBranch: true);
        }
        $change = ['updated_at' => now()];
        if ($cancel) {
            $query->update([...$change, 'status' => 'cancelled']);

            return;
        }
        $lines = DB::table('inventory_transfer_lines')->where('transfer_id', $id)->orderBy('item_id')->get();
        foreach ($lines as $line) {
            $value = $this->ledger->post($context, $warehouse, $line->item_id, $receive ? $line->quantity_milli : -$line->quantity_milli,
                $receive ? 'transfer_in' : 'transfer_out', 'transfer', $id, $line->id, $line->dispatched_value_minor, $transfer->notes);
            if (! $receive) {
                DB::table('inventory_transfer_lines')->where('id', $line->id)->update(['dispatched_value_minor' => $value]);
            }
        }
        $state = $receive ? 'received' : 'dispatched';
        $query->update([...$change, 'status' => $state, $state.'_at' => now(), $state.'_by' => $context->membership->user_id]);
    }
}
