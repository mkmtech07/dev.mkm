<?php

namespace App\Services\Billing;

use App\Models\Billing\SalesCreditLine;
use App\Models\Billing\SalesCreditNote;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use App\Services\Accounting\OperationalAccounting;
use App\Services\BusinessDataContext;
use Illuminate\Validation\ValidationException;

class SalesAdjustments
{
    public function __construct(private readonly BillingNumber $numbers, private readonly BillingAmounts $amounts,
        private readonly OperationalAccounting $accounting) {}

    /** All ledger mutations run inside a tenant-locked transaction with a scoped, locked invoice. */
    public function payment(BusinessDataContext $context, SalesInvoice $invoice, array $data, bool $fromPos = false,
        bool $applyAdvance = false, ?int $settlementAccount = null): SalesPayment
    {
        $this->issued($invoice);
        $amount = BillingAmounts::input($data['amount'], 2, 'amount');
        $existing = $context->businessRecords(SalesPayment::class)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            if ($existing->invoice_id !== $invoice->id || $existing->amount_minor !== $amount || $existing->method !== $data['method']
                || $existing->payment_date->toDateString() !== $data['payment_date'] || $existing->reference !== ($data['reference'] ?? null)
                || $existing->notes !== ($data['notes'] ?? null)) {
                throw ValidationException::withMessages(['amount' => 'This submission key was already used. Reload the invoice to enter a new payment.']);
            }

            return $existing;
        }
        if ($amount <= 0 || $amount > $invoice->balance_minor) {
            throw ValidationException::withMessages(['amount' => 'Payment must be positive and cannot exceed the outstanding balance.']);
        }
        if (isset($data['reference']) && $invoice->payments()->where('reference', $data['reference'])->where('method', $data['method'])->exists()) {
            throw ValidationException::withMessages(['reference' => 'This payment reference is already recorded for this invoice and method.']);
        }
        $this->afterInvoiceDate($invoice, $data['payment_date'], 'payment_date');
        $payment = $invoice->payments()->create([
            ...$this->ownership($context, $invoice), 'request_key' => $data['request_key'], 'amount_minor' => $amount,
            'method' => $data['method'], 'payment_date' => $data['payment_date'],
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);
        $this->updateBalance($invoice, $invoice->paid_minor + $amount, $invoice->credited_minor);
        $this->accounting->payment($context, $invoice, $payment, drawer: $fromPos, applyAdvance: $applyAdvance,
            settlementAccount: $settlementAccount);

        return $payment;
    }

    public function reverse(BusinessDataContext $context, SalesInvoice $invoice, int $id, array $data): SalesPayment
    {
        $this->issued($invoice);
        $payment = $invoice->payments()->where('amount_minor', '>', 0)->whereNull('reverses_id')->findOrFail($id);
        if ($payment->reversal) {
            return $payment->reversal;
        }
        if ($context->businessRecords(SalesPayment::class)->where('request_key', $data['request_key'])->exists()) {
            throw ValidationException::withMessages(['request_key' => 'This submission key was already used. Reload the invoice before reversing.']);
        }
        if ($data['payment_date'] < $payment->payment_date->toDateString()) {
            throw ValidationException::withMessages(['payment_date' => 'The reversal cannot be dated before the payment.']);
        }
        $entry = $invoice->payments()->create([
            ...$this->ownership($context, $invoice), 'request_key' => $data['request_key'], 'reverses_id' => $payment->id,
            'amount_minor' => -$payment->amount_minor, 'method' => $payment->method,
            'payment_date' => $data['payment_date'], 'notes' => $data['notes'],
        ]);
        $this->updateBalance($invoice, $invoice->paid_minor - $payment->amount_minor, $invoice->credited_minor);
        $this->accounting->payment($context, $invoice, $entry);

        return $entry;
    }

