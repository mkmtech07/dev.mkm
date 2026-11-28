<?php

namespace App\Services\Inventory;

use App\Services\Accounting\OperationalAccounting;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class PurchaseAccounts
{
    public function __construct(private readonly InventoryAccess $access, private readonly StockLedger $ledger,
        private readonly PurchaseOrders $orders, private readonly OperationalAccounting $accounting) {}

    public function invoice(BusinessDataContext $context, array $data): int
    {
        $receipt = isset($data['receipt_id']) ? $this->find($context, 'purchase_receipts', $data['receipt_id']) : null;
        $warehouse = $this->ledger->warehouse($context, $receipt->warehouse_id ?? $data['warehouse_id'] ?? null);
        if ($existing = $this->orders->duplicate($context, 'purchase_invoices', $data['request_key'], $warehouse)) {
            abort_unless($existing->receipt_id === $receipt?->id, 404);

            return $existing->id;
        }
        $returns = null;
        if ($receipt) {
            if ($this->access->records($context, 'purchase_invoices')->where('receipt_id', $receipt->id)->exists()) {
                throw ValidationException::withMessages(['receipt_id' => 'This receipt already has a purchase invoice.']);
            }
            $order = $this->find($context, 'purchase_orders', $receipt->order_id);
            $supplierId = $order->supplier_id;
            $snapshot = $order->supplier_snapshot;
            $place = $order->place_of_supply;
            $lines = $this->receiptInvoiceLines($receipt);
            $returns = $this->access->records($context, 'purchase_returns')->where('receipt_id', $receipt->id)->whereNull('invoice_id');
        } else {
            $supplier = $this->orders->supplier($context, $data['supplier_id']);
            $supplierId = $supplier->id;
            $snapshot = $this->orders->snapshot($supplier);
            $place = $data['place_of_supply'];
            $lines = $this->orders->pricedLines($context, $supplier, $data, tracked: false);
        }
        $reference = mb_strtoupper($data['supplier_reference']);
        if ($this->access->records($context, 'purchase_invoices', false)->where('supplier_id', $supplierId)
            ->whereRaw('UPPER(supplier_reference) = ?', [$reference])->exists()) {
            throw ValidationException::withMessages(['supplier_reference' => 'This invoice reference already exists for the supplier.']);
        }
        if (DB::table('accounting_documents')->where('tenant_id', $context->tenant()->id)->where('supplier_id', $supplierId)
            ->where('reference', $reference)->where('kind', 'expense')->whereIn('status', ['draft', 'posted'])->exists()) {
            throw ValidationException::withMessages(['supplier_reference' => 'This supplier reference is already recorded as an operating expense. Resolve that record first.']);
        }
        $totals = $this->orders->totals($lines);
        $credited = (int) ($returns?->sum('total_minor') ?? 0);
        $id = DB::table('purchase_invoices')->insertGetId([
            ...$this->orders->document($context, $warehouse, $data, 'PI'), ...$totals,
            'supplier_id' => $supplierId, 'order_id' => $receipt->order_id ?? null, 'receipt_id' => $receipt?->id,
            'supplier_reference' => $reference, 'invoice_date' => $data['invoice_date'], 'supplier_snapshot' => $snapshot,
            'place_of_supply' => $place, ...$this->balance($totals['total_minor'], 0, $credited),
        ]);
        DB::table('purchase_invoice_lines')->insert(array_map(fn (array $line) => [...$line, 'invoice_id' => $id], $lines));
        $this->accounting->purchaseInvoice($context, $id, $data['invoice_date'], $supplierId, $totals, $receipt, $returns ? clone $returns : null);
        $returns?->update(['invoice_id' => $id, 'applied_minor' => DB::raw('total_minor'), 'updated_at' => now()]);

        return $id;
    }

    public function payment(BusinessDataContext $context, int $id, array $data): void
    {
        $invoice = $this->find($context, 'purchase_invoices', $id);
        $warehouse = $this->ledger->warehouse($context, $invoice->warehouse_id);
        if ($existing = $this->orders->duplicate($context, 'purchase_payments', $data['request_key'], $warehouse)) {
            abort_unless((int) $existing->invoice_id === $id, 404);

            return;
        }
        $amount = BillingAmounts::input($data['amount'], 2, 'amount');
        if ($amount <= 0 || $amount > $invoice->balance_minor || $data['paid_on'] < $invoice->invoice_date) {
            throw ValidationException::withMessages(['amount' => 'Enter a positive amount within the outstanding balance and a date on or after the invoice date.']);
        }
        $reference = isset($data['reference']) ? mb_strtoupper($data['reference']) : null;
        if ($reference && $this->access->records($context, 'purchase_payments')->where('invoice_id', $id)
            ->where('method', $data['method'])->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['reference' => 'This payment reference already exists for the invoice and method.']);
        }
        $payment = DB::table('purchase_payments')->insertGetId([
            ...$this->orders->document($context, $warehouse, $data, 'PP'), 'invoice_id' => $id,
            'amount_minor' => $amount, 'paid_on' => $data['paid_on'], 'method' => $data['method'], 'reference' => $reference,
        ]);
        $this->updateBalance($context, $invoice, $invoice->paid_minor + $amount, $invoice->credited_minor);
        $this->accounting->supplierPayment($context, $payment, $data['paid_on'], $invoice->supplier_id, $data['method'], $amount);
    }

    public function returnGoods(BusinessDataContext $context, int $id, array $data): int
    {
        $receipt = $this->find($context, 'purchase_receipts', $id);
        $warehouse = $this->ledger->warehouse($context, $receipt->warehouse_id);
        if ($existing = $this->orders->duplicate($context, 'purchase_returns', $data['request_key'], $warehouse)) {
            abort_unless((int) $existing->receipt_id === $id, 404);

            return $existing->id;
        }
        $invoice = $this->access->records($context, 'purchase_invoices')->where('receipt_id', $id)->lockForUpdate()->first();
        $receiptLines = DB::table('purchase_receipt_lines as rl')->join('purchase_order_lines as ol', 'ol.id', '=', 'rl.order_line_id')
            ->where('rl.receipt_id', $id)->get(['rl.*', 'ol.item_id', 'ol.tax_inclusive'])->keyBy('id');
        $lines = [];
        foreach ($data['lines'] as $input) {
            $quantity = $this->ledger->quantity($input['quantity']);
            $line = $receiptLines->get($input['line_id']);
            $previous = DB::table('purchase_return_lines')->where('receipt_line_id', $input['line_id'])->sum('quantity_milli');
            if (! $line || $previous + $quantity > $line->quantity_milli) {
                throw ValidationException::withMessages(['lines' => 'Return quantity exceeds the remaining received quantity.']);
            }
            $lines[] = ['tenant_id' => $warehouse->tenant_id, 'receipt_id' => $id, 'receipt_line_id' => $line->id,
                'quantity_milli' => $quantity, ...$this->orders->portion($line, $quantity, $previous, (bool) $line->tax_inclusive)];
        }
        $totals = $this->orders->totals($lines);
        $applied = $invoice ? min($invoice->balance_minor, $totals['total_minor']) : 0;
        $date = today(Gst::TIMEZONE)->toDateString();
        $returnId = DB::table('purchase_returns')->insertGetId([
            ...$this->orders->document($context, $warehouse, $data, 'PR'), ...$totals, 'receipt_id' => $id,
            'invoice_id' => $invoice?->id, 'returned_on' => $date, 'applied_minor' => $applied,
        ]);
        $cost = 0;
        foreach ($lines as $line) {
            $lineId = DB::table('purchase_return_lines')->insertGetId([...$line, 'return_id' => $returnId]);
            $item = $receiptLines->get($line['receipt_line_id'])->item_id;
            $cost += $this->ledger->post($context, $warehouse, $item, -$line['quantity_milli'], 'purchase_return', 'purchase_return',
                $returnId, $lineId, notes: $data['notes']);
        }
        if ($invoice) {
            $this->updateBalance($context, $invoice, $invoice->paid_minor, $invoice->credited_minor + $applied);
        }
        $this->accounting->purchaseReturn($context, $returnId, $date, $totals, $cost, $invoice, $applied);

        return $returnId;
    }

    private function receiptInvoiceLines(stdClass $receipt): array
    {
        return DB::table('purchase_receipt_lines as rl')->join('purchase_order_lines as ol', 'ol.id', '=', 'rl.order_line_id')
            ->where('rl.receipt_id', $receipt->id)->get(['rl.*', 'ol.item_id', 'ol.item_snapshot',
                'ol.unit_price_minor', 'ol.discount_type', 'ol.discount_input', 'ol.tax_class', 'ol.tax_bps', 'ol.tax_inclusive'])
            ->map(function ($line) {
                $data = Arr::except((array) $line, ['id', 'order_id', 'receipt_id', 'order_line_id']);
                if ($data['discount_type'] === 'fixed') {
                    $data['discount_input'] = $data['discount_minor'];
                }

                return [...$data, 'receipt_line_id' => $line->id];
            })->all();
    }

    private function find(BusinessDataContext $context, string $table, int $id): stdClass
    {
        $row = $this->access->records($context, $table)->lockForUpdate()->find($id);
        abort_unless($row, 404);

        return $row;
    }

    private function balance(int $total, int $paid, int $credited): array
    {
        $balance = $total - $paid - $credited;

        return ['paid_minor' => $paid, 'credited_minor' => $credited, 'balance_minor' => $balance,
            'payment_status' => $balance === 0 ? 'paid' : ($paid || $credited ? 'partial' : 'unpaid')];
    }

    private function updateBalance(BusinessDataContext $context, stdClass $invoice, int $paid, int $credited): void
    {
        $this->access->records($context, 'purchase_invoices')->where('id', $invoice->id)
            ->update([...$this->balance($invoice->total_minor, $paid, $credited), 'updated_at' => now()]);
    }
}
