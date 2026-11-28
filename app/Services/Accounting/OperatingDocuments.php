<?php

namespace App\Services\Accounting;

use App\Enums\BusinessRole;
use App\Services\Billing\BillingAmounts;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class OperatingDocuments
{
    public function __construct(private readonly AccountingAccess $access, private readonly AccountingPeriods $periods,
        private readonly ChartOfAccounts $chart, private readonly Journals $journals) {}

    public function category(BusinessDataContext $context, array $data): void
    {
        $tenant = $context->tenant()->id;
        $account = $this->chart->records($tenant)->whereNull('branch_id')->where('active', true)->where('postable', true)
            ->where('controlled', false)->find($data['account_id']);
        if (! $account || $account->classification !== $data['kind'] || ($data['kind'] === 'income' && $account->subtype !== 'other')) {
            throw ValidationException::withMessages(['account_id' => 'Choose a shared operating expense or other-income account for this category.']);
        }
        $categories = DB::table('accounting_categories')->where('tenant_id', $tenant)->where('kind', $data['kind'])->where('name', $data['name']);
        if ($categories->exists()) {
            throw ValidationException::withMessages(['name' => 'A category with this name already exists.']);
        }
        DB::table('accounting_categories')->insert(['tenant_id' => $tenant, 'kind' => $data['kind'], 'name' => $data['name'], 'account_id' => $account->id]);
    }

    public function save(BusinessDataContext $context, string $kind, array $data, ?stdClass $existing): int
    {
        $branch = $context->requireBranch()->id;
        $tenant = $context->tenant()->id;
        $this->periods->initialized($tenant);
        $duplicates = $this->access->records($context, 'accounting_documents', false);
        if (! $existing && ($prior = (clone $duplicates)->where('request_key', $data['request_key'])->first())) {
            abort_unless((int) $prior->branch_id === $branch && $prior->kind === $kind && $prior->created_by === $context->membership->user_id, 409);

            return $prior->id;
        }
        if ($existing && $existing->status !== 'draft') {
            throw ValidationException::withMessages(['document' => 'Only drafts can be changed.']);
        }
        abort_if($existing && $context->membership->role === BusinessRole::Manager
            && $existing->created_by !== $context->membership->user_id, 403);
        $category = DB::table('accounting_categories')->where('tenant_id', $tenant)->where('kind', $kind)->where('active', true)
            ->find($data['category_id']) ?? abort(404);
        $base = BillingAmounts::input($data['amount'], 2, 'amount');
        $taxes = [];
        foreach (['cgst', 'sgst', 'utgst', 'igst'] as $component) {
            $taxes[$component.'_minor'] = $kind === 'expense' ? BillingAmounts::input($data[$component] ?? '0', 2, $component) : 0;
        }
        $gst = array_sum($taxes);
        if ($base <= 0 || $gst > $base || ($gst && ! $this->validTax($taxes))) {
            throw ValidationException::withMessages(['amount' => 'Enter a positive base and either local CGST with SGST or UTGST, or IGST.']);
        }
        $supplier = $data['supplier_id'] ?? null;
        $reference = isset($data['reference']) ? mb_strtoupper($data['reference']) : null;
        if ($supplier) {
            abort_unless($kind === 'expense', 422);
            DB::table('purchase_suppliers')->where('tenant_id', $tenant)->where('active', true)->find($supplier) ?? abort(404);
            if (! $reference) {
                throw ValidationException::withMessages(['reference' => 'Enter the supplier’s reference so this obligation can be checked for duplicates.']);
            }
            if (DB::table('purchase_invoices')->where('tenant_id', $tenant)->where('supplier_id', $supplier)->whereRaw('UPPER(supplier_reference) = ?', [$reference])->exists()
                || (clone $duplicates)->where('kind', 'expense')->whereIn('status', ['draft', 'posted'])->where('supplier_id', $supplier)
                    ->where('reference', $reference)->when($existing, fn (Builder $rows) => $rows->where('id', '!=', $existing->id))->exists()) {
                throw ValidationException::withMessages(['reference' => 'This supplier obligation is already recorded.']);
            }
        }
        if ($kind === 'income' && $reference && (DB::table('sales_invoices')->where('tenant_id', $tenant)->where('number', $reference)->exists()
            || DB::table('sales_payments')->where('tenant_id', $tenant)->whereRaw('UPPER(reference) = ?', [$reference])->exists())) {
            throw ValidationException::withMessages(['reference' => 'Record sales and their payments using Billing.']);
        }
        $method = $data['method'] ?? null;
        $settlement = $method ? $this->settlement($context, $method) : null;
        if ($kind === 'income' && ! $settlement) {
            throw ValidationException::withMessages(['method' => 'Choose the method used to receive the income.']);
        }
        $row = [
            'category_id' => $category->id, 'account_id' => $category->account_id, 'supplier_id' => $supplier,
            'payee' => $data['payee'] ?? null, 'description' => $data['description'], 'notes' => $data['notes'] ?? null,
            'document_date' => $data['document_date'], 'due_on' => $kind === 'expense' ? ($data['due_on'] ?? null) : null,
            'reference' => $reference, 'base_minor' => $base, ...$taxes, 'total_minor' => $base + $gst,
            'payment_method' => $method, 'settlement_id' => $settlement, 'updated_at' => now(),
        ];
        if ($existing) {
            $duplicates->where('id', $existing->id)->update($row);

            return $existing->id;
        }

        return DB::table('accounting_documents')->insertGetId([
            ...$row, 'tenant_id' => $tenant, 'branch_id' => $branch, 'kind' => $kind, 'status' => 'draft',
            'request_key' => $data['request_key'], 'created_by' => $context->membership->user_id, 'created_at' => now(),
        ]);
    }

    public function approve(BusinessDataContext $context, stdClass $document): void
    {
        if ($document->status === 'posted') {
            return;
        }
        if ($document->status !== 'draft') {
            throw ValidationException::withMessages(['document' => 'Only draft documents can be approved and posted.']);
        }
        $tenant = $context->tenant()->id;
        $settings = $this->periods->initialized($tenant);
        if ($context->membership->role === BusinessRole::Manager) {
            abort_unless($document->kind === 'expense' && $document->total_minor <= $settings->manager_approval_minor
                && $document->created_by !== $context->membership->user_id, 403, 'A separate authorized approver is required for this document.');
        }
        $paid = $document->settlement_id ? $document->total_minor : 0;
        $lines = $document->kind === 'income' ? [
            $this->journals->line($document->settlement_id, $document->total_minor),
            $this->journals->line($document->account_id, -$document->total_minor),
        ] : [
            $this->journals->line($document->account_id, $document->base_minor),
            $this->journals->line($document->settlement_id ?? $this->chart->system($tenant, 'expense_payable'), -$document->total_minor),
        ];
        foreach (['cgst', 'sgst', 'utgst', 'igst'] as $tax) {
            $amount = $document->{$tax.'_minor'};
            if ($amount) {
                $lines[] = $this->journals->line($this->chart->system($tenant, 'input_'.$tax), $amount);
            }
        }
        $journal = $this->journals->source($tenant, $document->branch_id, $document->created_by, $document->document_date, $document->kind,
            $document->id, $document->description, $lines, $context->membership->user_id);
        $this->access->exactScope($context, 'accounting_documents')->where('id', $document->id)->update([
            'status' => 'posted', 'journal_id' => $journal, 'paid_minor' => $paid, 'approved_by' => $context->membership->user_id,
            'approved_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function payment(BusinessDataContext $context, stdClass $document, array $data): void
    {
        $tenant = $context->tenant()->id;
        $amount = BillingAmounts::input($data['amount'], 2, 'amount');
        $payments = DB::table('accounting_expense_payments')->where('tenant_id', $tenant);
        $prior = (clone $payments)->where('request_key', $data['request_key'])->first();
        if ($prior) {
            abort_unless((int) $prior->document_id === (int) $document->id && (int) $prior->amount_minor === $amount
                && $prior->method === $data['method'] && $prior->paid_on === $data['paid_on'], 409);

            return;
        }
        if ($document->kind !== 'expense' || $document->status !== 'posted' || $amount <= 0 || $amount > $document->total_minor - $document->paid_minor
            || $data['paid_on'] < $document->document_date) {
            throw ValidationException::withMessages(['amount' => 'Enter a positive payment within the unpaid balance of a posted expense.']);
        }
        $settlement = $this->settlement($context, $data['method']);
        $id = DB::table('accounting_expense_payments')->insertGetId([
            'tenant_id' => $tenant, 'document_id' => $document->id, 'settlement_id' => $settlement, 'request_key' => $data['request_key'],
            'paid_on' => $data['paid_on'], 'amount_minor' => $amount, 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
            'created_by' => $context->membership->user_id, 'created_at' => now(),
        ]);
        $journal = $this->journals->source($tenant, $document->branch_id, $context->membership->user_id, $data['paid_on'], 'expense_payment', $id,
            'Expense payment #'.$document->id, [
                $this->journals->line($this->chart->system($tenant, 'expense_payable'), $amount), $this->journals->line($settlement, -$amount),
            ]);
        $payments->where('id', $id)->update(['journal_id' => $journal]);
        $this->access->exactScope($context, 'accounting_documents')->where('id', $document->id)->increment('paid_minor', $amount, ['updated_at' => now()]);
    }

    public function reverse(BusinessDataContext $context, stdClass $document, string $day, string $reason): void
    {
        if ($document->status === 'reversed') {
            return;
        }
        if ($document->status !== 'posted') {
            throw ValidationException::withMessages(['document' => 'Only a posted document can be reversed.']);
        }
        $tenant = $context->tenant()->id;
        $paymentJournals = DB::table('accounting_expense_payments')->where('tenant_id', $tenant)->where('document_id', $document->id)->pluck('journal_id');
        $journals = DB::table('accounting_journals')->where('tenant_id', $tenant)->whereIn('id', [$document->journal_id, ...$paymentJournals])
            ->orderByDesc('id')->lockForUpdate()->get();
        foreach ($journals as $journal) {
            $this->journals->reverse($context, $journal, $day, $reason);
        }
        $this->access->exactScope($context, 'accounting_documents')->where('id', $document->id)->update(['status' => 'reversed', 'updated_at' => now()]);
    }

    public function reversePayment(BusinessDataContext $context, stdClass $document, int $id, string $day, string $reason): void
    {
        $tenant = $context->tenant()->id;
        $payment = DB::table('accounting_expense_payments')->where('tenant_id', $tenant)->where('document_id', $document->id)->find($id) ?? abort(404);
        if ($document->status !== 'posted' || $document->kind !== 'expense') {
            throw ValidationException::withMessages(['document' => 'Reverse individual payments only on a posted expense.']);
        }
        $entries = DB::table('accounting_journals')->where('tenant_id', $tenant);
        if ((clone $entries)->where('reverses_id', $payment->journal_id)->exists()) {
            return;
        }
        $original = $entries->lockForUpdate()->find($payment->journal_id) ?? abort(404);
        $this->journals->reverse($context, $original, $day, $reason);
        $this->access->exactScope($context, 'accounting_documents')->where('id', $document->id)
            ->decrement('paid_minor', $payment->amount_minor, ['updated_at' => now()]);
    }

    private function settlement(BusinessDataContext $context, string $method): int
    {
        $account = $this->chart->method($context->tenant()->id, $context->branch?->id, $method);
        if (! $account) {
            throw ValidationException::withMessages(['method' => 'Configure a ledger account for this payment method.']);
        }

        return $account;
    }

    private function validTax(array $tax): bool
    {
        $local = $tax['sgst_minor'] + $tax['utgst_minor'];

        return $tax['igst_minor'] ? $tax['cgst_minor'] === 0 && $local === 0
            : abs($tax['cgst_minor'] - $local) <= 1 && ($tax['sgst_minor'] === 0 || $tax['utgst_minor'] === 0);
    }
}
