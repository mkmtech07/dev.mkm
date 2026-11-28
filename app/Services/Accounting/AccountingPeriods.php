<?php

namespace App\Services\Accounting;

use App\Services\Billing\BillingNumber;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use stdClass;

class AccountingPeriods
{
    public function __construct(private readonly BillingNumber $calendar) {}

    public function settings(int $tenant): ?stdClass
    {
        return DB::table('accounting_settings')->where('tenant_id', $tenant)->first();
    }

    public function initialized(int $tenant): stdClass
    {
        $settings = $this->settings($tenant);
        if (! $settings?->initialized_at) {
            throw ValidationException::withMessages(['accounting' => 'Initialize accounting before posting entries.']);
        }

        return $settings;
    }

    public function initialize(BusinessDataContext $context, string $day, int $month, string $evidence): bool
    {
        $tenant = $context->tenant()->id;
        $settings = $this->settings($tenant);
        if ($settings?->initialized_at) {
            if ($settings->starts_on !== $day || (int) $settings->year_start_month !== $month) {
                throw ValidationException::withMessages(['starts_on' => 'The confirmed commencement and fiscal calendar are locked.']);
            }

            return false;
        }
        if (Schema::hasTable('online_payment_submissions')) {
            $refunded = DB::table('online_payment_refunds')->selectRaw('COALESCE(SUM(amount_minor), 0)')
                ->whereColumn('submission_id', 'online_payment_submissions.id');
            $open = DB::table('online_payment_submissions')->where('tenant_id', $tenant)->where('status', 'confirmed')
                ->whereNull('ledger_payment_id')->where('confirmed_minor', '>', $refunded)->exists();
            if ($open) {
                throw ValidationException::withMessages(['accounting' => 'Settle or refund outstanding storefront advances before commencing Accounting.']);
            }
        }
        DB::table('accounting_settings')->where('tenant_id', $tenant)->update([
            'starts_on' => $day, 'year_start_month' => $month, 'opening_evidence' => $evidence, 'initialized_at' => now(),
            'initialized_by' => $context->membership->user_id, 'updated_at' => now(),
        ]);
        $this->createYear($context, $this->calendar->financialYear($day, $month));

        return true;
    }

    public function createYear(BusinessDataContext $context, int $year): int
    {
        $tenant = $context->tenant()->id;
        $settings = $this->initialized($tenant);
        $first = Carbon::create($year, $settings->year_start_month, 1, 0, 0, 0, Gst::TIMEZONE);
        if ($first->copy()->addYear()->subDay()->toDateString() < $settings->starts_on) {
            throw ValidationException::withMessages(['year' => 'This financial year ends before accounting commencement.']);
        }
        $years = DB::table('accounting_years')->where('tenant_id', $tenant);
        $existing = (clone $years)->where('starts_on', $first->toDateString())->value('id');
        if ($existing) {
            return (int) $existing;
        }
        $id = DB::table('accounting_years')->insertGetId([
            'tenant_id' => $tenant, 'starts_on' => $first->toDateString(), 'ends_on' => $first->copy()->addYear()->subDay()->toDateString(),
            'created_by' => $context->membership->user_id, 'created_at' => now(),
        ]);
        $rows = [];
        for ($month = 0; $month < 12; $month++) {
            $day = $first->copy()->addMonths($month);
            $rows[] = ['tenant_id' => $tenant, 'year_id' => $id, 'starts_on' => $day->toDateString(),
                'ends_on' => $day->copy()->endOfMonth()->toDateString()];
        }
        DB::table('accounting_periods')->insert($rows);

        return $id;
    }

    public function openPeriod(int $tenant, string $date): stdClass
    {
        $settings = $this->initialized($tenant);
        if ($date < $settings->starts_on || $date > today(Gst::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages(['accounting_date' => 'Use a date from accounting commencement through today. The source date was not changed.']);
        }
        $period = DB::table('accounting_periods')->where('tenant_id', $tenant)->where('starts_on', '<=', $date)
            ->where('ends_on', '>=', $date)->lockForUpdate()->first();
        if (! $period || $period->status !== 'open') {
            throw ValidationException::withMessages(['accounting_date' => "Accounting period for $date is missing, closed or locked. Ask an accounting administrator to open it."]);
        }

        return $period;
    }

    public function change(BusinessDataContext $context, int $id, string $status, string $reason): void
    {
        $tenant = $context->tenant()->id;
        $query = DB::table('accounting_periods')->where('tenant_id', $tenant)->where('id', $id);
        $period = (clone $query)->lockForUpdate()->first() ?? abort(404);
        $allowed = match ($period->status) {
            'open' => ['closed'],
            'closed' => ['open', 'locked'],
            'locked' => ['open'],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'The requested period transition is unavailable.']);
        }
        if ($status !== 'open' && DB::table('accounting_sources')->where('tenant_id', $tenant)->whereIn('status', ['pending', 'failed'])
            ->whereBetween('source_date', [$period->starts_on, $period->ends_on])->exists()) {
            throw ValidationException::withMessages(['status' => 'Resolve unposted sources in this period before closing or locking it.']);
        }
        $query->update(['status' => $status]);
        DB::table('accounting_period_events')->insert(['tenant_id' => $tenant, 'period_id' => $id, 'from_status' => $period->status,
            'to_status' => $status, 'reason' => $reason, 'actor_id' => $context->membership->user_id, 'created_at' => now()]);
    }

    public function changeYear(BusinessDataContext $context, int $id, string $status, string $reason): void
    {
        $tenant = $context->tenant()->id;
        $year = DB::table('accounting_years')->where('tenant_id', $tenant)->find($id) ?? abort(404);
        if ($status !== 'open' && $year->ends_on >= today(Gst::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages(['status' => 'Close or lock a financial year after its last day.']);
        }
        $periods = DB::table('accounting_periods')->where('tenant_id', $tenant)->where('year_id', $id)
            ->orderBy('starts_on')->lockForUpdate()->get();
        foreach ($periods as $period) {
            if ($period->status === $status || ($status === 'closed' && $period->status === 'locked')) {
                continue;
            }
            $this->change($context, $period->id, $status, $reason);
        }
    }
}
