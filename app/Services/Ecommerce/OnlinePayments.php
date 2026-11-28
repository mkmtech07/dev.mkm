<?php

namespace App\Services\Ecommerce;

use App\Models\Billing\SalesInvoice;
use App\Services\Accounting\AccountingPeriods;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\OperationalAccounting;
use App\Services\Accounting\SourcePosting;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesAdjustments;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/** All writes run under the shared tenant lock. Billing remains the invoice settlement ledger. */
class OnlinePayments
{
    public const REFERENCE = 'regex:/\A[A-Za-z0-9][A-Za-z0-9 ._\/-]{0,119}\z/';

    public function __construct(private readonly RetailPaymentProvider $provider, private readonly SalesAdjustments $ledger,
        private readonly OperationalAccounting $accounting, private readonly AccountingPeriods $periods,
        private readonly ChartOfAccounts $chart, private readonly Storefront $stores, private readonly SourcePosting $sources) {}

    public function submissions(stdClass $order): Builder
    {
        return DB::table('online_payment_submissions')->where('tenant_id', $order->tenant_id)->where('order_id', $order->id);
    }

    public function refunds(stdClass $order): Builder
    {
        return DB::table('online_payment_refunds')->where('tenant_id', $order->tenant_id)->where('order_id', $order->id);
    }

    public function evidenceDirectory(stdClass $order): string
    {
        return 'online-payment-evidence/'.$order->tenant_id.'/'.$order->id;
    }

