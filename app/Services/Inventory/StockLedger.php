<?php

namespace App\Services\Inventory;

use App\Models\Billing\BillingItem;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Accounting\OperationalAccounting;
use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Stock writers run inside BusinessWorkspace::writeData, which locks the tenant first. */
class StockLedger
{
    public function __construct(private readonly InventoryAccess $access, private readonly OperationalAccounting $accounting) {}

    public function warehouse(BusinessDataContext $context, ?int $id, bool $otherBranch = false): stdClass
    {
        $query = $this->access->records($context, 'inventory_warehouses', ! $otherBranch)->where('active', true);
        if ($otherBranch) {
            $query->whereIn('branch_id', $this->access->branches($context)->select('tenant_branches.id'));
        }
        $warehouse = $id === null ? $query->where('is_default', true)->first() : $query->find($id);
        if (! $warehouse) {
            throw ValidationException::withMessages(['warehouse_id' => 'Select an eligible active warehouse or configure a default warehouse for this branch.']);
        }

        return $warehouse;
    }

    public function trackedItem(BusinessDataContext $context, int $id, bool $active = true): BillingItem
    {
        $item = $context->businessRecords(BillingItem::class)->where('type', 'product')->where('track_inventory', true)
            ->when($active, fn ($items) => $items->where('active', true))->find($id);
        if (! $item) {
            throw ValidationException::withMessages(['item_id' => 'Select an eligible inventory-tracked product.']);
        }

        return $item;
    }

    public function quantity(mixed $value, string $field = 'quantity'): int
    {
        $quantity = BillingAmounts::input($value, 3, $field, 5);
        if ($quantity <= 0) {
            throw ValidationException::withMessages([$field => 'Enter a positive quantity.']);
        }

        return $quantity;
    }

    public function next(BusinessDataContext $context, string $kind): string
    {
        $scope = ['tenant_id' => $context->tenant()->id, 'kind' => $kind];
        $sequence = DB::table('inventory_sequences')->where($scope);
        $last = (int) $sequence->lockForUpdate()->value('last_number') + 1;
        DB::table('inventory_sequences')->updateOrInsert($scope, ['last_number' => $last]);

        return sprintf('%s-%06d', $kind, $last);
    }

    public function scope(stdClass $warehouse): array
    {
        return ['tenant_id' => $warehouse->tenant_id, 'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id];
    }

    public function assertLocationCanClose(int $tenant, int $branch, ?int $warehouse = null): void
    {
        $location = $warehouse ? 'warehouse_id' : 'branch_id';
        $id = $warehouse ?? $branch;
        if (DB::table('pos_shifts')->where('tenant_id', $tenant)->where($location, $id)->whereNull('closed_at')->exists()) {
            throw ValidationException::withMessages(['status' => 'Close open POS shifts at this location before deactivation.']);
        }
        if (Schema::hasTable('online_orders') && DB::table('online_orders')->where('tenant_id', $tenant)->where($location, $id)
            ->where(function ($orders): void {
                $orders->whereIn('status', ['placed', 'confirmed'])->orWhere('payment_status', 'refund_pending');
                if (Schema::hasTable('online_payment_submissions')) {
                    $orders->orWhere(fn ($closed) => $closed->whereIn('status', ['cancelled', 'expired'])
                        ->where('payment_status', 'partial_refund'))
                        ->orWhereExists(fn ($payments) => $payments->selectRaw('1')->from('online_payment_submissions')
                            ->whereColumn('order_id', 'online_orders.id')->where('status', 'pending'))
                        ->orWhereExists(fn ($returns) => $returns->selectRaw('1')->from('online_return_requests')
                            ->whereColumn('order_id', 'online_orders.id')->whereIn('status', ['requested', 'approved', 'received', 'credited']));
                }
            })->exists()) {
            throw ValidationException::withMessages(['status' => 'Resolve open online orders at this location before deactivation.']);
        }
        $stock = DB::table('inventory_balances')->where('tenant_id', $tenant)->where($location, $id)->where('quantity_milli', '>', 0)->exists();
        $transfers = DB::table('inventory_transfers')->where('tenant_id', $tenant)->whereIn('status', ['draft', 'dispatched'])
            ->where(fn ($query) => $query->where($location, $id)->orWhere('destination_'.$location, $id))->exists();
        $orders = DB::table('purchase_orders')->where('tenant_id', $tenant)->where($location, $id)
            ->whereIn('status', ['draft', 'confirmed', 'partially_received'])->exists();
        $unpaid = DB::table('purchase_invoices')->where('tenant_id', $tenant)->where($location, $id)->where('balance_minor', '>', 0)->exists();
        if ($stock || $transfers || $orders || $unpaid) {
            throw ValidationException::withMessages(['status' => 'Resolve remaining stock, pending transfers or purchase orders, and unpaid purchase invoices before deactivation.']);
        }
    }

    public function post(BusinessDataContext $context, stdClass $warehouse, int $item, int $quantity, string $kind,
        string $document, int $reference, int $line, ?int $incomingValue = null, ?string $notes = null, ?int $correctsMovement = null): int
    {
        $scope = [...$this->scope($warehouse), 'item_id' => $item];
        $balances = DB::table('inventory_balances')->where($scope);
        $balance = $balances->lockForUpdate()->first();
        $before = (int) ($balance->quantity_milli ?? 0);
        $value = (int) ($balance->value_minor ?? 0);
        $after = $before + $quantity;
        $available = $quantity < 0
            ? $before - AvailableStock::reserved($warehouse->tenant_id, $warehouse->id, $item)
            : $before;
        if ($quantity < 0 && -$quantity > $available) {
            $code = $context->businessRecords(BillingItem::class)->findOrFail($item)->code;
            throw ValidationException::withMessages(['quantity' => 'Insufficient stock for '.$code.' in '.$warehouse->code.'. Available: '.BillingAmounts::format($available, 3).'.']);
        }
        $movementValue = $quantity < 0
            ? -BillingAmounts::ratio($value, -$quantity, $before)
            : ($incomingValue ?? ($before > 0 ? BillingAmounts::ratio($value, $quantity, $before) : 0));
        $newBalance = ['quantity_milli' => $after, 'value_minor' => $value + $movementValue];
        if ($balance) {
            $balances->update($newBalance);
        } else {
            DB::table('inventory_balances')->insert([...$scope, ...$newBalance]);
        }
        $date = today(Gst::TIMEZONE)->toDateString();
        $movement = DB::table('inventory_movements')->insertGetId([
            ...$scope, 'kind' => $kind, 'reference_type' => $document, 'reference_id' => $reference, 'reference_line_id' => $line,
            'corrects_movement_id' => $correctsMovement,
            'quantity_milli' => $quantity, 'before_milli' => $before, 'after_milli' => $after,
            'value_minor' => $movementValue, 'unit_cost_minor' => BillingAmounts::ratio(abs($movementValue), 1000, abs($quantity)),
            'movement_date' => $date, 'created_at' => now(),
            'created_by' => $context->membership->user_id, 'notes' => $notes,
        ]);
        $this->accounting->stock($context, $movement, $kind, $date, abs($movementValue), $reference);

        return abs($movementValue);
    }
}
