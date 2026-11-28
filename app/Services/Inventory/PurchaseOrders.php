<?php

namespace App\Services\Inventory;

use App\Models\Billing\BillingItem;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class PurchaseOrders
{
    public function __construct(private readonly InventoryAccess $access, private readonly StockLedger $ledger,
        private readonly BillingAmounts $amounts) {}

    public function draft(BusinessDataContext $context, array $data): int
    {
        $warehouse = $this->ledger->warehouse($context, $data['warehouse_id']);
        if ($existing = $this->duplicate($context, 'purchase_orders', $data['request_key'], $warehouse)) {
            return $existing->id;
        }
        $supplier = $this->supplier($context, $data['supplier_id']);
        $lines = $this->pricedLines($context, $supplier, $data, tracked: true);
        $id = DB::table('purchase_orders')->insertGetId([
            ...$this->document($context, $warehouse, $data, 'PO'), ...$this->totals($lines),
            'supplier_id' => $supplier->id, 'supplier_snapshot' => $this->snapshot($supplier), 'status' => 'draft',
            'ordered_on' => today(Gst::TIMEZONE)->toDateString(), 'expected_on' => $data['expected_on'] ?? null,
            'place_of_supply' => $data['place_of_supply'], 'payment_terms' => $data['payment_terms'] ?? $supplier->payment_terms,
        ]);
        DB::table('purchase_order_lines')->insert(array_map(fn ($line) => [...$line, 'order_id' => $id], $lines));

        return $id;
    }

    public function change(BusinessDataContext $context, int $id, string $action): void
    {
        $query = $this->access->records($context, 'purchase_orders')->where('id', $id);
        $order = (clone $query)->lockForUpdate()->first();
        abort_unless($order, 404);
        $this->ledger->warehouse($context, $order->warehouse_id);
        $confirm = $action === 'confirm';
        if (! in_array($order->status, $confirm ? ['draft'] : ['draft', 'confirmed', 'partially_received'], true)) {
            throw ValidationException::withMessages(['order' => 'This action is unavailable in the current order state.']);
        }
        if ($confirm) {
            $this->supplier($context, $order->supplier_id);
        }
        $query->update(['status' => $confirm ? 'confirmed' : 'cancelled', 'updated_at' => now()]);
    }

    public function receive(BusinessDataContext $context, int $id, array $data): int
    {
        $query = $this->access->records($context, 'purchase_orders')->where('id', $id);
        $order = (clone $query)->lockForUpdate()->first();
        abort_unless($order, 404);
        $warehouse = $this->ledger->warehouse($context, $order->warehouse_id);
        if ($existing = $this->duplicate($context, 'purchase_receipts', $data['request_key'], $warehouse)) {
            abort_unless((int) $existing->order_id === $id, 404);

            return $existing->id;
        }
        if (! in_array($order->status, ['confirmed', 'partially_received'], true)) {
            throw ValidationException::withMessages(['order' => 'Only confirmed orders with an outstanding quantity can receive goods.']);
        }
        $lines = DB::table('purchase_order_lines')->where('order_id', $id);
        $orderLines = (clone $lines)->orderBy('item_id')->lockForUpdate()->get()->keyBy('id');
        $receipt = DB::table('purchase_receipts')->insertGetId([
            ...$this->document($context, $warehouse, $data, 'GR'), 'order_id' => $id, 'received_on' => today(Gst::TIMEZONE)->toDateString(),
        ]);
        foreach ($data['lines'] as $input) {
            $line = $orderLines->get($input['line_id']);
            $quantity = $this->ledger->quantity($input['quantity']);
            if (! $line || $quantity + $line->received_milli > $line->quantity_milli) {
                throw ValidationException::withMessages(['lines' => 'Receipt quantity exceeds the outstanding ordered quantity.']);
            }
            $this->ledger->trackedItem($context, $line->item_id, active: false);
            $values = $this->portion($line, $quantity, $line->received_milli, (bool) $line->tax_inclusive);
            $receiptLine = DB::table('purchase_receipt_lines')->insertGetId([
                'tenant_id' => $warehouse->tenant_id, 'order_id' => $id, 'receipt_id' => $receipt, 'order_line_id' => $line->id,
                'quantity_milli' => $quantity, ...$values,
            ]);
            (clone $lines)->where('id', $line->id)->increment('received_milli', $quantity);
            $this->ledger->post($context, $warehouse, $line->item_id, $quantity, 'purchase_receipt', 'receipt', $receipt, $receiptLine,
                $values['taxable_minor'], $data['notes'] ?? null);
        }
        $outstanding = $lines->whereColumn('received_milli', '<', 'quantity_milli')->exists();
        $query->update(['status' => $outstanding ? 'partially_received' : 'received', 'updated_at' => now()]);

        return $receipt;
    }

    public function supplier(BusinessDataContext $context, int $id): stdClass
    {
        $supplier = $this->access->records($context, 'purchase_suppliers', false)->where('active', true)->find($id);
        abort_unless($supplier, 404);

        return $supplier;
    }

    public function snapshot(stdClass $supplier): string
    {
        return json_encode(Arr::only((array) $supplier, ['code', 'name', 'business_name', 'gstin', 'pan', 'billing_address',
            'city', 'state_code', 'postal_code', 'country']), JSON_THROW_ON_ERROR);
    }

    public function pricedLines(BusinessDataContext $context, stdClass $supplier, array $data, bool $tracked): array
    {
        $place = $data['place_of_supply'];
        $branch = $context->requireBranch();
        if (! in_array(strtolower($supplier->country), ['india', 'in'], true) || ! Gst::matchesBranchState($branch->state, $place)) {
            throw ValidationException::withMessages(['place_of_supply' => 'Select a domestic supplier and the receiving branch state.']);
        }
        $items = $context->businessRecords(BillingItem::class)->where('active', true)
            ->whereIn('id', array_column($data['lines'], 'item_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($data['lines'] as $index => $input) {
            $item = $items->get($input['item_id']);
            $field = "lines.$index";
            if (! $item || (bool) $item->track_inventory !== $tracked || ($tracked && $item->type !== 'product')) {
                throw ValidationException::withMessages([$field.'.item_id' => $tracked
                    ? 'Select an active inventory-tracked product.' : 'Tracked products require a posted goods receipt.']);
            }
            $rate = (int) $item->tax_bps;
            if (($item->tax_class === 'taxable') !== ($rate > 0) ||
                ($rate && (! $supplier->gstin || ! Gst::validRegistration($supplier->gstin, (string) $supplier->state_code)
                    || ! Gst::validItemCode($item->hsn_sac, $item->type)))) {
                throw ValidationException::withMessages([$field.'.item_id' => 'Taxable lines require a registered supplier and a valid HSN or SAC and GST classification.']);
            }
            $quantity = $this->ledger->quantity($input['quantity'], $field.'.quantity');
            $price = BillingAmounts::input($input['unit_price'], 2, $field.'.unit_price');
            $discount = BillingAmounts::input($input['discount'] ?? '0', 2, $field.'.discount');
            $kind = $input['discount_type'];
            $inclusive = (bool) ($input['tax_inclusive'] ?? false);
            $lines[] = [
                'tenant_id' => $context->tenant()->id, 'item_id' => $item->id,
                'item_snapshot' => json_encode($item->only(['code', 'name', 'type', 'unit', 'hsn_sac']), JSON_THROW_ON_ERROR),
                'quantity_milli' => $quantity, 'unit_price_minor' => $price, 'discount_type' => $kind, 'discount_input' => $kind === 'none' ? 0 : $discount,
                'tax_class' => $item->tax_class, 'tax_bps' => $rate, 'tax_inclusive' => $inclusive,
                ...$this->amounts->line($quantity, $price, $kind, $discount, $rate, $inclusive,
                    Gst::component($supplier->state_code ?? $place, $place), $field.'.discount'),
            ];
        }

        return $lines;
    }

    public function portion(stdClass $line, int $quantity, int $previous, bool $inclusive): array
    {
        $values = [];
        foreach (BillingAmounts::COMPONENTS as $field) {
            $values[$field] = BillingAmounts::ratio($line->$field, $previous + $quantity, $line->quantity_milli)
                - BillingAmounts::ratio($line->$field, $previous, $line->quantity_milli);
        }
        $tax = $values['cgst_minor'] + $values['sgst_minor'] + $values['utgst_minor'] + $values['igst_minor'];
        $values['total_minor'] = $values['taxable_minor'] + $tax;
        $values['gross_minor'] = $values['taxable_minor'] + $values['discount_minor'] + ($inclusive ? $tax : 0);

        return $values;
    }

    public function totals(array $lines): array
    {
        $totals = array_fill_keys(BillingAmounts::COMPONENTS, 0);
        foreach ($lines as $line) {
            foreach ($totals as $field => $value) {
                $totals[$field] = $value + $line[$field];
            }
        }

        return $totals;
    }

    public function duplicate(BusinessDataContext $context, string $table, string $key, stdClass $warehouse): ?stdClass
    {
        $existing = $this->access->records($context, $table, false)->where('request_key', $key)->first();
        abort_if($existing && (int) $existing->warehouse_id !== $warehouse->id, 404);

        return $existing;
    }

    public function document(BusinessDataContext $context, stdClass $warehouse, array $data, string $kind): array
    {
        return [...$this->ledger->scope($warehouse), 'request_key' => $data['request_key'], 'number' => $this->ledger->next($context, $kind),
            'notes' => $data['notes'] ?? null, 'created_by' => $context->membership->user_id, 'created_at' => now(), 'updated_at' => now()];
    }
}
