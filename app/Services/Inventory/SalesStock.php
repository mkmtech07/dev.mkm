<?php

namespace App\Services\Inventory;

use App\Models\Billing\BillingItem;
use App\Models\Billing\SalesInvoice;
use App\Services\Billing\BillingAmounts;
use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesStock
{
    public function __construct(private readonly InventoryAccess $access, private readonly StockLedger $ledger) {}

    public function issue(BusinessDataContext $context, SalesInvoice $invoice, ?int $warehouseId, bool $requireStockPosting = false): void
    {
        if (! $requireStockPosting && ! $this->access->enabled($context)) {
            if (AvailableStock::reservations($context->tenant()->id)
                ->whereIn('item_id', $invoice->lines()->select('item_id'))->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Resolve online stock reservations or restore Inventory access before issuing this invoice.']);
            }
            return;
        }
        $lines = $invoice->lines()->whereIn('item_id', $context->businessRecords(BillingItem::class)
            ->where('track_inventory', true)->where('type', 'product')->select('billing_items.id'))->orderBy('item_id')->orderBy('id')->get();
        if ($lines->isEmpty()) {
            return;
        }
        foreach ($lines as $line) {
            if ($line->item_snapshot['type'] !== 'product') {
                throw ValidationException::withMessages(['invoice' => 'An item changed from a service to a tracked product. Review and save this draft before issuing it.']);
            }
        }
        $warehouse = $this->ledger->warehouse($context, $warehouseId);
        foreach ($lines as $line) {
            $this->ledger->post($context, $warehouse, $line->item_id, -$line->quantity_milli, 'sale', 'sales_invoice', $invoice->id, $line->id);
        }
    }

    public function sold(BusinessDataContext $context, int $invoiceId): \Illuminate\Database\Query\Builder
    {
        return $this->access->records($context, 'inventory_movements')->where('kind', 'sale')
            ->where('reference_type', 'sales_invoice')->where('reference_id', $invoiceId);
    }

    public function restock(BusinessDataContext $context, SalesInvoice $invoice, array $data): int
    {
        $warehouse = $this->ledger->warehouse($context, $data['warehouse_id']);
        $existing = $this->access->records($context, 'inventory_sales_returns', false)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless((int) $existing->invoice_id === $invoice->id && (int) $existing->warehouse_id === $warehouse->id, 404);

            return (int) $existing->id;
        }
        $sales = $this->sold($context, $invoice->id)->get()->keyBy('reference_line_id');
        $id = DB::table('inventory_sales_returns')->insertGetId([
            ...$this->ledger->scope($warehouse), 'invoice_id' => $invoice->id, 'request_key' => $data['request_key'],
            'number' => $this->ledger->next($context, 'SR'), 'notes' => $data['notes'],
            'created_by' => $context->membership->user_id, 'created_at' => now(),
        ]);
        foreach ($data['lines'] as $line) {
            $quantity = $this->ledger->quantity($line['quantity']);
            $sale = $sales->get($line['line_id']);
            $returned = DB::table('inventory_sales_return_lines')->where('invoice_line_id', $line['line_id'])
                ->selectRaw('COALESCE(SUM(quantity_milli), 0) as quantity, COALESCE(SUM(value_minor), 0) as value')->first();
            if (! $sale || $quantity + $returned->quantity > -$sale->quantity_milli) {
                throw ValidationException::withMessages(['lines' => 'Return quantities must fit the remaining physical stock deducted on the original invoice line.']);
            }
            $value = BillingAmounts::ratio(-$sale->value_minor, $quantity + $returned->quantity, -$sale->quantity_milli) - $returned->value;
            $returnLine = DB::table('inventory_sales_return_lines')->insertGetId([
                'tenant_id' => $warehouse->tenant_id, 'invoice_id' => $invoice->id, 'return_id' => $id,
                'invoice_line_id' => $line['line_id'], 'quantity_milli' => $quantity, 'value_minor' => $value,
            ]);
            $this->ledger->post($context, $warehouse, $sale->item_id, $quantity, 'sales_return', 'sales_return', $id, $returnLine, $value, $data['notes']);
        }

        return $id;
    }
}
