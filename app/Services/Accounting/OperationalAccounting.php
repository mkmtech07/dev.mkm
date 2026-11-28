<?php

namespace App\Services\Accounting;

use App\Models\Billing\SalesCreditNote;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use stdClass;

class OperationalAccounting
{
    public function __construct(private readonly SourcePosting $sources, private readonly ChartOfAccounts $chart) {}

    public function invoice(BusinessDataContext $context, SalesInvoice $invoice): void
    {
        $this->sources->record($context, 'sales_invoice', $invoice->id, $invoice->invoice_date->toDateString(), 'Sale '.$invoice->number,
            function (int $tenant) use ($invoice): array {
                $value = $invoice->lines()->get(['item_snapshot', 'taxable_minor'])->groupBy(fn ($line) => $line->item_snapshot['type']);

                return [
                    $this->sources->entry($tenant, 'receivable', $invoice->total_minor, $invoice->customer_id),
                    $this->sources->entry($tenant, 'products', -(int) $value->get('product', collect())->sum('taxable_minor')),
                    $this->sources->entry($tenant, 'services', -(int) $value->get('service', collect())->sum('taxable_minor')),
                    $this->sources->entry($tenant, 'rounding', -$invoice->rounding_minor),
                    ...$this->tax($tenant, 'output', $invoice, -1),
                ];
            });
    }

    public function payment(BusinessDataContext $context, SalesInvoice $invoice, SalesPayment $payment, bool $drawer = false,
        bool $refund = false, bool $applyAdvance = false, ?int $settlementAccount = null): void
    {
        $type = $applyAdvance ? 'online_advance_apply' : ($refund ? 'sales_refund' : ($payment->reverses_id ? 'sales_payment_reversal' : 'sales_payment'));
        $this->sources->record($context, $type, $payment->id, $payment->payment_date->toDateString(), ucfirst(str_replace('_', ' ', $type)).' '.$invoice->number,
            function (int $tenant, ?int $branch) use ($invoice, $payment, $drawer, $refund, $applyAdvance, $settlementAccount): array {
                $original = $payment->reverses_id ? $this->sources->originalPayment($tenant, $payment->reverses_id) : null;
                if ($original) {
                    return array_map(fn (array $line) => [...$line, 'amount_minor' => -$line['amount_minor']], $original);
                }
                $settlement = $applyAdvance ? 'advances' : ($settlementAccount
                    ?? ($drawer && $payment->method === 'cash' ? 'drawer' : $this->chart->method($tenant, $branch, $payment->method)));

                return [
                    $this->sources->entry($tenant, $settlement, $payment->amount_minor, $applyAdvance ? $invoice->customer_id : null),
                    $this->sources->entry($tenant, $refund ? 'customer_credit' : 'receivable', -$payment->amount_minor, $invoice->customer_id),
                ];
            }, $payment->reverses_id);
    }

    public function onlineAdvance(BusinessDataContext $context, stdClass $order, string $type, int $id,
        string $date, int $amount, ?int $settlement): void
    {
        $this->sources->record($context, $type, $id, $date, 'Online advance '.$order->number,
            fn (int $tenant) => [
                $this->sources->entry($tenant, $settlement ?? 0, $amount),
                $this->sources->entry($tenant, 'advances', -$amount, $order->customer_id),
            ]);
    }

    public function credit(BusinessDataContext $context, SalesInvoice $invoice, SalesCreditNote $note, int $applied): void
    {
        $this->sources->record($context, 'sales_credit', $note->id, $note->credit_date->toDateString(), 'Credit '.$note->number,
            fn (int $tenant) => [
                $this->sources->entry($tenant, 'sales_returns', $note->taxable_minor),
                $this->sources->entry($tenant, 'rounding', $note->rounding_minor),
                ...$this->tax($tenant, 'output', $note, 1),
                $this->sources->entry($tenant, 'receivable', -$applied, $invoice->customer_id),
                $this->sources->entry($tenant, 'customer_credit', -($note->total_minor - $applied), $invoice->customer_id),
            ]);
    }

