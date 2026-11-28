<?php

namespace App\Services\Payroll;

use App\Models\Hr\Employee;
use App\Services\BusinessDataContext;
use App\Services\Hr\WorkCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PayrollCalculation
{
    public function __construct(
        private readonly PayrollAccess $access,
        private readonly PayrollAttendance $attendance,
        private readonly SalaryConfiguration $settings,
        private readonly EmployeeFinancing $financing,
    ) {}

    public function employees(BusinessDataContext $context, string $period): Builder
    {
        $history = $this->access->business($context, 'hr_employment_history');
        $end = WorkCalendar::local($period)->endOfMonth()->toDateString();
        $opening = (clone $history)->where('effective_on', '<=', $period)->whereColumn('employee_id', 'hr_employees.id')
            ->latest('effective_on')->latest('id')->limit(1)->select('id');
        $laterOnSameDate = DB::table('hr_employment_history as later')->selectRaw('1')
            ->whereColumn('later.tenant_id', 'hr_employment_history.tenant_id')->whereColumn('later.employee_id', 'hr_employment_history.employee_id')
            ->whereColumn('later.effective_on', 'hr_employment_history.effective_on')->whereColumn('later.id', '>', 'hr_employment_history.id');
        $eligible = $history->whereColumn('employee_id', 'hr_employees.id')->where('status', 'active')->whereNotExists($laterOnSameDate)
            ->when($context->branch, fn ($query) => $query->where('branch_id', $context->branch->id))
            ->where(fn ($query) => $query->whereBetween('effective_on', [$period, $end])
                ->orWhere('id', '=', $opening))->selectRaw('1');

        return $context->businessRecords(Employee::class)->getQuery()->whereExists($eligible)->orderBy('hr_employees.id');
    }

    public function prepare(BusinessDataContext $context, object $run): array
    {
        $period = $run->period;
        $policy = $this->settings->settings($context)->proration;
        $end = WorkCalendar::local($period)->endOfMonth()->toDateString();
        $components = $this->access->business($context, 'payroll_components')->orderBy('position')->orderBy('id')->get()->keyBy('id');
        $templates = $this->access->business($context, 'payroll_structure_lines')->orderBy('id')->get()->groupBy('structure_id');
        $reviews = $this->access->business($context, 'payroll_inputs')->where('run_id', $run->id)->orderBy('id')->get()->groupBy('employee_id');
        $commissions = $this->access->business($context, 'payroll_commissions')->where('run_id', $run->id)->orderBy('id')->get()->groupBy('employee_id');
        $recoveryReviews = $this->access->business($context, 'payroll_recovery_reviews')->where('run_id', $run->id)
            ->join('payroll_financing as financing', 'financing.id', '=', 'payroll_recovery_reviews.financing_id')
            ->orderBy('payroll_recovery_reviews.id')->get(['payroll_recovery_reviews.*', 'financing.employee_id'])->groupBy('employee_id');
        $finalized = $this->access->business($context, 'payroll_finalized_periods')->where('period', $period)->pluck('statement_id', 'employee_id');
        $warnings = [];
        $notices = [];
        $statements = [];

        $selection = $run->employee_selection ? json_decode($run->employee_selection, true, flags: JSON_THROW_ON_ERROR) : [];
        foreach ($this->employees($context, $period)->when($selection, fn ($query) => $query->whereKey($selection))->lazyById(100, 'hr_employees.id', 'id') as $employee) {
            $summary = $this->attendance->summarize($context, $employee, $period, $policy);
            if (! $summary) {
                continue;
            }
            $prefix = $employee->code.': ';
            if ($finalized->has($employee->id)) {
                $notices[] = $prefix.'This employee already has finalized payroll for the period.';
                if ($selection) {
                    $warnings[] = $prefix.'Remove this already finalized employee from the selected population.';
                }
                continue;
            }
            $issues = $summary['warnings'];
            if ($context->branch && count($summary['branches']) > 1) {
                array_push($warnings, ...array_map(fn ($issue) => $prefix.$issue, $issues));
                continue;
            }
            $assignments = $this->access->business($context, 'payroll_assignments')->where('employee_id', $employee->id)
                ->where('effective_on', '<=', $end)->orderByDesc('effective_on')->get();
            $segments = [];
            foreach ($summary['days'] as $date => $day) {
                $assignment = $assignments->first(fn ($row) => $row->effective_on <= $date);
                if (! $assignment) {
                    $issues['assignment'] = 'An effective salary assignment is required for each employed date.';
                    continue;
                }
                $segment = $segments[$assignment->id] ?? ['structure' => $assignment->structure_id, 'units' => 0, 'unpaid' => 0, 'overtime' => 0, 'dates' => []];
                $segment['units'] += $day['eligible_units'];
                $segment['unpaid'] += $day['unpaid_units'];
                $segment['overtime'] += $day['approved_overtime_minutes'];
                $segment['dates'][] = $date;
                $segments[$assignment->id] = $segment;
            }
            $lines = [];
            $gross = 0;
            $basic = 0;
            foreach ($segments as $id => $segment) {
                $rules = $templates->get($segment['structure'], collect());
                $basicRule = $rules->first(fn ($rule) => $components[$rule->component_id]->category === 'basic');
                $base = (int) ($basicRule?->value ?? 0);
                $basic += self::rounded($base * $segment['units'], max(1, $summary['divisor']));
                $this->earnings($components, $rules, $segment, $id, $base, max(1, $summary['divisor']), $lines, $gross, $issues);
            }
            $reviewByComponent = $reviews->get($employee->id, collect())->keyBy('component_id');
            $claims = $commissions->get($employee->id, collect());
            $commission = $components->first(fn ($component) => $component->category === 'commission' && $component->active
                && (! $component->effective_on || $component->effective_on <= $end));
            if ($claims->isNotEmpty()) {
                if ($commission) {
                    $amount = (int) $claims->sum('amount_minor');
                    $lines[] = self::line($commission, $amount, ['commission_ids' => $claims->pluck('id')->all()]);
                    $gross += $amount;
                } else {
                    $issues[] = 'An active commission component is required for approved claims.';
                }
            }
            foreach ($reviewByComponent as $componentId => $review) {
                $component = $components[$componentId];
                if ($component->active && $component->category === 'bonus' && (! $component->effective_on || $component->effective_on <= $end)) {
                    $lines[] = self::line($component, $review->amount_minor, $this->reviewBasis($review));
                    $gross += $review->amount_minor;
                }
            }
            $allocatedUnits = max(1, array_sum(array_column($segments, 'units')));
            foreach ($segments as $id => $segment) {
                foreach ($templates->get($segment['structure'], collect()) as $rule) {
                    $component = $components[$rule->component_id];
                    if ($component->kind !== 'earning' && ! $reviewByComponent->has($component->id)) {
                        $divisor = max(1, $summary['divisor']);
                        $base = (int) $templates[$segment['structure']]->first(fn ($rule) => $components[$rule->component_id]->category === 'basic')->value;
                        $amount = match ($rule->basis) {
                            'gross' => self::rounded($gross * $rule->value * $segment['units'], 10000 * $allocatedUnits),
                            'basic' => self::rounded($base * $rule->value * $segment['units'], 10000 * $divisor),
                            default => self::rounded($rule->value * $segment['units'], $divisor),
                        };
                        $lines[] = self::line($component, $amount, ['assignment_id' => $id, 'rule' => $rule->basis, 'value' => $rule->value,
                            'units' => $segment['units'], 'divisor' => $rule->basis === 'gross' ? $allocatedUnits : $divisor, 'gross_minor' => $gross]);
                    }
                }
            }

            $eligibility = $this->statutory($context, $employee->id, $components, $reviewByComponent, $summary['days'], $lines, $issues);
            $recoveries = $this->financing->due($context, $employee->id, $period);
            $reviewsForEmployee = $recoveryReviews->get($employee->id, collect())->keyBy('financing_id');
            foreach ($recoveries as $recovery) {
                if ($context->branch && $recovery['branch_id'] !== $context->branch->id) {
                    $issues[] = 'Use a business-wide run for an installment owed to another branch.';
                    continue;
                }
                $record = $reviewsForEmployee->get($recovery['id']);
                if ($record && $record->amount_minor > $recovery['amount']) {
                    $issues[] = 'A reviewed recovery exceeds the installment or outstanding principal.';
                }
                if ($record) {
                    $recovery['scheduled_minor'] = $recovery['amount'];
                    $recovery['amount'] = min($recovery['amount'], $record->amount_minor);
                    $recovery['review'] = $this->reviewBasis($record);
                }
                if (! $recovery['amount']) {
                    continue;
                }
                $loan = $recovery['kind'] === 'loan';
                $lines[] = self::internalLine($loan ? 'LOAN_RECOVERY' : 'ADVANCE_RECOVERY', $loan ? 'Employee loan recovery' : 'Salary advance recovery',
                    $loan ? 'loan_recovery' : 'advance_recovery', $recovery['amount'], $recovery);
            }
            if ($reviewsForEmployee->filter(fn ($review) => $review->amount_minor > 0)->keys()->diff(array_column($recoveries, 'id'))->isNotEmpty()) {
                $issues[] = 'A reviewed recovery no longer has a payable installment.';
            }
            $totals = self::totals($lines);
            if ($totals['net_minor'] < 0) {
                $issues[] = 'Net salary is negative. Resolve deductions and recoveries before review.';
            }
            $latest = $summary['latest'];
            $statement = [
                'run_id' => $run->id, 'employee_id' => $employee->id, 'branch_id' => $latest->branch_id,
                'cross_branch' => count($summary['branches']) > 1, 'period' => $period, 'employee_code' => $employee->code, 'employee_name' => $employee->name,
                'department_id' => $latest->department_id, 'department' => $this->access->business($context, 'hr_departments')->where('id', $latest->department_id)->value('name'),
                'designation' => $this->access->business($context, 'hr_designations')->where('id', $latest->designation_id)->value('name'),
                'inputs' => [
                    'business' => $context->tenant()->name, 'policy' => $policy, 'divisor' => $summary['divisor'],
                    'days' => $summary['days'], 'segments' => $segments, 'eligibility' => $eligibility, 'basic_minor' => $basic,
                    'recovery_reviews' => $reviewsForEmployee->values()->all(),
                ],
                ...$totals,
            ];
            $order = $components->keyBy('code')->map->position;
            usort($lines, fn ($a, $b) => ($order[$a['code']] ?? 65536) <=> ($order[$b['code']] ?? 65536));
            $statements[] = [$statement, $lines];
            array_push($warnings, ...array_map(fn ($issue) => $prefix.$issue, array_values(array_unique($issues))));
            if ($summary['notes']) {
                $notices[] = $prefix.count($summary['notes']).' missing attendance day(s) were left payable pending review.';
            }
        }
        $this->validateAssignedInputs($reviews, $commissions, $recoveryReviews, $statements, $warnings);
        if ($selection && array_diff($selection, array_column(array_column($statements, 0), 'employee_id'))) {
            $warnings[] = 'Some explicitly selected employees could not be calculated in this scope.';
        }
        if (! $statements) {
            $warnings[] = 'No eligible employee calculations were produced.';
        }

        return compact('statements', 'warnings', 'notices');
    }

    private function earnings($components, $rules, array $segment, int $assignment, int $basic, int $divisor, array &$lines, int &$gross, array &$issues): void
    {
        if ($segment['overtime'] && ! $rules->contains(fn ($rule) => $components[$rule->component_id]->category === 'overtime')) {
            $issues[] = 'Approved overtime requires an hourly overtime component in the applicable assignment.';
        }
        foreach ($rules as $rule) {
            $component = $components[$rule->component_id];
            if ($component->kind !== 'earning') {
                continue;
            }
            if ($rule->basis === 'hourly') {
                $amount = self::rounded($rule->value * $segment['overtime'], 60);
                $loss = 0;
            } else {
                $base = $rule->basis === 'basic' ? $basic * $rule->value : $rule->value;
                $denominator = $rule->basis === 'basic' ? $divisor * 10000 : $divisor;
                $amount = self::rounded($base * $segment['units'], $denominator);
                $earned = self::rounded($base * ($segment['units'] - $segment['unpaid']), $denominator);
                $loss = $amount - $earned;
            }
            $basis = ['assignment_id' => $assignment, 'rule' => $rule->basis, 'value' => $rule->value, 'units' => $segment['units'],
                'unpaid_units' => $segment['unpaid'], 'minutes' => $segment['overtime'], 'divisor' => $divisor];
            $lines[] = self::line($component, $amount, $basis);
            if ($loss) {
                $lines[] = self::internalLine('UNPAID_LEAVE', 'Unpaid leave and attendance', 'unpaid_leave', $loss, ['earning' => $component->code, ...$basis]);
            }
            $gross += $amount;
        }
    }

    private function statutory(BusinessDataContext $context, int $employee, $components, $reviews, array $days, array &$lines, array &$warnings): array
    {
        $rules = $this->access->business($context, 'payroll_statutory_rules')->where('employee_id', $employee)
            ->where('effective_on', '<=', array_key_last($days))->orderByDesc('effective_on')->get()->groupBy('component_id');
        $eligibility = [];
        foreach ($components as $component) {
            $statutory = in_array($component->category, SalaryConfiguration::STATUTORY, true);
            $review = $reviews->get($component->id);
            if (! $component->active || ($component->effective_on && $component->effective_on > array_key_last($days))) {
                if ($review) {
                    $warnings[] = $component->name.' has a review for an inactive component.';
                }
                continue;
            }
            if (! $statutory) {
                if ($review && $component->category === 'other_deduction') {
                    $lines[] = self::line($component, $review->amount_minor, $this->reviewBasis($review));
                }
                continue;
            }
            $applicable = [];
            foreach (array_keys($days) as $date) {
                if ($component->effective_on && $component->effective_on > $date) {
                    continue;
                }
                $rule = $rules->get($component->id)?->first(fn ($row) => $row->effective_on <= $date);
                if (! $rule) {
                    $warnings[$component->code.'-eligibility'] = $component->name.' requires effective-dated eligibility.';
                    continue;
                }
                $applicable[$rule->id] ??= ['rule_id' => $rule->id, 'eligible' => (bool) $rule->eligible, 'basis' => $rule->basis, 'dates' => []];
                $applicable[$rule->id]['dates'][] = $date;
            }
            $eligibility[$component->code] = array_values($applicable);
            if (in_array(true, array_column($applicable, 'eligible'), true)) {
                if (! $review) {
                    $warnings[] = $component->name.' requires a reviewed amount, including explicit zero when applicable.';
                } else {
                    $lines[] = self::line($component, $review->amount_minor, [...$this->reviewBasis($review), 'eligibility' => array_values($applicable)]);
                }
            } elseif ($review) {
                $warnings[] = $component->name.' has a reviewed amount for an ineligible employee.';
            }
        }

        return $eligibility;
    }

    private function validateAssignedInputs($reviews, $commissions, $recoveries, array $statements, array &$warnings): void
    {
        $included = array_column(array_column($statements, 0), 'employee_id');
        if ($reviews->keys()->merge($commissions->keys())->merge($recoveries->keys())->diff($included)->isNotEmpty()) {
            $warnings[] = 'There are reviewed inputs or commissions for employees outside the calculated population.';
        }
    }

    private function reviewBasis(object $review): array
    {
        return ['review_id' => $review->id, 'basis' => $review->basis ?? 'Reviewed installment recovery', 'reason' => $review->reason,
            'reviewed_by' => $review->reviewed_by, 'reviewed_at' => $review->updated_at];
    }

    public static function rounded(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }

    public static function line(object $component, int $amount, array $basis): array
    {
        return ['code' => $component->code, 'name' => $component->name, 'kind' => $component->kind, 'category' => $component->category,
            'amount_minor' => $amount, 'basis' => $basis];
    }

    private static function internalLine(string $code, string $name, string $category, int $amount, array $basis): array
    {
        return ['code' => $code, 'name' => $name, 'kind' => 'deduction', 'category' => $category, 'amount_minor' => $amount, 'basis' => $basis];
    }

    public static function totals(array $lines): array
    {
        $totals = ['earning' => 0, 'deduction' => 0, 'employer' => 0];
        foreach ($lines as $line) {
            $totals[$line['kind']] += $line['amount_minor'];
        }

        return ['gross_minor' => $totals['earning'], 'deductions_minor' => $totals['deduction'],
            'net_minor' => $totals['earning'] - $totals['deduction'], 'employer_minor' => $totals['employer']];
    }
}
