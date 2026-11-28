<?php

namespace App\Services\Payroll;

use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use stdClass;

class PayrollSettlement
{
    public const PAYMENTS = ['salary_payment', 'salary_payment_reverse'];

    public const STAT_SETTLEMENTS = ['liability_payment', 'liability_reverse'];

    public function __construct(
        private readonly PayrollAccess $access,
        private readonly PayrollLedger $ledger,
        private readonly EmployeeFinancing $financing,
        private readonly SalaryConfiguration $settings,
    ) {}

    public function statement(BusinessDataContext $context, int $id, ?int $personal = null, bool $finalized = true): stdClass
    {
        $rows = $personal ? $this->access->business($context, 'payroll_statements')->where('employee_id', $personal)
            : $this->access->scoped($context, 'payroll_statements');

        return $rows->when($finalized, fn ($query) => $query->whereNotNull('finalized_at'))->find($id) ?? abort(404);
    }

    public function lines(BusinessDataContext $context, int $id): Builder
    {
        return $this->access->business($context, 'payroll_lines')->where('statement_id', $id)->orderBy('id');
    }

    public function saveStatement(BusinessDataContext $context, array $data, array $lines): int
    {
        $id = $this->access->insert($context, 'payroll_statements', [...$data, 'inputs' => json_encode($data['inputs'], JSON_THROW_ON_ERROR)]);
        foreach ($lines as $line) {
            $this->access->insert($context, 'payroll_lines', [
                ...$line, 'statement_id' => $id, 'basis' => json_encode($line['basis'], JSON_THROW_ON_ERROR),
            ]);
        }

        return $id;
    }

    public function accrue(BusinessDataContext $context, stdClass $statement, string $date): void
    {
        $entries = ['salaries' => (int) $statement->gross_minor, 'payroll_employer' => (int) $statement->employer_minor,
            'salary_payable' => -(int) $statement->net_minor];
        $this->ledger->require($statement->net_minor >= 0 && ! $statement->finalized_at, 'statement', 'Only a valid preview may be finalized.');
        $recoveries = [];
        foreach ($this->lines($context, $statement->id)->get() as $line) {
            if ($line->kind === 'earning') {
                continue;
            }
            $basis = json_decode($line->basis, true, flags: JSON_THROW_ON_ERROR);
            $crossBranch = ! empty($basis['branch_id']) && $basis['branch_id'] !== $statement->branch_id;
            $account = match ($line->category) {
                'advance_recovery', 'loan_recovery' => $crossBranch ? 'payroll_interbranch' : PayrollLedger::receivable($basis['kind']),
                'unpaid_leave' => 'payroll_unpaid',
                default => PayrollLedger::liability($line->category),
            };
            $entries[$account] = ($entries[$account] ?? 0) - $line->amount_minor;
            if (in_array($line->category, ['advance_recovery', 'loan_recovery'], true)) {
                $recoveryEntries = $crossBranch ? ['payroll_interbranch' => $line->amount_minor, PayrollLedger::receivable($basis['kind']) => -$line->amount_minor] : [];
                $recoveries[] = [$line, $basis['id'], $basis['branch_id'], $recoveryEntries];
            }
        }
        $id = $this->ledger->event($context, [
            'branch_id' => $statement->branch_id, 'statement_id' => $statement->id, 'kind' => 'accrual',
            'reference' => 'statement:'.$statement->id, 'event_on' => $date, 'amount_minor' => $statement->net_minor,
        ], $entries);
        foreach ($recoveries as [$line, $financing, $branch, $recoveryEntries]) {
            $this->ledger->require($line->amount_minor <= $this->financing->balance($context, $financing),
                'recovery', 'Outstanding principal changed. Recalculate and review payroll.');
            $this->ledger->event($context, [
                'branch_id' => $branch, 'statement_id' => $statement->id, 'financing_id' => $financing, 'line_id' => $line->id,
                'kind' => 'recovery', 'reference' => 'line:'.$line->id, 'event_on' => $date, 'amount_minor' => -$line->amount_minor,
            ], $recoveryEntries);
        }
        $this->access->business($context, 'payroll_statements')->where('id', $statement->id)->whereNull('finalized_at')
            ->update(['finalized_at' => now(), 'updated_at' => now()]);
        $this->access->audit($context, 'statement', $statement->id, 'finalized', ['event_id' => $id]);
    }

