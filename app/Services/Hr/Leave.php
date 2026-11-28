<?php

namespace App\Services\Hr;

use App\Models\Hr\Employee;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;
use stdClass;

class Leave
{
    public function __construct(private readonly HrAccess $access, private readonly WorkCalendar $calendar, private readonly EmployeeDirectory $directory) {}

    public function requests(BusinessDataContext $context): Builder
    {
        return $this->access->records($context, 'hr_leave_requests')
            ->join('hr_employees as employee', 'employee.id', '=', 'hr_leave_requests.employee_id')
            ->join('hr_leave_types as type', 'type.id', '=', 'hr_leave_requests.leave_type_id')
            ->select('hr_leave_requests.*', 'employee.name as employee_name', 'type.name as type_name');
    }

    public function balances(BusinessDataContext $context, int $year): Builder
    {
        // Balances follow the employee after a transfer. Operators see balances for the employees in their current scope.
        return $this->access->business($context, 'hr_leave_balance_events')->where('year', $year)
            ->join('hr_employees as employee', 'employee.id', '=', 'hr_leave_balance_events.employee_id')
            ->whereIn('employee.branch_id', $this->access->branches($context)->select('tenant_branches.id'))
            ->join('hr_leave_types as type', 'type.id', '=', 'hr_leave_balance_events.leave_type_id')
            ->groupBy('employee.id', 'employee.name', 'type.id', 'type.name')
            ->select('employee.id as employee_id', 'employee.name as employee_name', 'type.id as type_id', 'type.name as type_name')
            ->selectRaw('SUM(hr_leave_balance_events.units) as units');
    }

    public function saveType(BusinessDataContext $context, ?int $id, array $data): int
    {
        $types = $this->access->business($context, 'hr_leave_types');
        $current = $id ? (clone $types)->where('id', $id)->first() ?? abort(404) : null;
        $data['code'] = strtoupper($data['code']);
        if ((clone $types)->where('code', $data['code'])->when($id, fn (Builder $query) => $query->where('id', '!=', $id))->exists()) {
            $this->invalid('code', 'This leave type code already exists.');
        }
        if (! $data['paid'] && ($data['allow_overdraw'] || $data['annual_units'] || $data['carry_units'])) {
            $this->invalid('paid', 'Unpaid leave does not use a balance allocation.');
        }
        if ($current && ((bool) $current->paid !== (bool) $data['paid'] || (bool) $current->allow_overdraw !== (bool) $data['allow_overdraw'])
            && ($this->access->business($context, 'hr_leave_requests')->where('leave_type_id', $id)->exists()
                || $this->access->business($context, 'hr_leave_balance_events')->where('leave_type_id', $id)->exists())) {
            $this->invalid('paid', 'Create a new leave type to change the paid or overdraw rules of a used type.');
        }
        if ($current) {
            $types->where('id', $id)->update([...$data, 'updated_at' => now()]);
        } else {
            $id = $this->directory->insert($context, 'hr_leave_types', $data);
        }
        $this->directory->audit($context, 'leave.type_saved', null, ['type_id' => $id, 'active' => (bool) $data['active']]);

        return $id;
    }

