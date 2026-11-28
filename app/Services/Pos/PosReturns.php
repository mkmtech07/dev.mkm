<?php

namespace App\Services\Pos;

use App\Models\Billing\SalesInvoice;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesAdjustments;
use App\Services\BusinessDataContext;
use App\Services\Inventory\SalesStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class PosReturns
{
    public function __construct(private readonly PosAccess $access, private readonly Registers $registers,
        private readonly SalesAdjustments $ledger, private readonly SalesStock $stock) {}

    public function quantities(SalesInvoice $invoice): array
    {
        $physical = DB::table('pos_return_lines')->join('pos_returns', 'pos_returns.id', '=', 'pos_return_lines.return_id')
            ->where('pos_return_lines.invoice_id', $invoice->id)->where('pos_returns.disposition', '!=', 'financial')
            ->groupBy('invoice_line_id')->selectRaw('invoice_line_id, SUM(quantity_milli) as quantity')->pluck('quantity', 'invoice_line_id');
        $credited = DB::table('sales_credit_lines')->where('invoice_id', $invoice->id)->groupBy('invoice_line_id')
            ->selectRaw('invoice_line_id, SUM(quantity_milli) as quantity')->pluck('quantity', 'invoice_line_id');

        return $invoice->lines->mapWithKeys(fn ($line) => [$line->id => [
            'physical' => $line->item_snapshot['type'] === 'product' ? $line->quantity_milli - $physical->get($line->id, 0) : 0,
            'credit' => $line->quantity_milli - $credited->get($line->id, 0),
        ]])->all();
    }

    public function record(BusinessDataContext $context, stdClass $transaction, array $data): void
    {
        if ($this->replayed($context, 'pos_returns', $transaction, $data, 'created_by')) {
            return;
        }
        $counter = $this->counter($context, $data['counter_id']);
        $invoice = $context->branchRecords(SalesInvoice::class)->lockForUpdate()->findOrFail($transaction->invoice_id);
        $limits = $this->quantities($invoice);
        $physical = $data['disposition'] !== 'financial';
        $credit = ! $physical || ($data['credit'] ?? false);
        $quantities = [];
        $lines = [];
        foreach ($data['quantities'] as $id => $raw) {
            if ($raw === null) {
                continue;
            }
            $amount = BillingAmounts::input($raw, 3, 'quantities.'.$id, 5);
            if ($amount === 0) {
                continue;
            }
            $limit = $limits[$id] ?? ['physical' => 0, 'credit' => 0];
            if (($physical && $amount > $limit['physical']) || ($credit && $amount > $limit['credit'])) {
                throw ValidationException::withMessages(['quantities' => 'Return quantities exceed the remaining eligible quantities.']);
            }
            $quantities[$id] = $raw;
            $lines[] = ['invoice_line_id' => $id, 'quantity_milli' => $amount];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['quantities' => 'Enter at least one eligible return quantity.']);
        }
        $note = $credit ? $this->ledger->credit($context, $invoice, [
            ...$data, 'request_key' => (string) Str::uuid(), 'quantities' => $quantities, 'credit_date' => today(Gst::TIMEZONE)->toDateString(),
        ], allowPaid: true) : null;
        $stockReturn = null;
        if ($data['disposition'] === 'restock') {
            $stockReturn = $this->stock->restock($context, $invoice, [
                'warehouse_id' => $transaction->warehouse_id, 'request_key' => (string) Str::uuid(), 'notes' => $data['reason'],
                'lines' => array_map(fn ($id, $quantity) => ['line_id' => $id, 'quantity' => $quantity], array_keys($quantities), $quantities),
            ]);
        }

        $id = DB::table('pos_returns')->insertGetId([
            'tenant_id' => $transaction->tenant_id, 'branch_id' => $transaction->branch_id, 'counter_id' => $counter->id,
            'invoice_id' => $invoice->id, 'credit_note_id' => $note?->id, 'inventory_return_id' => $stockReturn, 'disposition' => $data['disposition'],
            'request_key' => $data['request_key'], 'request_hash' => $this->hash($data), 'reason' => $data['reason'],
            'created_by' => $context->membership->user_id, 'created_at' => now(),
        ]);
        DB::table('pos_return_lines')->insert(array_map(fn ($line) => [
            ...$line, 'tenant_id' => $invoice->tenant_id, 'invoice_id' => $invoice->id, 'return_id' => $id,
        ], $lines));
    }

    public function refund(BusinessDataContext $context, stdClass $transaction, array $data): void
    {
        if ($this->replayed($context, 'pos_refunds', $transaction, $data, 'approved_by')) {
            return;
        }
        $counter = $this->counter($context, $data['counter_id']);
        $invoice = $context->branchRecords(SalesInvoice::class)->lockForUpdate()->findOrFail($transaction->invoice_id);
        $note = $invoice->credits()->findOrFail($data['credit_note_id']);
        $payment = $invoice->payments()->where('amount_minor', '>', 0)->whereDoesntHave('reversal')->findOrFail($data['payment_id']);
        $amount = BillingAmounts::input($data['amount'], 2, 'amount');
        $refunds = DB::table('pos_refunds')->where('invoice_id', $invoice->id);
        $paymentRemaining = $payment->amount_minor - (clone $refunds)->where('original_payment_id', $payment->id)->sum('amount_minor');
        $noteRemaining = $note->total_minor - (clone $refunds)->where('credit_note_id', $note->id)->sum('amount_minor');
        if ($amount <= 0 || $amount > min($paymentRemaining, $noteRemaining)) {
            throw ValidationException::withMessages(['amount' => 'The refund exceeds the eligible amount on this original payment or credit note.']);
        }
        $shift = null;
        if ($payment->method === 'cash') {
            $shift = $this->registers->shift($context, (int) ($data['shift_id'] ?? 0), true);
            abort_unless((int) $shift->counter_id === (int) $counter->id, 403, 'Select the counter for your active shift to record a cash refund.');
            if ($this->registers->drawer($shift)['expected'] < $amount) {
                throw ValidationException::withMessages(['amount' => 'The selected cash drawer has insufficient cash for this refund.']);
            }
        }

        $date = today(Gst::TIMEZONE)->toDateString();
        $entry = $this->ledger->refundPayment($context, $invoice, $payment, $amount, (string) Str::uuid(), $date, $data['reason']);
        $id = DB::table('pos_refunds')->insertGetId([
            'tenant_id' => $transaction->tenant_id, 'branch_id' => $transaction->branch_id, 'counter_id' => $counter->id,
            'shift_id' => $shift?->id, 'invoice_id' => $invoice->id, 'credit_note_id' => $note->id,
            'original_payment_id' => $payment->id, 'ledger_payment_id' => $entry->id,
            'approved_by' => $context->membership->user_id, 'request_key' => $data['request_key'], 'request_hash' => $this->hash($data),
            'method' => $payment->method, 'amount_minor' => $amount, 'reason' => $data['reason'], 'refund_date' => $date, 'created_at' => now(),
        ]);
        if ($shift) {
            $this->registers->cash($context, $shift, 'refund', -$amount, ['refund_id' => $id, 'reason' => $data['reason']]);
        }
    }

    private function counter(BusinessDataContext $context, int $id): stdClass
    {
        return $this->registers->availableCounters($context)->where('pos_counters.id', $id)->first() ?? abort(404);
    }

    private function replayed(BusinessDataContext $context, string $table, stdClass $transaction, array $data, string $actor): bool
    {
        $existing = DB::table($table)->where('tenant_id', $transaction->tenant_id)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless((int) $existing->invoice_id === (int) $transaction->invoice_id && (int) $existing->$actor === $context->membership->user_id
                && hash_equals($existing->request_hash, $this->hash($data)), 409, 'This request key was already used.');
        }

        return $existing !== null;
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
