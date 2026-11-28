<?php

namespace App\Services\Pos;

use App\Services\Billing\BillingAmounts;
use App\Services\Billing\SalesAdjustments;
use App\Services\Billing\SalesInvoices;
use App\Services\BusinessDataContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class PosCheckout
{
    public function __construct(private readonly PosAccess $access, private readonly Registers $registers,
        private readonly PosCatalog $catalog, private readonly PosHolds $holds, private readonly SalesInvoices $invoices,
        private readonly SalesAdjustments $ledger) {}

    public function complete(BusinessDataContext $context, array $data): stdClass
    {
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $transactions = DB::table('pos_transactions')->where('tenant_id', $context->tenant()->id);
        $existing = (clone $transactions)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless((int) $existing->branch_id === $context->requireBranch()->id && (int) $existing->cashier_id === $context->membership->user_id
                && hash_equals($existing->request_hash, $hash), 409, 'This checkout key was already used for a different request.');

            return $existing;
        }

        $shift = $this->registers->shift($context, $data['shift_id'], true);
        $hold = isset($data['hold_id']) ? $this->holds->record($context, $shift, $data['hold_id'], true) : null;
        if ($hold) {
            $this->holds->assertCurrent($hold, $data['version']);
        }

        $quote = $this->catalog->quote($context, $shift, $data);
        if (! hash_equals($quote['hash'], $data['quote_hash'])) {
            throw ValidationException::withMessages(['quote_hash' => 'The cart or catalog changed. Review the updated quote before completing the sale.']);
        }
        if ($quote['requires_approval'] && ! $quote['approval']?->approved_at) {
            throw ValidationException::withMessages(['discount' => 'Obtain approval from a manager, Owner or Business Admin for this discount.']);
        }
        $approvalId = $quote['requires_approval'] ? $quote['approval']->id : null;
        $payments = [];
        $cash = 0;
        foreach ($data['payments'] as $index => $payment) {
            $amount = BillingAmounts::input($payment['amount'], 2, "payments.$index.amount");
            if ($amount <= 0) {
                throw ValidationException::withMessages(["payments.$index.amount" => 'Each payment allocation must be positive.']);
            }
            if ($payment['method'] !== 'cash' && empty($payment['confirmed'])) {
                throw ValidationException::withMessages(["payments.$index.confirmed" => 'Confirm receipt of each non-cash payment before checkout.']);
            }
            $payments[] = [...$payment, 'amount_minor' => $amount];
            if ($payment['method'] === 'cash') {
                $cash += $amount;
            }
        }
        $tendered = BillingAmounts::input($data['cash_tendered'] ?? '0', 2, 'cash_tendered');
        if ($tendered < $cash || ($cash === 0 && $tendered !== 0)) {
            throw ValidationException::withMessages(['cash_tendered' => 'Enter cash tendered at least equal to the cash allocation, or zero for a non-cash sale.']);
        }
        if (array_sum(array_column($payments, 'amount_minor')) !== $quote['totals']['total_minor']) {
            throw ValidationException::withMessages(['payments' => 'The payment allocations must add up to the payable total.']);
        }

        $invoiceData = $quote['invoice_data'];
        $invoice = $this->invoices->saveDraft($context, [...$invoiceData, 'draft_key' => (string) Str::uuid()]);
        $this->invoices->issue($context, $invoice, (int) $shift->warehouse_id);
        $invoice->refresh();
        foreach ($payments as $payment) {
            $this->ledger->payment($context, $invoice, [
                ...$payment, 'request_key' => (string) Str::uuid(), 'payment_date' => $invoiceData['invoice_date'],
            ], fromPos: true);
        }

        $counter = $this->access->records($context, 'pos_counters')->find($shift->counter_id);
        $id = DB::table('pos_transactions')->insertGetId([
            ...$this->registers->scope($shift), 'warehouse_id' => $shift->warehouse_id, 'invoice_id' => $invoice->id,
            'cashier_id' => $context->membership->user_id, 'hold_id' => $hold?->id, 'approval_id' => $approvalId,
            'request_key' => $data['request_key'], 'request_hash' => $hash, 'sale_date' => $invoiceData['invoice_date'],
            'cash_tendered_minor' => $tendered, 'cash_change_minor' => $tendered - $cash,
            'receipt_settings' => json_encode([
                'counter' => $counter->name, 'counter_code' => $counter->code, 'cashier' => $context->membership->user->name,
                'paper_mm' => $counter->paper_mm, 'header' => $counter->receipt_header, 'footer' => $counter->receipt_footer,
                'return_policy' => $this->catalog->settings($context)->return_policy,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        if ($cash > 0) {
            $this->registers->cash($context, $shift, 'sale', $cash, ['invoice_id' => $invoice->id]);
        }
        if ($hold) {
            DB::table('pos_holds')->where('id', $hold->id)->update([
                'status' => 'sold', 'version' => $hold->version + 1, 'updated_at' => now(), 'updated_by' => $context->membership->user_id,
            ]);
        }

        return (clone $transactions)->find($id);
    }

    public function requestApproval(BusinessDataContext $context, stdClass $shift, array $data): int
    {
        $quote = $this->catalog->quote($context, $shift, $data);
        abort_unless($quote['requires_approval'] && hash_equals($quote['hash'], $data['quote_hash']), 409, 'Refresh the quote before requesting approval.');
        if ($quote['approval']) {
            return $quote['approval']->id;
        }
        return DB::table('pos_discount_approvals')->insertGetId([
            ...$this->registers->scope($shift), 'requested_by' => $context->membership->user_id, 'quote_hash' => $quote['hash'],
            'reason' => $data['reason'], 'discount_minor' => $quote['totals']['discount_minor'],
            'total_minor' => $quote['totals']['total_minor'], 'created_at' => now(),
            'lines' => json_encode(array_map(fn ($line) => [
                'name' => $line['item']->name, 'code' => $line['item']->code, 'unit' => $line['item']->unit,
                'quantity_milli' => $line['quantity_milli'], 'discount_minor' => $line['discount_minor'], 'total_minor' => $line['total_minor'],
            ], $quote['lines']), JSON_THROW_ON_ERROR),
        ]);
    }

    public function approve(BusinessDataContext $context, int $id): void
    {
        $approval = $this->access->records($context, 'pos_discount_approvals')->lockForUpdate()->find($id);
        abort_unless($approval, 404);
        $shift = $this->access->records($context, 'pos_shifts')->whereNull('closed_at')->find($approval->shift_id);
        abort_unless($shift, 409, 'The shift has closed.');
        $counter = $this->registers->availableCounters($context)->where('pos_counters.id', $shift->counter_id)->first();
        abort_unless($counter, 409, 'The counter or warehouse is unavailable.');
        if (! $approval->approved_at) {
            DB::table('pos_discount_approvals')->where('id', $id)->update([
                'approved_by' => $context->membership->user_id, 'approved_at' => now(),
            ]);
        }
    }
}
