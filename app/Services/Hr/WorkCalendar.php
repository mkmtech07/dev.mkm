<?php

namespace App\Services\Hr;

use App\Models\Hr\Employee;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

class WorkCalendar
{
    public function __construct(private readonly HrAccess $access, private readonly EmployeeDirectory $directory) {}

    public static function local(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, Gst::TIMEZONE);
    }

    public function days(BusinessDataContext $context, Employee $employee, string $from, string $to): array
    {
        $history = $this->access->business($context, 'hr_employment_history')->where('employee_id', $employee->id);
        $previous = (clone $history)->where('effective_on', '<=', $from)->orderByDesc('effective_on')->orderByDesc('id')->first();
        $changes = $history->where('effective_on', '>', $from)->where('effective_on', '<=', $to)->orderBy('effective_on')->orderBy('id')
            ->get()->keyBy('effective_on');
        $assignments = $this->access->business($context, 'hr_shift_assignments')->where('employee_id', $employee->id)
            ->whereNull('hr_shift_assignments.cancelled_at')
            ->where('hr_shift_assignments.starts_on', '<=', $to)
            ->where(fn (Builder $query) => $query->whereNull('hr_shift_assignments.ends_on')->orWhere('hr_shift_assignments.ends_on', '>=', $from))
            ->join('hr_shifts as shift', 'shift.id', '=', 'hr_shift_assignments.shift_id')
            ->get(['hr_shift_assignments.*', 'shift.starts_at', 'shift.ends_at', 'shift.break_minutes', 'shift.grace_minutes', 'shift.working_days']);
        $holidays = $this->access->records($context, 'hr_holidays', shared: true)->whereBetween('holiday_on', [$from, $to])
            ->where('active', true)->get(['holiday_on', 'calendar_key'])->groupBy('holiday_on');
        $allowed = $this->access->branches($context)->pluck('id')->flip();
        $days = [];
        for ($day = self::local($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $previous = $changes->get($date, $previous);
            if (! $previous || ! $allowed->has($previous->branch_id) || $previous->status !== 'active') {
                $days[$date] = ['kind' => 'unavailable'];
                continue;
            }
            $branch = $previous->branch_id;
            $shift = $assignments->first(fn ($rule) => $rule->branch_id === $branch && $rule->starts_on <= $date
                && ($rule->ends_on === null || $rule->ends_on >= $date));
            $holiday = $holidays->get($date)?->contains(fn ($row) => $row->calendar_key === 0 || $row->calendar_key === $branch);
            $start = $shift ? $day->setTimeFromTimeString($shift->starts_at) : null;
            $end = $shift ? $day->setTimeFromTimeString($shift->ends_at) : null;
            if ($shift && $end->lessThan($start)) {
                $end = $end->addDay();
            }
            $days[$date] = [
                'branch_id' => $branch, 'shift_id' => $shift?->shift_id,
                'scheduled_start' => $start?->utc()->toDateTimeString(), 'scheduled_end' => $end?->utc()->toDateTimeString(),
                'break_minutes' => $shift?->break_minutes ?? 0, 'grace_minutes' => $shift?->grace_minutes ?? 0,
                'kind' => match (true) {
                    (bool) $holiday => 'holiday',
                    ! $shift => 'unscheduled',
                    ! ($shift->working_days & (1 << ($day->dayOfWeekIso - 1))) => 'weekly_off',
                    default => 'working',
                },
            ];
        }

        return $days;
    }

    public function saveShift(BusinessDataContext $context, array $data): int
    {
        $branch = $this->branch($context, $data['branch_id'] ?? null);
        $start = self::local('2000-01-01 '.$data['starts_at']);
        $end = self::local('2000-01-01 '.$data['ends_at']);
        $minutes = (int) $start->diffInMinutes($end);
        if ($minutes < 0) {
            $minutes += 1440;
        }
        if ($minutes <= $data['break_minutes'] || $minutes <= $data['grace_minutes']) {
            throw ValidationException::withMessages(['ends_at' => 'Shift duration must be greater than its break and grace periods.']);
        }
        $weekdays = 0;
        foreach ($data['days'] as $day) {
            $weekdays |= 1 << ((int) $day - 1);
        }
        $id = $this->directory->insert($context, 'hr_shifts', [
            'branch_id' => $branch, 'name' => $data['name'], 'starts_at' => $start->toTimeString(), 'ends_at' => $end->toTimeString(),
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null, 'working_days' => $weekdays,
            'break_minutes' => $data['break_minutes'], 'grace_minutes' => $data['grace_minutes'],
        ]);
        $this->directory->audit($context, 'shift.created', null, ['shift_id' => $id]);

        return $id;
    }

    public function shiftState(BusinessDataContext $context, int $id, bool $active): void
    {
        $query = $this->access->records($context, 'hr_shifts', shared: true)->where('id', $id);
        $shift = $query->first(['active']) ?? abort(404);
        if ((bool) $shift->active !== $active) {
            $query->update(['active' => $active, 'updated_at' => now()]);
            $this->directory->audit($context, 'shift.state', null, ['shift_id' => $id, 'active' => $active]);
        }
    }

    public function assign(BusinessDataContext $context, Employee $employee, array $data): int
    {
        $from = $data['starts_on'];
        $end = $data['ends_on'] ?? null;
        $shift = $this->access->records($context, 'hr_shifts', shared: true)->where('id', $data['shift_id'])->where('active', true)->first() ?? abort(404);
        if (($shift->branch_id && $shift->branch_id !== $employee->branch_id) || $from < $employee->effective_on
            || $employee->status !== 'active' || $from < $shift->starts_on || ($shift->ends_on && (! $end || $end > $shift->ends_on))) {
            throw ValidationException::withMessages(['starts_on' => 'The assignment must fit the current employment, branch and shift dates.']);
        }
        $table = $this->access->business($context, 'hr_shift_assignments')->where('employee_id', $employee->id)->whereNull('cancelled_at');
        $latest = (clone $table)->orderByDesc('starts_on')->first();
        $this->checkConflicts($context, $from, $end, $employee->branch_id, $employee->id, 'starts_on');
        if ($latest && $from <= $latest->starts_on) {
            throw ValidationException::withMessages(['starts_on' => 'Start a new assignment after the latest assignment starts.']);
        }
        if ($latest && (! $latest->ends_on || $latest->ends_on >= $from)) {
            // A successor supersedes the remainder of the earlier assignment, including dates after the successor ends.
            $this->checkConflicts($context, $from, $latest->ends_on, $latest->branch_id, $employee->id, 'starts_on');
            (clone $table)->where('id', $latest->id)->update(['ends_on' => self::local($from)->subDay()->toDateString(), 'updated_at' => now()]);
        }
        $id = $this->directory->insert($context, 'hr_shift_assignments', ['employee_id' => $employee->id, 'branch_id' => $employee->branch_id,
            'shift_id' => $shift->id, 'starts_on' => $from, 'ends_on' => $end, 'actor_id' => $context->membership->user_id]);
        $this->directory->audit($context, 'shift.assigned', $employee->id, ['assignment_id' => $id, 'previous_id' => $latest?->id]);

        return $id;
    }

    public function cancelAssignment(BusinessDataContext $context, int $id, string $reason): void
    {
        $query = $this->access->records($context, 'hr_shift_assignments')->where('id', $id);
        $assignment = $query->first() ?? abort(404);
        abort_unless(! $assignment->cancelled_at && $assignment->starts_on > self::local('today')->toDateString(),
            409, 'Only future assignments can be cancelled.');
        $this->checkConflicts($context, $assignment->starts_on, $assignment->ends_on, $assignment->branch_id, $assignment->employee_id, 'assignment');
        $query->update(['cancelled_at' => now(), 'updated_at' => now()]);
        $this->directory->audit($context, 'shift.assignment_cancelled', $assignment->employee_id, ['assignment_id' => $id, 'reason' => $reason]);
    }

    public function saveHoliday(BusinessDataContext $context, array $data): int
    {
        $branch = $this->branch($context, $data['branch_id'] ?? null);
        $date = $data['holiday_on'];
        $query = $this->access->business($context, 'hr_holidays')->where('calendar_key', $branch ?? 0)->where('holiday_on', $date);
        $existing = $query->first();
        if ((! $existing && $data['active']) || ($existing && (bool) $existing->active !== (bool) $data['active'])) {
            $this->checkConflicts($context, $date, $date, $branch, null, 'holiday_on');
        }
        if ($existing) {
            $query->update(['name' => $data['name'], 'active' => $data['active'], 'updated_at' => now()]);
            $id = $existing->id;
        } else {
            $id = $this->directory->insert($context, 'hr_holidays', [
                'branch_id' => $branch, 'calendar_key' => $branch ?? 0, 'holiday_on' => $date, 'name' => $data['name'], 'active' => $data['active'],
            ]);
        }
        $this->directory->audit($context, 'holiday.saved', null, ['holiday_id' => $id, 'active' => (bool) $data['active']]);

        return $id;
    }

    private function branch(BusinessDataContext $context, ?int $branch): ?int
    {
        if ($branch && ! $this->access->branches($context)->active()->whereKey($branch)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Select an active branch in this workspace.']);
        }

        return $branch;
    }

    private function checkConflicts(BusinessDataContext $context, string $from, ?string $to, ?int $branch, ?int $employee, string $field): void
    {
        $attendance = $this->access->business($context, 'hr_attendance')->where('work_date', '>=', $from)
            ->when($to, fn (Builder $query) => $query->where('work_date', '<=', $to));
        $leave = $this->access->business($context, 'hr_leave_requests')->whereIn('status', ['pending', 'approved'])
            ->where('ends_on', '>=', $from)->when($to, fn (Builder $query) => $query->where('starts_on', '<=', $to));
        foreach ([$attendance, $leave] as $query) {
            $query->when($branch, fn (Builder $query) => $query->where('branch_id', $branch))
                ->when($employee, fn (Builder $query) => $query->where('employee_id', $employee));
            if ($query->exists()) {
                throw ValidationException::withMessages([$field => 'The calendar change overlaps recorded attendance or open leave.']);
            }
        }
    }
}
