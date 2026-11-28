<?php

namespace App\Services\Payroll;

use App\Services\Accounting\AccountingPeriods;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\SourcePosting;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\ModuleEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PayrollLedger
{
    public const SOURCE = 'payroll_event';

    public const METHODS = ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'upi' => 'Manually confirmed UPI'];

    public function __construct(
        private readonly PayrollAccess $access,
        private readonly SalaryConfiguration $settings,
        private readonly AccountingPeriods $periods,
        private readonly ChartOfAccounts $chart,
        private readonly SourcePosting $sources,
        private readonly ModuleEntitlements $modules,
    ) {}

    public static function liability(string $category): string
    {
        return match ($category) {
            'epf_employee', 'epf_employer' => 'payroll_epf',
            'esi_employee', 'esi_employer' => 'payroll_esi',
            'professional_tax' => 'payroll_pt',
            'tds' => 'payroll_tds',
            'other_statutory' => 'payroll_statutory',
            default => 'payroll_deduction',
        };
    }

    public static function receivable(string $kind): string
    {
        return $kind === 'loan' ? 'payroll_loan' : 'payroll_advance';
    }

    public function liquidity(BusinessDataContext $context, int $branch, string $method, ?int $account): int|string
    {
        $tenant = $context->tenant()->id;
        $this->require($method !== 'upi' || $this->settings->settings($context)->allow_upi,
            'method', 'Enable manually confirmed UPI in Payroll settings.');
        $mapping = $method === 'cash' ? 'cash' : 'bank_transfer';
        $id = $account ?: $this->chart->method($tenant, $branch, $mapping);
        if ($id) {
            $row = $this->chart->records($tenant)->where('active', true)->where('postable', true)->where('controlled', false)
                ->where('subtype', $method === 'cash' ? 'cash' : 'bank')->find($id);
            $this->require($row && (! $row->branch_id || (int) $row->branch_id === $branch),
                'account_id', 'Choose an eligible cash or bank account for this branch and payment method.');

            return $id;
        }

        return $method === 'cash' ? 'cash' : 'bank';
    }

    public function event(BusinessDataContext $context, array $data, array $entries): int
    {
        $settings = $this->periods->settings($context->tenant()->id);
        $this->require($data['event_on'] <= today(Gst::TIMEZONE)->toDateString(), 'event_on', 'Use a date through today.');
        $movements = $this->access->business($context, 'payroll_events')->where('event_on', '>', $data['event_on']);
        if (! empty($data['financing_id'])) {
            $this->require(! (clone $movements)->where('financing_id', $data['financing_id'])->exists(),
                'event_on', 'Use a date on or after the latest movement for this advance or loan.');
        }
        if (in_array($data['kind'], [...PayrollSettlement::PAYMENTS, ...PayrollSettlement::STAT_SETTLEMENTS], true)) {
            $group = empty($data['line_id']) ? PayrollSettlement::PAYMENTS : PayrollSettlement::STAT_SETTLEMENTS;
            $this->require(! $movements->where('statement_id', $data['statement_id'])->where('line_id', $data['line_id'] ?? null)
                ->whereIn('kind', $group)->exists(), 'event_on', 'Use a date on or after the latest movement for this liability.');
        }
        if ($entries && $settings?->initialized_at && $data['event_on'] >= $settings->starts_on) {
            $tenant = $context->tenant()->id;
            $date = $data['event_on'];
            $hasPeriod = DB::table('accounting_periods')->where('tenant_id', $tenant)->where('starts_on', '<=', $date)
                ->where('ends_on', '>=', $date)->exists();
            if ($hasPeriod || ($this->modules->forContext($context)['accounting']['enabled'] ?? false)) {
                $this->periods->openPeriod($tenant, $date);
            }
        }

        $this->require(array_sum($entries) === 0, 'entries', 'Payroll source entries must balance.');
        $this->require(! $this->access->business($context, 'payroll_events')->where('kind', $data['kind'])
            ->where('reference', $data['reference'])->exists(), 'reference', 'This reference has already been recorded.');
        $id = $this->access->insert($context, 'payroll_events', [
            ...$data, 'actor_id' => $context->membership->user_id, 'entries' => json_encode($entries, JSON_THROW_ON_ERROR),
        ]);
        if ($settings?->initialized_at) {
            $this->capture($context);
        }

        return $id;
    }

    public function prepareAccounts(BusinessDataContext $context): void
    {
        if (Schema::hasTable('payroll_events') && ($this->access->allows($context, 'operate')
            || $this->access->business($context, 'payroll_events')->exists())) {
            $this->chart->ensurePayrollAccounts($context->tenant()->id);
        }
    }

    public function capture(BusinessDataContext $context, bool $defer = false): void
    {
        $tenant = $context->tenant()->id;
        $settings = $this->periods->settings($tenant);
        if (! $settings?->initialized_at || ! Schema::hasTable('payroll_events')) {
            return;
        }
        $events = $this->access->business($context, 'payroll_events')->whereNotIn('id', DB::table('accounting_sources')
            ->where('tenant_id', $tenant)->where('source_type', self::SOURCE)->select('source_id'));
        if (! (clone $events)->exists()) {
            return;
        }
        $this->chart->ensurePayrollAccounts($tenant);
        $events->chunkById(100, function ($batch) use ($context, $settings, $defer): void {
            foreach ($batch as $event) {
                $this->sources->record($context, self::SOURCE, $event->id, $event->event_on,
                    'Payroll '.str_replace('_', ' ', $event->kind).' #'.$event->id,
                    function (int $tenant) use ($event): array {
                        $entries = json_decode($event->entries, true, flags: JSON_THROW_ON_ERROR);

                        return array_map(
                            fn ($account, $amount) => $this->sources->entry($tenant, $account, $amount),
                            array_keys($entries), array_values($entries),
                        );
                    }, origin: [
                        'branch_id' => $event->branch_id, 'actor_id' => $event->actor_id,
                        'reverses_source' => $event->reverses_id, 'defer' => $defer || $event->event_on < $settings->starts_on,
                    ]);
            }
        });
    }

    public function balance(BusinessDataContext $context, string $field, int $id, array $kinds): int
    {
        return (int) $this->access->business($context, 'payroll_events')->where($field, $id)->whereIn('kind', $kinds)->sum('amount_minor');
    }

    public function require(bool $valid, string $field, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