    public function stock(BusinessDataContext $context, int $movement, string $kind, string $date, int $cost, int $document): void
    {
        [$debit, $credit] = match ($kind) {
            'opening' => ['inventory', 'opening'],
            'purchase_receipt' => ['inventory', 'grni'],
            'sale' => ['cogs', 'inventory'],
            'sales_return' => ['inventory', 'cogs'],
            'purchase_return' => ['return_clearing', 'inventory'],
            'adjustment_in' => ['inventory', 'inventory_gain'],
            'adjustment_out' => ['inventory_loss', 'inventory'],
            'transfer_out' => ['transit', 'inventory'],
            'transfer_in' => ['inventory', 'transit'],
        };
        $this->sources->record($context, 'inventory_movement', $movement, $date, ucfirst(str_replace('_', ' ', $kind)).' #'.$document,
            fn (int $tenant) => [$this->sources->entry($tenant, $debit, $cost), $this->sources->entry($tenant, $credit, -$cost)]);
    }

    public function purchaseInvoice(BusinessDataContext $context, int $id, string $date, int $supplier, array $totals,
        ?stdClass $receipt, ?Builder $earlierReturns): void
    {
        $this->sources->record($context, 'purchase_invoice', $id, $date, 'Purchase invoice #'.$id,
            function (int $tenant) use ($supplier, $totals, $receipt, $earlierReturns): array {
                $sums = implode(', ', array_map(fn (string $field) => "SUM($field) as $field", array_keys($totals)));
                $returned = (array) $earlierReturns?->selectRaw($sums)->first();
                $net = [];
                foreach ($totals as $field => $amount) {
                    $net[$field] = (int) $amount - (int) ($returned[$field] ?? 0);
                }

                return [
                    $this->sources->entry($tenant, $receipt ? 'grni' : 'purchase_expense', $net['taxable_minor']),
                    ...$this->tax($tenant, 'input', (object) $net, 1),
                    $this->sources->entry($tenant, 'payable', -$net['total_minor'], supplier: $supplier),
                ];
            });
    }

    public function supplierPayment(BusinessDataContext $context, int $id, string $date, int $supplier, string $method, int $amount): void
    {
        $this->sources->record($context, 'supplier_payment', $id, $date, 'Supplier payment #'.$id,
            fn (int $tenant, ?int $branch) => [
                $this->sources->entry($tenant, 'payable', $amount, supplier: $supplier),
                $this->sources->entry($tenant, $this->chart->method($tenant, $branch, $method), -$amount),
            ]);
    }

    public function purchaseReturn(BusinessDataContext $context, int $id, string $date, array $totals, int $cost,
        ?stdClass $invoice, int $applied): void
    {
        $this->sources->record($context, 'purchase_return', $id, $date, 'Purchase return #'.$id,
            fn (int $tenant) => [
                ...($invoice ? [
                    $this->sources->entry($tenant, 'payable', $applied, supplier: $invoice->supplier_id),
                    $this->sources->entry($tenant, 'supplier_credit', $totals['total_minor'] - $applied, supplier: $invoice->supplier_id),
                    ...$this->tax($tenant, 'input', (object) $totals, -1),
                ] : [$this->sources->entry($tenant, 'grni', $totals['taxable_minor'])]),
                $this->sources->entry($tenant, 'return_clearing', -$cost),
                $this->sources->entry($tenant, 'purchase_variance', $cost - $totals['taxable_minor']),
            ]);
    }

    public function drawer(BusinessDataContext $context, string $type, int $id, string $date, int $amount): void
    {
        $this->sources->record($context, $type, $id, $date, 'Cash drawer transfer #'.$id, fn (int $tenant, ?int $branch) => [
            $this->sources->entry($tenant, 'drawer', $amount),
            $this->sources->entry($tenant, $this->chart->method($tenant, $branch, 'cash'), -$amount),
        ]);
    }

    public function variance(BusinessDataContext $context, stdClass $shift, string $date, string $reason): void
    {
        $this->sources->record($context, 'pos_variance', $shift->id, $date, 'Cash drawer difference, shift #'.$shift->id.' · '.$reason,
            fn (int $tenant) => [
                $this->sources->entry($tenant, 'drawer', $shift->difference_minor),
                $this->sources->entry($tenant, 'drawer_variance', -$shift->difference_minor),
            ]);
    }

    private function tax(int $tenant, string $direction, object $doc, int $sign): array
    {
        return array_map(fn (string $part) => $this->sources->entry($tenant, $direction.'_'.$part, $sign * (int) ($doc->{$part.'_minor'} ?? 0)),
            ['cgst', 'sgst', 'utgst', 'igst']);
    }
}