    public function credit(BusinessDataContext $context, SalesInvoice $invoice, array $data, bool $allowPaid = false,
        bool $allowZero = false, array $zeroCreditQuantities = []): ?SalesCreditNote
    {
        $this->issued($invoice);
        $existing = $context->businessRecords(SalesCreditNote::class)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless($existing->invoice_id === $invoice->id, 404);

            return $existing;
        }
        $this->afterInvoiceDate($invoice, $data['credit_date'], 'credit_date');
        if ($invoice->document_type === 'tax_invoice') {
            $deadline = sprintf('%04d-11-30', $invoice->financial_year + 1);
            if (today(Gst::TIMEZONE)->toDateString() > $deadline || ! ($data['tax_confirmed'] ?? false)) {
                throw ValidationException::withMessages(['tax_confirmed' => 'Confirm GST eligibility and use a date within the permitted correction period.']);
            }
        }
        $original = $invoice->lines()->get()->keyBy('id');
        $previous = $context->businessRecords(SalesCreditLine::class)->where('invoice_id', $invoice->id)->get()->groupBy('invoice_line_id');
        $remaining = $original->map(fn ($line) => $line->quantity_milli - $previous->get($line->id, collect())->sum('quantity_milli')
            - ($zeroCreditQuantities[$line->id] ?? 0));
        $lines = [];
        foreach ($data['quantities'] as $id => $raw) {
            if ($raw === null) {
                continue;
            }
            $quantity = BillingAmounts::input($raw, 3, 'quantities.'.$id, 5);
            if ($quantity === 0) {
                continue;
            }
            $line = $original->get($id);
            if (! $line || $quantity > $remaining[$id]) {
                throw ValidationException::withMessages(['quantities' => 'Credit quantities cannot exceed the original uncredited quantities.']);
            }
            $credited = $previous->get($id, collect());
            $nextQuantity = $credited->sum('quantity_milli') + ($zeroCreditQuantities[$id] ?? 0) + $quantity;
            $components = [];
            foreach (BillingAmounts::COMPONENTS as $field) {
                $components[$field] = BillingAmounts::ratio($line->{$field}, $nextQuantity, $line->quantity_milli) - $credited->sum($field);
            }
            $components['total_minor'] = $components['taxable_minor'] + $components['cgst_minor'] + $components['sgst_minor'] + $components['utgst_minor'] + $components['igst_minor'];
            $lines[] = [...$components, 'invoice_line_id' => $line->id, 'quantity_milli' => $quantity];
            $remaining[$id] -= $quantity;
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['quantities' => 'Enter at least one positive line credit quantity.']);
        }
        $rounding = $remaining->sum() === 0 ? $invoice->rounding_minor : 0;
        if ($allowZero && array_sum(array_column($lines, 'total_minor')) + $rounding === 0) {
            return null;
        }
        $totals = $this->amounts->totals($lines, $rounding);
        if (! $allowPaid && $totals['total_minor'] > $invoice->balance_minor) {
            throw ValidationException::withMessages(['quantities' => 'This adjustment would exceed the unpaid balance. Refunds and customer credits are outside this workflow.']);
        }
        $note = $invoice->credits()->create([
            ...$totals, ...$this->ownership($context, $invoice), 'request_key' => $data['request_key'], 'credit_date' => $data['credit_date'], 'reason' => $data['reason'],
            ...$this->numbers->next($context->tenant()->id, $invoice->supplier, $data['credit_date'], 'C'),
        ]);
        $note->lines()->createMany(array_map(fn (array $line) => [...$line, 'tenant_id' => $invoice->tenant_id, 'invoice_id' => $invoice->id], $lines));
        $applied = min($invoice->balance_minor, $note->total_minor);
        $this->updateBalance($invoice, $invoice->paid_minor, $invoice->credited_minor + $note->total_minor);
        $this->accounting->credit($context, $invoice, $note, $applied);

        return $note;
    }

    /** A verified refund posts a separate outgoing amount, preserving the original sale payment. */
    public function refundPayment(BusinessDataContext $context, SalesInvoice $invoice, SalesPayment $original,
        int $amount, string $requestKey, string $date, string $reason, bool $drawer = true,
        ?int $settlementAccount = null): SalesPayment
    {
        $this->issued($invoice);
        if ($amount <= 0 || $amount > $invoice->paid_minor || $amount > $original->amount_minor
            || $amount > $invoice->paid_minor + $invoice->credited_minor - $invoice->total_minor) {
            throw ValidationException::withMessages(['amount' => 'The refund exceeds the available paid credit.']);
        }
        $this->afterInvoiceDate($invoice, $date, 'payment_date');
        $entry = $invoice->payments()->create([
            ...$this->ownership($context, $invoice), 'request_key' => $requestKey, 'amount_minor' => -$amount,
            'method' => $original->method, 'payment_date' => $date, 'notes' => $reason,
        ]);
        $this->updateBalance($invoice, $invoice->paid_minor - $amount, $invoice->credited_minor);
        $this->accounting->payment($context, $invoice, $entry, drawer: $drawer, refund: true, settlementAccount: $settlementAccount);

        return $entry;
    }

    private function updateBalance(SalesInvoice $invoice, int $paid, int $credited): void
    {
        $balance = max(0, $invoice->total_minor - $paid - $credited);
        $invoice->update(['paid_minor' => $paid, 'credited_minor' => $credited, 'balance_minor' => $balance,
            'payment_status' => $balance === 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')]);
    }

    private function ownership(BusinessDataContext $context, SalesInvoice $invoice): array
    {
        return ['tenant_id' => $invoice->tenant_id, 'branch_id' => $context->requireBranch()->id, 'created_by' => $context->membership->user_id];
    }

    private function issued(SalesInvoice $invoice): void
    {
        if ($invoice->status !== 'issued') {
            throw ValidationException::withMessages(['invoice' => 'Issue this invoice before recording payments or credits.']);
        }
    }

    private function afterInvoiceDate(SalesInvoice $invoice, string $date, string $field): void
    {
        if ($date < $invoice->invoice_date->toDateString()) {
            throw ValidationException::withMessages([$field => 'The transaction date cannot be before the invoice date.']);
        }
    }
}