    public function payment(BusinessDataContext $context, int $id, array $data, ?int $lineId = null): int
    {
        $statement = $this->statement($context, $id);
        $accrual = $this->accrual($context, $id);
        $this->ledger->require(! $this->reversed($context, $id) && $data['event_on'] >= $accrual->event_on,
            'event_on', 'Choose an open finalized obligation and a payment date on or after accrual.');
        $this->assertNotOwn($context, [$statement->employee_id]);
        $amount = (int) $data['amount_minor'];
        $account = 'salary_payable';
        $balance = $this->outstanding($context, $statement);
        if ($lineId) {
            $line = $this->lines($context, $id)->where('id', $lineId)->first() ?? abort(404);
            $this->ledger->require(in_array($line->kind, ['deduction', 'employer'], true)
                && ! in_array($line->category, ['unpaid_leave', 'advance_recovery', 'loan_recovery'], true),
                'line_id', 'Select a statutory or other payable deduction line.');
            $account = PayrollLedger::liability($line->category);
            $balance = $line->amount_minor - $this->ledger->balance($context, 'line_id', $lineId, self::STAT_SETTLEMENTS);
        }
        $this->ledger->require($amount <= $balance, 'amount_minor', 'The amount exceeds the outstanding liability.');
        $liquidity = $this->ledger->liquidity($context, $statement->branch_id, $data['method'], $data['account_id'] ?? null);

        return $this->ledger->event($context, [
            ...$data, 'branch_id' => $statement->branch_id, 'statement_id' => $id, 'line_id' => $lineId,
            'kind' => $lineId ? 'liability_payment' : 'salary_payment', 'account_id' => is_int($liquidity) ? $liquidity : null,
        ], [$account => $amount, $liquidity => -$amount]);
    }

    public function outstanding(BusinessDataContext $context, stdClass $statement): int
    {
        return $this->reversed($context, $statement->id) ? 0
            : $statement->net_minor - $this->ledger->balance($context, 'statement_id', $statement->id, self::PAYMENTS);
    }

    public function reversed(BusinessDataContext $context, int $id): bool
    {
        return $this->access->business($context, 'payroll_events')->where('statement_id', $id)->where('kind', 'accrual_reverse')->exists();
    }