    public function allocate(BusinessDataContext $context, Employee $employee, array $data): int
    {
        $type = $this->type($context, $data['leave_type_id']);
        $year = (int) $data['year'];
        if (! $type->paid || $year < (int) substr($employee->joined_on, 0, 4)) {
            $this->invalid('leave_type_id', 'Choose paid leave for an employment year.');
        }
        $kind = $data['kind'];
        $period = (int) ($data['month'] ?? 0);
        $occurrence = match ($kind) {
            'opening', 'annual', 'carry_forward' => $kind,
            'accrual' => 'accrual:'.$period,
            default => null,
        };
        $units = match ($kind) {
            'annual' => $type->annual_units,
            'carry_forward' => min($type->carry_units, max(0, $this->balance($context, $employee->id, $type->id, $year - 1))),
            default => (int) ($data['units'] ?? 0),
        };
        $today = WorkCalendar::local('today');
        $previousYear = $year - 1;
        if (($kind === 'carry_forward' && ($previousYear < (int) substr($employee->joined_on, 0, 4) || $year > $today->year))
            || ($kind === 'accrual' && (! $period || $year * 12 + $period > $today->year * 12 + $today->month
                || sprintf('%04d-%02d', $year, $period) < substr($employee->joined_on, 0, 7)))) {
            $this->invalid('year', 'Use an elapsed carry-forward year or an elapsed employment accrual month.');
        }
        if ($units === 0 || ($kind !== 'adjustment' && $units < 0)) {
            $this->invalid('units', 'This balance event requires a positive allocation or a nonzero adjustment.');
        }
        if ($occurrence && $this->ledger($context, $employee->id, $type->id, $year)->where('occurrence', $occurrence)->exists()) {
            abort(409, 'This allocation has already been recorded.');
        }
        $after = $this->balance($context, $employee->id, $type->id, $year) + $units;
        $carried = $this->ledger($context, $employee->id, $type->id, $year + 1)->where('kind', 'carry_forward')->value('units');
        if ($units < 0 && ((! $type->allow_overdraw && $after < 0) || ($carried && $after < $carried))) {
            $this->invalid('units', 'The adjustment would overdraw the balance or invalidate a recorded carry-forward.');
        }
        $event = $this->event($context, $employee->id, $employee->branch_id, $type->id, $year, $units, $kind, $data['reason'], $occurrence);
        $this->directory->audit($context, 'leave.balance_recorded', $employee->id, ['event_id' => $event]);

        return $event;
    }

    public function submit(BusinessDataContext $context, Employee $employee, array $data): int
    {
        $type = $this->type($context, $data['leave_type_id']);
        $from = $data['starts_on'];
        $to = $data['ends_on'];
        $half = (bool) $data['half_day'];
        if (($half && $from !== $to) || WorkCalendar::local($from)->addDays(365)->lessThan(WorkCalendar::local($to))) {
            $this->invalid('ends_on', 'Half-day requests use one date. Full-day requests may span at most 366 dates.');
        }
        $requests = $this->access->business($context, 'hr_leave_requests')->where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved']);
        if ($requests->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)->exists()) {
            $this->invalid('starts_on', 'An open request already overlaps these dates.');
        }
        $days = [];
        foreach ($this->calendar->days($context, $employee, $from, $to) as $date => $schedule) {
            if (in_array($schedule['kind'], ['unavailable', 'unscheduled'], true) || $schedule['branch_id'] !== $employee->branch_id) {
                $this->invalid('starts_on', 'The period must be within active employment and an assigned schedule for this branch.');
            }
            if ($schedule['kind'] === 'working') {
                $days[$date] = $half ? 1 : 2;
            }
        }
        if (! $days) {
            $this->invalid('starts_on', 'The request needs at least one scheduled working day.');
        }
        $this->checkAvailability($context, $employee->id, $type, $days);
        $id = $this->directory->insert($context, 'hr_leave_requests', [
            'employee_id' => $employee->id, 'branch_id' => $employee->branch_id, 'leave_type_id' => $type->id,
            'starts_on' => $from, 'ends_on' => $to, 'half_day' => $half, 'paid' => $type->paid, 'units' => array_sum($days),
            'status' => 'pending', 'reason' => $data['reason'], 'requested_by' => $context->membership->user_id,
        ]);
        $this->access->business($context, 'hr_leave_days')->insert(collect($days)->map(fn ($units, $date) => [
            'tenant_id' => $context->tenant()->id, 'leave_request_id' => $id, 'leave_on' => $date, 'units' => $units,
            'created_at' => now(), 'updated_at' => now(),
        ])->values()->all());
        $this->directory->audit($context, 'leave.requested', $employee->id, ['request_id' => $id]);

