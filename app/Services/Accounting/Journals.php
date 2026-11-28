<?php

namespace App\Services\Accounting;

use App\Services\Billing\BillingAmounts;
use App\Services\BusinessDataContext;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** All mutations are called under the workspace tenant lock and the source transaction. */
class Journals
{
    public const MANUAL = ['journal', 'receipt', 'payment', 'contra', 'opening'];

    public const LIQUID = ['cash', 'bank', 'clearing'];

    public function __construct(private readonly ChartOfAccounts $chart, private readonly AccountingPeriods $periods) {}

    public function input(array $rows): array
    {
        $lines = [];
        foreach ($rows as $index => $row) {
            if (empty($row['account_id']) && ($row['debit'] ?? null) === null && ($row['credit'] ?? null) === null) {
                continue;
            }
            $debit = BillingAmounts::input($row['debit'] ?? '0', 2, "lines.$index.debit");
            $credit = BillingAmounts::input($row['credit'] ?? '0', 2, "lines.$index.credit");
            if (empty($row['account_id']) || ($debit > 0) === ($credit > 0)) {
                throw ValidationException::withMessages(["lines.$index" => 'Choose an account and enter exactly one positive debit or credit.']);
            }
            $lines[] = $this->line((int) $row['account_id'], $debit - $credit, $row['customer_id'] ?? null, $row['supplier_id'] ?? null);
        }

        return $lines;
    }

    public function line(int $account, int $amount, ?int $customer = null, ?int $supplier = null): array
    {
        return ['account_id' => $account, 'amount_minor' => $amount, 'customer_id' => $customer, 'supplier_id' => $supplier];
    }

    public function previewOpening(BusinessDataContext $context, array $lines): void
    {
        if ($lines) {
            $this->validate($context->tenant()->id, $context->branch?->id, $lines, 'opening');
        }
    }

    public function draft(BusinessDataContext $context, array $data, array $lines, ?stdClass $existing = null): stdClass
    {
        $tenant = $context->tenant()->id;
        $branch = $context->branch?->id;
        $journals = DB::table('accounting_journals')->where('tenant_id', $tenant);
        $duplicate = $existing ? null : (clone $journals)->where('request_key', $data['request_key'])->first();
        if ($duplicate) {
            abort_unless($duplicate->branch_id === $branch && $duplicate->created_by === $context->membership->user_id, 409);
            if ($duplicate->kind !== $data['kind'] || $duplicate->journal_date !== $data['journal_date']
                || $duplicate->reference !== ($data['reference'] ?? null) || $duplicate->narration !== $data['narration']
                || $this->lines($duplicate->id) != $lines) {
                throw ValidationException::withMessages(['request_key' => 'This submitted key belongs to a different voucher. Open the saved draft or start a new voucher.']);
            }

            return $duplicate;
        }
        if ($existing && ($existing->status !== 'draft' || $existing->kind !== $data['kind'])) {
            throw ValidationException::withMessages(['journal' => 'Posted journals are immutable and a draft retains its voucher type.']);
        }
        $this->validate($tenant, $branch, $lines, $data['kind']);
        $values = ['journal_date' => $data['journal_date'], 'kind' => $data['kind'], 'narration' => $data['narration'],
            'reference' => $data['reference'] ?? null, 'updated_at' => now()];
        if ($existing) {
            $id = $existing->id;
            (clone $journals)->where('id', $id)->update($values);
            DB::table('accounting_lines')->where('journal_id', $id)->delete();
        } else {
            $id = DB::table('accounting_journals')->insertGetId([...$values, 'tenant_id' => $tenant, 'branch_id' => $branch,
                'request_key' => $data['request_key'], 'created_by' => $context->membership->user_id, 'created_at' => now()]);
        }
        $this->storeLines($tenant, $id, $lines);

        return $journals->find($id);
    }

    public function post(BusinessDataContext $context, stdClass $journal): int
    {
        if ($journal->status === 'posted') {
            return $journal->id;
        }
        $tenant = $context->tenant()->id;
        $lines = $this->lines($journal->id);
        $this->validate($tenant, $journal->branch_id, $lines, $journal->kind);
        if ($journal->kind === 'opening') {
            $settings = $this->periods->initialized($tenant);
            if ($journal->journal_date !== $settings->starts_on || DB::table('accounting_journals')->where('tenant_id', $tenant)
                ->where('branch_id', $journal->branch_id)->where('status', 'posted')->exists()) {
                throw ValidationException::withMessages(['journal' => 'Post opening balances at commencement, before any posted entries in this scope.']);
            }
        }
        $this->stamp($tenant, $journal->id, $journal->journal_date, $context->membership->user_id);

        return $journal->id;
    }

    public function source(int $tenant, ?int $branch, int $actor, string $date, string $type, int $sourceId, string $narration, array $lines,
        ?int $postedBy = null, ?int $reverses = null): int
    {
        $source = ['tenant_id' => $tenant, 'source_type' => $type, 'source_id' => $sourceId];
        $exists = DB::table('accounting_journals')->where($source)->value('id');
        if ($exists) {
            return (int) $exists;
        }

        return $this->insertPosted($tenant, $branch, $actor, $date, $narration, $lines, [
            ...$source, 'kind' => $reverses ? 'reversal' : 'source', 'reverses_id' => $reverses,
        ], $postedBy ?? $actor);
    }