    public function submit(stdClass $order, array $data, ?UploadedFile $evidence): void
    {
        $amount = BillingAmounts::input($data['amount'], 2, 'amount');
        $table = $this->submissions($order);
        $existing = (clone $table)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            $file = $evidence ? hash_file('sha256', $evidence->getRealPath()).'.'.strtolower($evidence->getClientOriginalExtension()) : null;
            abort_unless($existing->reference === $data['reference'] && (int) $existing->submitted_minor === $amount
                && ($existing->evidence_path ? basename($existing->evidence_path) : null) === $file, 409, 'This payment submission key has already been used.');

            return;
        }
        if (! $this->canSubmit($order) || $amount <= 0 || $amount > $this->outstanding($order)) {
            throw ValidationException::withMessages(['amount' => 'Submit one payment at a time, within the outstanding order balance.']);
        }
        $table->insert([
            'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'request_key' => $data['request_key'],
            'method' => $order->payment_method, 'reference' => $data['reference'], 'submitted_minor' => $amount,
            'status' => 'pending', 'evidence_path' => $evidence ? SupportingDocuments::store($evidence, $this->evidenceDirectory($order)) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function canSubmit(stdClass $order): bool
    {
        return isset(ManualPaymentProvider::METHODS[$order->payment_method])
            && ! in_array($order->status, ['completed', 'cancelled', 'expired'], true)
            && (! $order->expires_at || $order->expires_at > now()->toDateTimeString())
            && $this->outstanding($order) > 0
            && ! $this->submissions($order)->where('status', 'pending')->exists();
    }

    private function outstanding(stdClass $order): int
    {
        return $order->invoice_id ? (int) SalesInvoice::query()->where('tenant_id', $order->tenant_id)->whereKey($order->invoice_id)->value('balance_minor')
            : max(0, $order->total_minor - $this->confirmed($order));
    }

    public function confirmed(stdClass $order): int
    {
        return (int) $this->submissions($order)->where('status', 'confirmed')->sum('confirmed_minor');
    }

    public function review(BusinessDataContext $context, stdClass $order, int $id, string $decision, array $data): bool
    {
        $row = $this->submissions($order)->lockForUpdate()->find($id) ?? abort(404);
        $amount = $decision === 'confirm' ? BillingAmounts::input($data['amount'], 2, 'amount') : null;
        $status = $decision === 'confirm' ? 'confirmed' : 'rejected';
        if ($row->status !== 'pending') {
            abort_unless($row->status === $status && $row->review_note === $data['note']
                && ($amount === null || ((int) $row->confirmed_minor === $amount && $row->receipt_date === ($data['receipt_date'] ?? $row->receipt_date))),
                409, 'This submission already has a recorded review.');

            return false;
        }
        $changes = ['status' => $status, 'review_note' => $data['note'], 'reviewed_by' => $context->membership->user_id,
            'reviewed_at' => now(), 'updated_at' => now()];
        if ($decision === 'confirm') {
            $proof = $this->provider->verifyPayment($context, $order, $row, $data);
            $date = $data['receipt_date'] ?? today(Gst::TIMEZONE)->toDateString();
            $placedOn = Carbon::parse($order->created_at)->setTimezone(Gst::TIMEZONE)->toDateString();
            if ($date < $placedOn || $amount <= 0 || $amount > $this->outstanding($order)
                || ($amount !== (int) $row->submitted_minor && empty($data['note']))) {
                throw ValidationException::withMessages(['amount' => 'Confirm a positive receipt within the balance, on or after placement. Explain any amount correction.']);
            }
            if (DB::table('online_payment_submissions')->where('tenant_id', $order->tenant_id)->where('confirmed_reference_key', $proof['reference_key'])->exists()) {
                throw ValidationException::withMessages(['reference' => 'This payment reference is already confirmed for this business.']);
            }
            $invoice = $order->invoice_id ? $context->branchRecords(SalesInvoice::class)->where('status', 'issued')->lockForUpdate()->findOrFail($order->invoice_id) : null;
            $advance = ! $invoice || $date < $invoice->invoice_date->toDateString();
            if ($advance) {
                self::validateAdvanceTax($this->stores->decode($order->snapshot)['document']);
            }
            $account = $this->settlementAccount($context, $row->method, $date);
            $changes += ['confirmed_minor' => $amount, 'confirmed_reference_key' => $proof['reference_key'], 'receipt_date' => $date,
                'received_as_advance' => $advance, 'settlement_account_id' => $account, 'verification_mode' => $proof['verification_mode']];
            $changes['reviewed_by'] = $proof['reviewed_by'];
            $changes['reviewed_at'] = $proof['reviewed_at'];
            $row = (object) [...(array) $row, ...$changes];
            if ($advance) {
                $this->accounting->onlineAdvance($context, $order, 'online_advance_receipt', $id, $date, $amount, $account);
            }
            if ($invoice) {
                $payment = $this->apply($context, $invoice, $row);
                $changes += ['invoice_id' => $invoice->id, 'ledger_payment_id' => $payment];
            }
        }
        $this->submissions($order)->where('id', $id)->update($changes);
        if ($decision === 'confirm') {
            $closed = in_array($order->status, ['cancelled', 'expired'], true);
            $changes = ['payment_status' => $closed ? 'refund_pending' : ($this->outstanding($order) === 0 ? 'paid' : 'partial')];
            if (! $closed && $order->status === 'placed' && $order->expires_at && $order->expires_at <= now()->toDateTimeString()) {
                DB::table('online_stock_reservations')->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
                    ->where('status', 'active')->update(['status' => 'released', 'updated_at' => now()]);
                $changes = ['status' => 'expired', 'payment_status' => 'refund_pending', 'fulfillment_status' => 'cancelled'];
            }
            $this->updateOrder($order, [...$changes, 'expires_at' => null]);
        }

        return true;
    }

    public static function validateAdvanceTax(array $document): void
    {
        foreach ($document['lines'] as $line) {
            if ($line['item_snapshot']['type'] === 'service' && $line['tax_bps'] > 0) {
                throw ValidationException::withMessages(['payment_method' => 'Advance payments are unavailable for an order with a taxable service, including taxable delivery. Choose an eligible cash or fulfillment option.']);
            }
        }
    }

    public function applyAdvances(BusinessDataContext $context, stdClass $order, SalesInvoice $invoice): string
    {
        $rows = $this->submissions($order)->where('status', 'confirmed')->whereNull('ledger_payment_id')->orderBy('id')->get();
        foreach ($rows as $row) {
            $payment = $this->apply($context, $invoice, $row);
            $this->submissions($order)->where('id', $row->id)->update(['invoice_id' => $invoice->id, 'ledger_payment_id' => $payment, 'updated_at' => now()]);
        }

        return $invoice->balance_minor === 0 ? 'paid' : ($invoice->paid_minor > 0 ? 'partial' : 'pending');
    }

    private function apply(BusinessDataContext $context, SalesInvoice $invoice, stdClass $row): int
    {
        $date = $row->received_as_advance ? today(Gst::TIMEZONE)->toDateString() : $row->receipt_date;
        if ($row->received_as_advance) {
            $this->settlementAccount($context, $row->method, $date);
        }

        return $this->ledger->payment($context, $invoice, [
            'request_key' => (string) Str::uuid(), 'amount' => BillingAmounts::format($row->confirmed_minor), 'method' => $row->method,
            'payment_date' => $date, 'reference' => $row->reference, 'notes' => 'Confirmed storefront payment',
        ], applyAdvance: (bool) $row->received_as_advance, settlementAccount: $row->settlement_account_id)->id;
    }

    public function refundAdvance(BusinessDataContext $context, stdClass $order, int $id, array $data): bool
    {
        $submission = $this->submissions($order)->where('status', 'confirmed')->whereNull('ledger_payment_id')->find($id) ?? abort(404);
        $amount = BillingAmounts::input($data['amount'], 2, 'amount');
        if ($this->refundReplayed($order, $data, $amount, submission: $id)) {
            return false;
        }
        $remaining = $submission->confirmed_minor - $this->refunds($order)->where('submission_id', $id)->sum('amount_minor');
        if ($order->invoice_id || ! in_array($order->status, ['cancelled', 'expired'], true) || $amount <= 0 || $amount > $remaining) {
            throw ValidationException::withMessages(['amount' => 'The refund must fit a confirmed, unapplied advance on a closed order.']);
        }
        $date = today(Gst::TIMEZONE)->toDateString();
        $this->settlementAccount($context, $submission->method, $date);
        $refund = $this->recordRefund($context, $order, $submission->method, $amount, $data, ['submission_id' => $id]);
        $this->accounting->onlineAdvance($context, $order, 'online_advance_refund', $refund, $date, -$amount, $submission->settlement_account_id);
        $refunded = (int) $this->refunds($order)->whereNotNull('submission_id')->sum('amount_minor');
        $this->updateOrder($order, ['payment_status' => $refunded === $this->confirmed($order) ? 'refunded' : 'partial_refund']);

        return true;
    }

    public function refundReplayed(stdClass $order, array $data, int $amount, ?int $submission = null, ?int $return = null): bool
    {
        $existing = DB::table('online_payment_refunds')->where('tenant_id', $order->tenant_id)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless($existing->order_id === $order->id && $existing->submission_id === $submission && $existing->return_id === $return
                && $existing->amount_minor === $amount && $existing->reference === ($data['reference'] ?? null) && $existing->note === $data['note']
                && (! isset($data['payment_id']) || $existing->original_payment_id === (int) $data['payment_id']), 409, 'This refund key has already been used.');
        }

        return $existing !== null;
    }

    public function recordRefund(BusinessDataContext $context, stdClass $order, string $method, int $amount, array $data, array $source): int
    {
        $proof = $this->provider->verifyRefund($context, $order, $method, $amount, $data);
        if ($proof['reference_key'] && DB::table('online_payment_refunds')->where('tenant_id', $order->tenant_id)->where('reference_key', $proof['reference_key'])->exists()) {
            throw ValidationException::withMessages(['reference' => 'This refund reference is already recorded.']);
        }

        return $this->refunds($order)->insertGetId([
            'tenant_id' => $order->tenant_id, 'order_id' => $order->id, ...$source, 'request_key' => $data['request_key'],
            'method' => $method, 'amount_minor' => $amount, 'note' => $data['note'], 'actor_id' => $proof['actor_id'],
            'reference' => $proof['reference'], 'reference_key' => $proof['reference_key'],
            'refund_date' => today(Gst::TIMEZONE)->toDateString(), 'created_at' => now(),
        ]);
    }

    public function settlementAccount(BusinessDataContext $context, string $method, string $date): ?int
    {
        $tenant = $context->tenant()->id;
        if (! $this->periods->settings($tenant)?->initialized_at) {
            return null;
        }
        $this->periods->openPeriod($tenant, $date);
        $account = $this->chart->method($tenant, $context->requireBranch()->id, $method);
        if (! $account) {
            throw ValidationException::withMessages(['payment' => 'Configure the Accounting settlement mapping for this payment method.']);
        }

        return $account;
    }

    public function refundAccount(BusinessDataContext $context, stdClass $order, \App\Models\Billing\SalesPayment $payment, string $date): ?int
    {
        $current = $this->settlementAccount($context, $payment->method, $date);
        $settlement = $this->submissions($order)->where('ledger_payment_id', $payment->id)->value('settlement_account_id');
        if ($settlement) {
            return (int) $settlement;
        }
        $journal = $this->sources->originalPayment($order->tenant_id, $payment->id);
        $original = collect($journal)->firstWhere('amount_minor', '>', 0);

        return $original['account_id'] ?? $current;
    }

    private function updateOrder(stdClass $order, array $changes): void
    {
        DB::table('online_orders')->where('tenant_id', $order->tenant_id)->where('id', $order->id)
            ->update([...$changes, 'updated_at' => now()]);
    }
}
