<?php

namespace App\Services\Ecommerce;

use App\Models\Billing\SalesInvoice;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesAdjustments;
use App\Services\BusinessDataContext;
use App\Services\Inventory\SalesStock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class OnlineReturns
{
    public function __construct(private readonly Storefront $stores, private readonly OnlineOrders $orders,
        private readonly SalesStock $stock, private readonly SalesAdjustments $ledger, private readonly OnlinePayments $payments) {}

    public function records(stdClass $order): Builder
    {
        return DB::table('online_return_requests')->where('tenant_id', $order->tenant_id)->where('order_id', $order->id);
    }

    public function request(stdClass $order, array $data): void
    {
        $quantities = [];
        foreach ($data['quantities'] as $itemId => $raw) {
            if ($raw === null) {
                continue;
            }
            $quantity = BillingAmounts::input($raw, 3, 'quantities.'.$itemId, 5);
            if ($quantity > 0) {
                $quantities[$itemId] = $quantity;
            }
        }
        ksort($quantities);
        $key = $data['request_key'] ?? null;
        $records = $this->records($order);
        if ($key) {
            $existing = (clone $records)->where('request_key', $key)->first();
            if ($existing) {
                abort_unless($existing->reason === $data['reason'] && $this->stores->decode($existing->quantities) === $quantities, 409);

                return;
            }
        } else {
            // Phase 10 clients can safely replay the first legacy submission.
            $existing = (clone $records)->whereNull('request_key')->where('reason', $data['reason'])->first();
            if ($existing && $this->stores->decode($existing->quantities) === $quantities) {
                return;
            }
        }
        if (! $this->eligible($order) || ! $quantities) {
            throw ValidationException::withMessages(['return' => 'This order cannot accept this return request.']);
        }
        $remaining = $this->remaining($order);
        foreach ($quantities as $item => $quantity) {
            if ($quantity > ($remaining[$item] ?? 0)) {
                throw ValidationException::withMessages(['quantities' => 'Return quantities exceed the remaining eligible order lines.']);
            }
        }
        $records->insert([
            'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'invoice_id' => $order->invoice_id, 'status' => 'requested',
            'request_key' => $key,
            'reason' => $data['reason'], 'quantities' => json_encode($quantities, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->orders->event($order, 'return_requested');
    }

    public function eligible(stdClass $order): bool
    {
        return $order->status === 'completed' && $order->invoice_id !== null;
    }

    public function remaining(stdClass $order): array
    {
        $remaining = collect($this->stores->decode($order->snapshot)['lines'])->where('is_shipping', false)
            ->pluck('quantity_milli', 'item_id')->all();
        foreach ($this->records($order)->where('status', '!=', 'rejected')->select('id', 'quantities')->lazyById(100) as $record) {
            foreach ($this->stores->decode($record->quantities) as $item => $quantity) {
                $remaining[$item] = max(0, ($remaining[$item] ?? 0) - $quantity);
            }
        }

        return $remaining;
    }

    public function transition(BusinessDataContext $context, stdClass $order, string $action, array $data, ?int $returnId = null): void
    {
        $records = $this->records($order);
        if (! $returnId && (clone $records)->count() > 1) {
            throw ValidationException::withMessages(['return' => 'Select the specific return request.']);
        }
        $record = $records->when($returnId, fn ($rows) => $rows->where('id', $returnId))->lockForUpdate()->first() ?? abort(404);
        if ($action === 'refund' && isset($data['request_key'], $data['amount'])
            && $this->payments->refundReplayed($order, $data, BillingAmounts::input($data['amount'], 2, 'amount'), return: $record->id)) {
            return;
        }
        $status = match ($action) {
            'approve' => $record->status === 'requested' ? 'approved' : null,
            'reject' => $record->status === 'requested' || $record->status === 'approved' ? 'rejected' : null,
            'receive' => $record->status === 'approved' ? 'received' : null,
            'restock' => ! $record->inventory_return_id && in_array($record->status, ['received', 'credited', 'refunded', 'closed'], true)
                ? $record->status : null,
            'credit' => $record->status === 'received' ? 'credited' : null,
            'refund' => $record->status === 'credited' ? 'credited' : null,
            default => null,
        };
        if (! $status) {
            throw ValidationException::withMessages(['return' => 'This action is unavailable in the current return state.']);
        }
        $changes = ['status' => $status, 'updated_at' => now()];
        if (in_array($action, ['receive', 'restock', 'credit', 'refund'], true)) {
            $invoice = $context->branchRecords(SalesInvoice::class)->where('status', 'issued')->lockForUpdate()->findOrFail($record->invoice_id);
            $changes = array_replace($changes, match ($action) {
                'receive' => $this->receive($context, $order, $invoice, $record, $data),
                'restock' => $this->receive($context, $order, $invoice, $record, [...$data, 'restock' => true]),
                'credit' => $this->credit($context, $order, $invoice, $record, $data),
                'refund' => $this->refund($context, $order, $invoice, $record, $data),
            });
        }
        $this->records($order)->where('id', $record->id)->update($changes);
        $kind = match ($action) {
            'restock' => 'return_restocked',
            'refund' => $changes['status'] === 'refunded' ? 'return_refunded' : 'return_partial_refund',
            default => 'return_'.$changes['status'],
        };
        if ($action === 'receive' && isset($changes['inventory_return_id'])) {
            $this->orders->event($order, 'return_restocked', $context->membership->user_id, $data['note']);
        }
        $this->orders->event($order, $kind, $context->membership->user_id, $data['note']);
    }

    private function receive(BusinessDataContext $context, stdClass $order, SalesInvoice $invoice, stdClass $record, array $data): array
    {
        if (! ($data['restock'] ?? false)) {
            return [];
        }
        $sales = $this->stock->sold($context, $invoice->id)->where('warehouse_id', $order->warehouse_id)->pluck('reference_line_id');
        $returnLines = collect($this->quantities($invoice, $record))->only($sales->all())
            ->map(fn ($quantity, $id) => ['line_id' => $id, 'quantity' => $quantity])->values()->all();
        if (! $returnLines) {
            throw ValidationException::withMessages(['return' => 'The returned items have no original tracked sale movement.']);
        }

        return ['inventory_return_id' => $this->stock->restock($context, $invoice, [
            'warehouse_id' => $order->warehouse_id, 'notes' => $data['note'], 'request_key' => (string) Str::uuid(), 'lines' => $returnLines,
        ])];
    }

    private function credit(BusinessDataContext $context, stdClass $order, SalesInvoice $invoice, stdClass $record, array $data): array
    {
        if ($invoice->balance_minor !== 0) {
            throw ValidationException::withMessages(['return' => 'Complete collection before issuing this return credit.']);
        }
        $closed = [];
        foreach ($this->records($order)->where('status', 'closed')->pluck('quantities') as $quantities) {
            foreach ($this->stores->decode($quantities) as $item => $quantity) {
                $closed[$item] = ($closed[$item] ?? 0) + $quantity;
            }
        }
        $zeroCreditQuantities = $closed ? $invoice->lines()->whereIn('item_id', array_keys($closed))->get()->mapWithKeys(
            fn ($line) => [$line->id => $closed[$line->item_id]],
        )->all() : [];
        $note = $this->ledger->credit($context, $invoice, [
            'request_key' => (string) Str::uuid(), 'reason' => $data['note'], 'credit_date' => today(Gst::TIMEZONE)->toDateString(),
            'quantities' => $this->quantities($invoice, $record), 'tax_confirmed' => $data['tax_confirmed'] ?? false,
        ], allowPaid: true, allowZero: true, zeroCreditQuantities: $zeroCreditQuantities);
        if (! $note) {
            return ['status' => 'closed'];
        }
        $this->updatePaymentStatus($order, $invoice);

        return ['credit_id' => $note->id];
    }

    private function refund(BusinessDataContext $context, stdClass $order, SalesInvoice $invoice, stdClass $record, array $data): array
    {
        $note = $invoice->credits()->findOrFail($record->credit_id);
        $originals = $invoice->payments()->where('amount_minor', '>', 0)->whereDoesntHave('reversal');
        $original = isset($data['payment_id']) ? $originals->find($data['payment_id'])
            : ((clone $originals)->count() === 1 ? $originals->first() : null);
        $creditRemaining = $note->total_minor - $this->payments->refunds($order)->where('return_id', $record->id)->sum('amount_minor');
        $amount = isset($data['amount']) ? BillingAmounts::input($data['amount'], 2, 'amount') : $creditRemaining;
        $paymentRemaining = $original ? $original->amount_minor - $this->payments->refunds($order)
            ->where('original_payment_id', $original->id)->sum('amount_minor') : 0;
        if ($amount <= 0 || $amount > min($creditRemaining, $paymentRemaining) || ! ($data['confirmed'] ?? false)) {
            throw ValidationException::withMessages(['amount' => 'Confirm a refund within the remaining return credit and selected original payment.']);
        }
        $data['request_key'] ??= (string) Str::uuid();
        $date = today(Gst::TIMEZONE)->toDateString();
        $account = $this->payments->refundAccount($context, $order, $original, $date);
        $refund = $this->ledger->refundPayment($context, $invoice, $original, $amount, (string) Str::uuid(), $date,
            $data['note'], drawer: false, settlementAccount: $account);
        $this->payments->recordRefund($context, $order, $original->method, $amount, $data, [
            'return_id' => $record->id, 'invoice_id' => $invoice->id, 'original_payment_id' => $original->id, 'ledger_payment_id' => $refund->id,
        ]);
        $this->updatePaymentStatus($order, $invoice);

        return ['status' => $creditRemaining === $amount ? 'refunded' : 'credited'];
    }

    private function updatePaymentStatus(stdClass $order, SalesInvoice $invoice): void
    {
        $pending = $invoice->paid_minor + $invoice->credited_minor - $invoice->total_minor;
        $status = $pending > 0 ? 'refund_pending' : ($invoice->paid_minor === 0 ? 'refunded' : 'partial_refund');
        DB::table('online_orders')->where('tenant_id', $order->tenant_id)->where('id', $order->id)
            ->update(['payment_status' => $status, 'updated_at' => now()]);
    }

    private function quantities(SalesInvoice $invoice, stdClass $record): array
    {
        $items = $this->stores->decode($record->quantities);

        return $invoice->lines()->whereIn('item_id', array_keys($items))->get()->mapWithKeys(
            fn ($line) => [$line->id => BillingAmounts::format($items[$line->item_id], 3)],
        )->all();
    }
}