    public function reverse(BusinessDataContext $context, stdClass $entry, string $date, string $reason): int
    {
        $tenant = $context->tenant()->id;
        $existing = DB::table('accounting_journals')->where('tenant_id', $tenant)->where('reverses_id', $entry->id)->value('id');
        if ($existing) {
            return (int) $existing;
        }
        if ($entry->status !== 'posted' || $entry->reverses_id || $date < $entry->journal_date) {
            throw ValidationException::withMessages(['journal' => 'Choose an original posted journal and a date on or after its posting date.']);
        }
        $lines = $this->inverse($entry->id);

        return $this->insertPosted($tenant, $entry->branch_id, $context->membership->user_id, $date, $reason, $lines,
            ['kind' => 'reversal', 'reverses_id' => $entry->id], $context->membership->user_id);
    }

    public function inverse(int $id): array
    {
        return array_map(fn (array $line) => [...$line, 'amount_minor' => -$line['amount_minor']], $this->lines($id));
    }

    private function insertPosted(int $tenant, ?int $branch, int $actor, string $date, string $narration, array $lines, array $attributes, int $postedBy): int
    {
        $this->validate($tenant, $branch, $lines, 'source');
        $id = DB::table('accounting_journals')->insertGetId([
            'tenant_id' => $tenant, 'branch_id' => $branch, 'created_by' => $actor, 'journal_date' => $date, 'narration' => $narration,
            'created_at' => now(), 'updated_at' => now(), ...$attributes,
        ]);
        $this->storeLines($tenant, $id, $lines);
        $this->stamp($tenant, $id, $date, $postedBy);

        return $id;
    }

    private function validate(int $tenant, ?int $branch, array $lines, string $kind): void
    {
        $sum = BigInteger::zero();
        $ids = array_unique(array_column($lines, 'account_id'));
        $accounts = $this->chart->records($tenant)->whereIn('id', $ids)->get()->keyBy('id');
        if (count($lines) < 2 || count($ids) < 2) {
            throw ValidationException::withMessages(['lines' => 'A journal needs at least two distinct posting accounts.']);
        }
        foreach ($lines as $line) {
            $account = $accounts->get($line['account_id']);
            $amount = $line['amount_minor'];
            if (! is_int($amount) || $amount === 0 || ! $account?->active || ! $account->postable
                || ($account->branch_id !== null && (int) $account->branch_id !== $branch)
                || ($account->controlled && ! in_array($kind, ['opening', 'source'], true))) {
                throw ValidationException::withMessages(['lines' => 'Use active posting accounts in the entry scope. Protected controls require their source workflow.']);
            }
            $liquid = in_array($account->subtype, self::LIQUID, true);
            $allowed = match ($kind) {
                'receipt' => $liquid === ($amount > 0),
                'payment' => $liquid === ($amount < 0),
                'contra' => $liquid,
                'opening' => in_array($account->classification, ['asset', 'liability', 'equity'], true),
                default => true,
            };
            if (! $allowed) {
                throw ValidationException::withMessages(['lines' => 'The account or debit and credit direction is unavailable for this voucher type.']);
            }
            if ($kind !== 'source') {
                $this->validateParty($tenant, $account, $line);
            }
            $sum = $sum->plus($amount);
        }
        if (! $sum->isZero()) {
            throw ValidationException::withMessages(['lines' => 'Total debits must equal total credits.']);
        }
    }

    private function validateParty(int $tenant, stdClass $account, array $line): void
    {
        $customer = $line['customer_id'] ?? null;
        $supplier = $line['supplier_id'] ?? null;
        $customerControl = in_array($account->system_key, ['receivable', 'customer_credit', 'advances'], true);
        $supplierControl = in_array($account->system_key, ['payable', 'supplier_credit'], true);
        if (($customerControl && ! $customer) || ($supplierControl && ! $supplier)
            || ($customer && (! $customerControl || ! DB::table('tenant_customers')->where('tenant_id', $tenant)->where('id', $customer)->exists()))
            || ($supplier && (! $supplierControl || ! DB::table('purchase_suppliers')->where('tenant_id', $tenant)->where('id', $supplier)->exists()))) {
            throw ValidationException::withMessages(['lines' => 'Opening customer and supplier control balances require an eligible party from this business.']);
        }
    }

    private function lines(int $id): array
    {
        return DB::table('accounting_lines')->where('journal_id', $id)->orderBy('id')
            ->get(['account_id', 'amount_minor', 'customer_id', 'supplier_id'])->map(fn (stdClass $line) => [
                ...(array) $line, 'amount_minor' => (int) $line->amount_minor,
            ])->all();
    }

    private function storeLines(int $tenant, int $id, array $lines): void
    {
        DB::table('accounting_lines')->insert(array_map(fn (array $line) => [
            ...$line, 'tenant_id' => $tenant, 'journal_id' => $id,
        ], $lines));
    }

    private function stamp(int $tenant, int $id, string $date, int $actor): void
    {
        $period = $this->periods->openPeriod($tenant, $date);
        $scope = ['tenant_id' => $tenant, 'year_id' => $period->year_id];
        DB::table('accounting_sequences')->insertOrIgnore($scope);
        $sequence = DB::table('accounting_sequences')->where($scope);
        $number = (int) (clone $sequence)->lockForUpdate()->value('last_number') + 1;
        $sequence->update(['last_number' => $number]);
        $year = DB::table('accounting_years')->where('tenant_id', $tenant)->where('id', $period->year_id)->value('starts_on');
        DB::table('accounting_journals')->where('tenant_id', $tenant)->where('id', $id)->update([
            'status' => 'posted', 'period_id' => $period->id, 'number' => sprintf('J/%s/%06d', substr($year, 0, 4), $number),
            'posted_at' => now(), 'posted_by' => $actor, 'updated_at' => now(),
        ]);
    }
}