        return $id;
    }

    public function decide(BusinessDataContext $context, int $id, string $decision, string $reason, ?Employee $self = null): void
    {
        $query = $this->access->records($context, 'hr_leave_requests')->where('id', $id)
            ->when($self, fn (Builder $records) => $records->where('employee_id', $self->id));
        $request = $query->first() ?? abort(404);
        if ($self) {
            abort_unless($decision === 'cancelled' && $request->status === 'pending', 403);
        } else {
            abort_if($request->requested_by === $context->membership->user_id
                || $this->access->membershipId($context, $request->employee_id) === $context->membership->id, 403,
                'A separate operator must review this request.');
        }
        abort_unless($request->status === 'pending' || ($request->status === 'approved' && $decision === 'cancelled'), 409);
        if ($decision === 'approved' || ($decision === 'cancelled' && $request->status === 'approved')) {
            $days = $this->access->business($context, 'hr_leave_days')->where('leave_request_id', $id)->pluck('units', 'leave_on')->all();
            if ($decision === 'approved') {
                $type = $this->type($context, $request->leave_type_id, active: false);
                $this->checkAvailability($context, $request->employee_id, $type, $days);
                if ($this->access->business($context, 'hr_attendance')->where('employee_id', $request->employee_id)
                    ->whereIn('work_date', array_keys(array_filter($days, fn ($units) => $units === 2)))
                    ->whereIn('status', ['present', 'half_day', 'clocked_in'])->exists()) {
                    $this->invalid('decision', 'Resolve worked attendance before approving full-day leave.');
                }
            }
            if ($request->paid) {
                foreach ($this->byYear($days) as $year => $units) {
                    $this->event($context, $request->employee_id, $request->branch_id, $request->leave_type_id, $year,
                        $decision === 'approved' ? -$units : $units, $decision === 'approved' ? 'leave_used' : 'leave_returned',
                        $reason, 'request:'.$id.':'.$decision, $id);
                }
            }
        }
        $query->update(['status' => $decision, 'decided_by' => $context->membership->user_id, 'decided_at' => now(), 'decision_reason' => $reason, 'updated_at' => now()]);
        $this->directory->audit($context, 'leave.'.$decision, $request->employee_id, ['request_id' => $id, 'previous_status' => $request->status, 'reason' => $reason]);
    }

    private function type(BusinessDataContext $context, int $id, bool $active = true): stdClass
    {
        return $this->access->business($context, 'hr_leave_types')->where('id', $id)
            ->when($active, fn (Builder $query) => $query->where('active', true))->first() ?? abort(404);
    }

    private function checkAvailability(BusinessDataContext $context, int $employee, stdClass $type, array $days): void
    {
        if (! $type->paid) {
            return;
        }
        foreach ($this->byYear($days) as $year => $units) {
            $after = $this->balance($context, $employee, $type->id, $year) - $units;
            $carried = $this->ledger($context, $employee, $type->id, $year + 1)->where('kind', 'carry_forward')->value('units');
            if ((! $type->allow_overdraw && $after < 0) || ($carried && $after < $carried)) {
                $this->invalid('leave_type_id', 'Paid leave exceeds the available balance for '.$year.'.');
            }
        }
    }

    private function byYear(array $days): array
    {
        $result = [];
        foreach ($days as $date => $units) {
            $year = (int) substr($date, 0, 4);
            $result[$year] = ($result[$year] ?? 0) + $units;
        }

        return $result;
    }

    private function ledger(BusinessDataContext $context, int $employee, int $type, int $year): Builder
    {
        return $this->access->business($context, 'hr_leave_balance_events')->where('employee_id', $employee)
            ->where('leave_type_id', $type)->where('year', $year);
    }

    private function balance(BusinessDataContext $context, int $employee, int $type, int $year): int
    {
        return (int) $this->ledger($context, $employee, $type, $year)->sum('units');
    }

    private function event(BusinessDataContext $context, int $employee, int $branch, int $type, int $year, int $units,
        string $kind, string $reason, ?string $occurrence, ?int $request = null): int
    {
        return $this->directory->insert($context, 'hr_leave_balance_events', ['employee_id' => $employee, 'branch_id' => $branch,
            'leave_type_id' => $type, 'leave_request_id' => $request, 'year' => $year, 'units' => $units, 'kind' => $kind,
            'occurrence' => $occurrence, 'reason' => $reason, 'actor_id' => $context->membership->user_id]);
    }

    private function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