    public function reverseMoney(BusinessDataContext $context, int $id, array $data): int
    {
        $event = $this->access->scoped($context, 'payroll_events')->whereIn('kind', ['salary_payment', 'liability_payment', 'repayment', 'disbursement'])
            ->find($id) ?? abort(404);
        if ($event->statement_id) {
            $statement = $this->statement($context, $event->statement_id);
            $this->assertNotOwn($context, [$statement->employee_id]);
        }
        $kind = match ($event->kind) {
            'salary_payment' => 'salary_payment_reverse',
            'liability_payment' => 'liability_reverse',
            default => $event->kind.'_reverse',
        };
        $financing = $event->financing_id ? $this->financing->record($context, $event->financing_id) : null;
        if ($financing) {
            $this->assertNotOwn($context, [$financing->employee_id]);
        }
        if ($event->kind === 'disbursement') {
            $this->ledger->require($this->financing->balance($context, $financing->id) === $financing->principal_minor,
                'event', 'Reverse all collections before reversing the disbursement.');
            $this->access->scoped($context, 'payroll_financing')->where('id', $financing->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->access->audit($context, 'financing', $financing->id, 'cancelled', ['reason' => $data['reason']]);
        } elseif ($event->kind === 'repayment') {
            $this->ledger->require($financing->status === 'disbursed', 'event', 'The original disbursement must remain active.');
        }

        return $this->inverse($context, $event, $kind, $data);
    }

    public function reverseAccrual(BusinessDataContext $context, int $id, array $data): int
    {
        $statement = $this->statement($context, $id);
        $this->assertNotOwn($context, [$statement->employee_id]);
        $children = $this->access->business($context, 'payroll_statements')->where('original_id', $id);
        $rejected = $this->access->business($context, 'payroll_audit')->where('subject', 'statement')->where('action', 'supplement_rejected')->select('subject_id');
        $this->ledger->require(! (clone $children)->whereNull('finalized_at')->whereNotIn('id', $rejected)->exists() && ! (clone $children)->whereNotNull('finalized_at')
            ->whereNotIn('id', $this->access->business($context, 'payroll_events')->where('kind', 'accrual_reverse')->select('statement_id'))->exists(),
            'statement', 'Resolve pending and active supplementary statements first.');
        $settled = $this->ledger->balance($context, 'statement_id', $id, [...self::PAYMENTS, ...self::STAT_SETTLEMENTS]);
        $this->ledger->require(! $settled, 'statement', 'Reverse all recorded salary and liability payments first.');
        $this->ledger->require(! $this->access->business($context, 'payroll_events')->where('statement_id', $id)->where('event_on', '>', $data['event_on'])->exists(),
            'event_on', 'Use a date on or after the latest movement for this statement.');
        $event = $this->inverse($context, $this->accrual($context, $id), 'accrual_reverse', $data);
        $recoveries = $this->access->business($context, 'payroll_events')->where('statement_id', $id)->where('kind', 'recovery')->get();
        foreach ($recoveries as $recovery) {
            $financing = $this->access->business($context, 'payroll_financing')->find($recovery->financing_id);
            $this->ledger->require($financing->status === 'disbursed'
                && $this->financing->balance($context, $financing->id) - $recovery->amount_minor <= $financing->principal_minor,
                'recovery', 'The recovery cannot be restored to this financing account.');
            $this->inverse($context, $recovery, 'recovery_reverse', [...$data, 'reference' => 'recovery:'.$recovery->id]);
        }
        $this->access->audit($context, 'statement', $id, 'reversed', ['event_id' => $event, 'reason' => $data['reason']]);

        return $event;
    }

    public function proposeSupplement(BusinessDataContext $context, int $id, array $data): int
    {
        $original = $this->statement($context, $id);
        $this->assertNotOwn($context, [$original->employee_id]);
        $this->ledger->require($original->kind === 'regular' && $data['event_on'] >= $this->accrual($context, $id)->event_on,
            'statement', 'Select the original regular statement and a date on or after its accrual.');
        $lineKey = collect($data['lines'])->sortBy('component_id')->values()->map(fn ($line) => [
            (int) $line['component_id'], (int) $line['amount_minor'], $line['basis'],
        ])->all();
        $key = hash('sha256', json_encode([$data['event_on'], $data['reason'], $lineKey], JSON_THROW_ON_ERROR));
        $existing = $this->access->business($context, 'payroll_statements')->where('original_id', $id)->where('supplement_key', $key)->value('id');
        if ($existing) {
            return (int) $existing;
        }
        $lines = [];
        $inputs = json_decode($original->inputs, true, flags: JSON_THROW_ON_ERROR);
        $eligibility = $this->supplementEligibility($context, $original, array_keys($inputs['days']), $data['lines']);
        $components = $this->access->business($context, 'payroll_components')->where('active', true)
            ->whereIn('id', array_column($data['lines'], 'component_id'))->get()->keyBy('id');
        foreach ($data['lines'] as $line) {
            $component = $components->get($line['component_id']);
            $this->ledger->require($component && ! in_array($component->category, ['commission', 'overtime'], true)
                && (! $component->effective_on || $component->effective_on <= $data['event_on']),
                'lines', 'Select active components for manually reviewed supplementary amounts.');
            $lines[] = PayrollCalculation::line($component, $line['amount_minor'], [
                'basis' => $line['basis'], 'reason' => $data['reason'], 'reviewed_by' => $context->membership->user_id, 'reviewed_at' => now()->toISOString(),
                'eligibility' => $eligibility[$component->id] ?? [],
            ]);
        }
        $totals = PayrollCalculation::totals($lines);
        $this->ledger->require($totals['gross_minor'] > 0 && $totals['net_minor'] >= 0, 'lines', 'A supplement requires positive gross pay and non-negative net pay.');
        $dataFromOriginal = (array) $original;
        $copy = array_intersect_key($dataFromOriginal, array_flip(['run_id', 'employee_id', 'branch_id', 'period',
            'cross_branch', 'employee_code', 'employee_name', 'department_id', 'department', 'designation']));
        $supplement = $this->saveStatement($context, [
            ...$copy, ...$totals, 'kind' => 'supplement', 'original_id' => $id, 'supplement_key' => $key, 'inputs' => [
                'business' => $inputs['business'], 'reason' => $data['reason'], 'event_on' => $data['event_on'],
                'proposed_by' => $context->membership->user_id, 'days' => [],
            ],
        ], $lines);
        $this->access->audit($context, 'statement', $supplement, 'supplement_proposed', ['original_id' => $id, 'reason' => $data['reason']]);

        return $supplement;
    }

    public function decideSupplement(BusinessDataContext $context, int $id, bool $approve, string $reason): void
    {
        $statement = $this->statement($context, $id, finalized: false);
        $this->ledger->require($statement->kind === 'supplement' && ! $statement->finalized_at, 'statement', 'Choose a pending supplement.');
        $this->assertNotOwn($context, [$statement->employee_id]);
        $audit = $this->access->business($context, 'payroll_audit')->where('subject', 'statement')->where('subject_id', $id);
        $this->ledger->require(! (clone $audit)->where('action', 'supplement_rejected')->exists(), 'statement', 'This supplement was already rejected.');
        if ($approve) {
            $inputs = json_decode($statement->inputs, true, flags: JSON_THROW_ON_ERROR);
            $this->ledger->require(! $this->settings->settings($context)->separate_approval || $inputs['proposed_by'] !== $context->membership->user_id,
                'statement', 'A different operator must approve this supplement.');
            $original = $this->statement($context, $statement->original_id);
            $days = array_keys(json_decode($original->inputs, true, flags: JSON_THROW_ON_ERROR)['days']);
            $components = $this->access->business($context, 'payroll_components')->get()->keyBy('code');
            $lines = $this->lines($context, $id)->get();
            $selected = $lines->map(fn ($line) => ['component_id' => $components[$line->code]->id])->all();
            $eligibility = $this->supplementEligibility($context, $original, $days, $selected);
            foreach ($lines as $line) {
                $component = $components[$line->code];
                $basis = json_decode($line->basis, true, flags: JSON_THROW_ON_ERROR);
                $this->ledger->require($component->active && ($eligibility[$component->id] ?? []) === $basis['eligibility'],
                    'statement', 'Supplement eligibility changed. Reject this proposal and review revised inputs.');
            }
            $this->accrue($context, $statement, $inputs['event_on']);
        }
        $this->access->audit($context, 'statement', $id, $approve ? 'supplement_approved' : 'supplement_rejected', ['reason' => $reason]);
    }

    public function assertNotOwn(BusinessDataContext $context, array $employees): void
    {
        abort_if($this->access->business($context, 'hr_employee_memberships')->where('membership_id', $context->membership->id)
            ->whereIn('employee_id', $employees)->exists(), 403, 'An employee cannot approve or settle their own payroll.');
    }

    private function supplementEligibility(BusinessDataContext $context, stdClass $original, array $days, array $lines): array
    {
        $result = [];
        $selected = array_column($lines, 'component_id');
        $components = $this->access->business($context, 'payroll_components')->where('active', true)
            ->whereIn('category', SalaryConfiguration::STATUTORY)->get();
        $rules = $this->access->business($context, 'payroll_statutory_rules')->where('employee_id', $original->employee_id)
            ->latest('effective_on')->get()->groupBy('component_id');
        foreach ($components as $component) {
            $hasEligibleDay = false;
            foreach ($days as $date) {
                if ($component->effective_on && $date < $component->effective_on) {
                    continue;
                }
                $rule = $rules->get($component->id)?->first(fn ($row) => $row->effective_on <= $date);
                $this->ledger->require((bool) $rule, 'lines', 'Configure the original period eligibility for '.$component->name.'.');
                $hasEligibleDay = $hasEligibleDay || $rule->eligible;
                $result[$component->id][$rule->id] ??= ['rule_id' => $rule->id, 'eligible' => (bool) $rule->eligible, 'basis' => $rule->basis, 'dates' => []];
                $result[$component->id][$rule->id]['dates'][] = $date;
            }
            $this->ledger->require($hasEligibleDay === in_array($component->id, $selected), 'lines',
                $hasEligibleDay ? 'Record a reviewed supplementary amount for '.$component->name.' including explicit zero where applicable.'
                    : $component->name.' was ineligible in the original period.');
        }

        return $result;
    }

    private function accrual(BusinessDataContext $context, int $id): stdClass
    {
        return $this->access->business($context, 'payroll_events')->where('statement_id', $id)->where('kind', 'accrual')->first() ?? abort(404);
    }

    private function inverse(BusinessDataContext $context, stdClass $event, string $kind, array $data): int
    {
        $this->ledger->require($data['event_on'] >= $event->event_on && ! $this->access->business($context, 'payroll_events')
            ->where('reverses_id', $event->id)->exists(), 'event_on', 'Use an unreversed event and a date on or after that event.');
        $entries = json_decode($event->entries, true, flags: JSON_THROW_ON_ERROR);

        return $this->ledger->event($context, [
            ...$data, 'branch_id' => $event->branch_id, 'statement_id' => $event->statement_id, 'line_id' => $event->line_id,
            'financing_id' => $event->financing_id, 'reverses_id' => $event->id, 'kind' => $kind, 'method' => $event->method,
            'account_id' => $event->account_id, 'amount_minor' => -$event->amount_minor,
        ], array_map(fn ($amount) => -$amount, $entries));
    }
}
