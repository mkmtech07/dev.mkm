<?php

namespace App\Services\Accounting;

use App\Services\BusinessDataContext;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Capture within the same tenant-locked transaction as the operational source. */
class SourcePosting
{
    public function __construct(private readonly AccountingPeriods $periods, private readonly ModuleEntitlements $modules,
        private readonly Journals $journals, private readonly ChartOfAccounts $chart) {}

    public function record(BusinessDataContext $context, string $type, int $id, string $date, string $narration,
        Closure $entries, ?int $reversedPayment = null, ?array $origin = null): void
    {
        $tenant = $context->tenant()->id;
        if (! $this->periods->settings($tenant)?->initialized_at) {
            return;
        }
        $identity = ['tenant_id' => $tenant, 'source_type' => $type, 'source_id' => $id];
        $table = DB::table('accounting_sources');
        if ((clone $table)->where($identity)->exists()) {
            return;
        }
        $branch = $origin['branch_id'] ?? $context->branch?->id;
        $lines = array_values(array_filter($entries($tenant, $branch), fn (array $line) => $line['amount_minor'] !== 0));
        $blockedByQueue = (clone $table)->where('tenant_id', $tenant)->whereIn('status', ['pending', 'failed'])->exists();
        $status = $lines ? 'pending' : 'neutral';
        $payload = ['narration' => $narration, 'lines' => $lines, 'reversed_payment' => $reversedPayment, 'reverses_source' => $origin['reverses_source'] ?? null];
        $event = $table->insertGetId([
            ...$identity, 'branch_id' => $branch, 'source_date' => $date, 'status' => $status,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'actor_id' => $origin['actor_id'] ?? $context->membership->user_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($lines && ! $blockedByQueue && ! ($origin['defer'] ?? false) && ($this->modules->forContext($context)['accounting']['enabled'] ?? false)) {
            $this->post(DB::table('accounting_sources')->find($event), $context->membership->user_id);
        }
    }

    public function catchUp(BusinessDataContext $context): int
    {
        $tenant = $context->tenant()->id;
        $events = DB::table('accounting_sources')->where('tenant_id', $tenant)->whereIn('status', ['pending', 'failed'])
            ->orderBy('id')->limit(100)->lockForUpdate()->get();
        $count = 0;
        foreach ($events as $event) {
            try {
                DB::transaction(fn () => $this->post($event, $context->membership->user_id));
                $count++;
            } catch (ValidationException $error) {
                DB::table('accounting_sources')->where('id', $event->id)->update([
                    'status' => 'failed', 'error' => mb_substr($error->validator->errors()->first(), 0, 500), 'updated_at' => now(),
                ]);
                break;
            }
        }

        return $count;
    }

    public function acknowledgeHistorical(BusinessDataContext $context, int $id, string $reason): void
    {
        $tenant = $context->tenant()->id;
        $event = DB::table('accounting_sources')->where('tenant_id', $tenant)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
        $started = $this->periods->initialized($tenant)->starts_on;
        if (! in_array($event->status, ['pending', 'failed'], true) || $event->source_date >= $started) {
            throw ValidationException::withMessages(['source' => 'Only an unposted source dated before commencement can be reconciled as historical.']);
        }
        DB::table('accounting_sources')->where('id', $id)->update([
            'status' => 'historical', 'error' => mb_substr('Reviewed by user #'.$context->membership->user_id.' · '.$reason, 0, 500),
            'updated_at' => now(),
        ]);
    }

    public function originalPayment(int $tenant, int $id): ?array
    {
        $payload = DB::table('accounting_sources')->where('tenant_id', $tenant)->where('source_type', 'sales_payment')->where('source_id', $id)->value('payload');

        return $payload ? json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['lines'] : null;
    }

    public function entry(int $tenant, string|int $account, int $amount, ?int $customer = null, ?int $supplier = null): array
    {
        return $this->journals->line(is_int($account) ? $account : $this->chart->system($tenant, $account), $amount, $customer, $supplier);
    }

    private function post(stdClass $event, int $user): void
    {
        $data = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
        $reverses = $data['reversed_payment'] ? DB::table('accounting_journals')->where('tenant_id', $event->tenant_id)
            ->where('source_type', 'sales_payment')->where('source_id', $data['reversed_payment'])->value('id') : null;
        if ($original = $data['reverses_source'] ?? null) {
            $reverses = DB::table('accounting_journals')->where('tenant_id', $event->tenant_id)
                ->where('source_type', $event->source_type)->where('source_id', $original)->value('id');
        }
        $journal = $this->journals->source($event->tenant_id, $event->branch_id, $event->actor_id, $event->source_date, $event->source_type,
            $event->source_id, $data['narration'], $data['lines'], $user, $reverses);
        DB::table('accounting_sources')->where('id', $event->id)->update([
            'status' => 'posted', 'journal_id' => $journal, 'error' => null, 'updated_at' => now(),
        ]);
    }
}
