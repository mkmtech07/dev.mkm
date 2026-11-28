<?php

namespace App\Services\Hr;

use App\Models\Hr\Employee;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use stdClass;

class Attendance
{
    public const STATUSES = ['present', 'absent', 'half_day', 'holiday', 'weekly_off'];

    private const SCHEDULE = ['branch_id', 'shift_id', 'scheduled_start', 'scheduled_end', 'break_minutes', 'grace_minutes'];

    public function __construct(private readonly HrAccess $access, private readonly WorkCalendar $calendar, private readonly EmployeeDirectory $directory) {}

    public function approvedDays(BusinessDataContext $context): Builder
    {
        return $this->access->records($context, 'hr_leave_requests')->where('hr_leave_requests.status', 'approved')
            ->join('hr_leave_days as day', 'day.leave_request_id', '=', 'hr_leave_requests.id');
    }

    public function manual(BusinessDataContext $context, Employee $employee, array $data): int
    {
        abort_if($employee->membership_id === $context->membership->id, 403, 'Another operator must record your administrative attendance.');
        $date = $data['work_date'];
        $schedule = $this->calendar->days($context, $employee, $date, $date)[$date];
        $query = $this->access->business($context, 'hr_attendance')->where('employee_id', $employee->id)->where('work_date', $date);
        abort_if($query->exists(), 409, 'Attendance already exists. Submit a correction request for changes.');
        $this->checkStatus($context, $employee->id, $date, $schedule['kind'], $data['status']);
        $fields = $this->measurement($date, $schedule, $data);
        $id = $this->directory->insert($context, 'hr_attendance', [
            ...Arr::only($schedule, self::SCHEDULE), ...$fields, 'work_date' => $date, 'employee_id' => $employee->id, 'origin' => 'manual',
        ]);
        $this->directory->audit($context, 'attendance.recorded', $employee->id, ['attendance_id' => $id, 'status' => $fields['status']]);

        return $id;
    }

    public function clock(BusinessDataContext $context, Employee $employee, string $action): int
    {
        abort_unless($this->access->settings($context)?->employee_clock, 403);
        $now = CarbonImmutable::now(Gst::TIMEZONE)->startOfSecond();
        $today = $now->toDateString();
        $yesterday = $now->subDay()->toDateString();
        $query = $this->access->records($context, 'hr_attendance')->where('employee_id', $employee->id)
            ->where('origin', 'clock')->where('status', 'clocked_in')->whereBetween('work_date', [$yesterday, $today]);
        $open = (clone $query)->where('scheduled_end', '>=', $now->subHours(4)->utc()->toDateTimeString())
            ->latest('checked_in_at')->first();
        if ($action === 'out') {
            abort_unless($open, 409, 'There is no open check-in in the check-out window.');
            $fields = $this->measurement($open->work_date, (array) $open, [
                'status' => 'present', 'check_in' => CarbonImmutable::parse($open->checked_in_at, 'UTC'), 'check_out' => $now,
            ]);
            $query->where('id', $open->id)->update([...$fields, 'version' => $open->version + 1, 'updated_at' => now()]);
            $this->directory->audit($context, 'attendance.checked_out', $employee->id, ['attendance_id' => $open->id]);

            return $open->id;
        }

        abort_if($open, 409, 'Check out of the existing attendance first.');
        foreach ($this->calendar->days($context, $employee, $yesterday, $today) as $date => $schedule) {
            if ($schedule['kind'] !== 'working' || $schedule['branch_id'] !== $employee->branch_id) {
                continue;
            }
            $start = CarbonImmutable::parse($schedule['scheduled_start'], 'UTC');
            $end = CarbonImmutable::parse($schedule['scheduled_end'], 'UTC');
            if ($now->betweenIncluded($start->subHours(4), $end) && $now->lessThan($end)) {
                $this->checkStatus($context, $employee->id, $date, 'working', 'clocked_in');
                abort_if($this->access->business($context, 'hr_attendance')->where('employee_id', $employee->id)->where('work_date', $date)->exists(),
                    409, 'Attendance already exists for this work date.');
                $id = $this->directory->insert($context, 'hr_attendance', [
                    ...Arr::only($schedule, self::SCHEDULE), 'employee_id' => $employee->id, 'work_date' => $date,
                    'status' => 'clocked_in', 'origin' => 'clock', 'checked_in_at' => $now->utc()->toDateTimeString(),
                ]);
                $this->directory->audit($context, 'attendance.checked_in', $employee->id, ['attendance_id' => $id]);

                return $id;
            }
        }

        throw ValidationException::withMessages(['work_date' => 'There is no assigned working shift in the check-in window.']);
    }

    public function correction(BusinessDataContext $context, stdClass $attendance, array $data): int
    {
        abort_if($this->access->business($context, 'hr_attendance_corrections')->where('attendance_id', $attendance->id)
            ->where('status', 'pending')->exists(), 409, 'There is already a pending correction.');
        $fields = $this->proposal($context, $attendance, $data);
        $id = $this->directory->insert($context, 'hr_attendance_corrections', [
            'employee_id' => $attendance->employee_id, 'branch_id' => $attendance->branch_id, 'attendance_id' => $attendance->id,
            'attendance_version' => $attendance->version, 'status' => 'pending', 'reason' => $data['reason'],
            'proposal' => json_encode($fields, JSON_THROW_ON_ERROR), 'requested_by' => $context->membership->user_id,
        ]);
        $this->directory->audit($context, 'attendance.correction_requested', $attendance->employee_id, ['correction_id' => $id]);

        return $id;
    }

    public function decide(BusinessDataContext $context, int $id, string $decision, string $reason): void
    {
        $query = $this->access->records($context, 'hr_attendance_corrections')->where('id', $id);
        $correction = $query->first() ?? abort(404);
        abort_if($correction->requested_by === $context->membership->user_id
            || $this->access->membershipId($context, $correction->employee_id) === $context->membership->id, 403);
        abort_unless($correction->status === 'pending', 409);
        $before = null;
        if ($decision === 'approved') {
            $attendance = $this->access->records($context, 'hr_attendance')->where('id', $correction->attendance_id);
            $record = $attendance->first() ?? abort(404);
            abort_unless($record->version === $correction->attendance_version, 409, 'Attendance changed after the request. Reject and resubmit the correction.');
            $fields = json_decode($correction->proposal, true, flags: JSON_THROW_ON_ERROR);
            $this->checkStatus($context, $record->employee_id, $record->work_date, $this->recordKind($record), $fields['status']);
            $before = Arr::only((array) $record, array_keys($fields));
            $attendance->update([...$fields, 'version' => $record->version + 1, 'updated_at' => now()]);
        }
        $query->update(['status' => $decision, 'decided_by' => $context->membership->user_id, 'decided_at' => now(), 'decision_reason' => $reason, 'updated_at' => now()]);
        $this->directory->audit($context, 'attendance.correction_'.$decision, $correction->employee_id, ['correction_id' => $id, 'previous' => $before]);
    }

    private function proposal(BusinessDataContext $context, stdClass $record, array $data): array
    {
        $this->checkStatus($context, $record->employee_id, $record->work_date, $this->recordKind($record), $data['status']);

        return $this->measurement($record->work_date, (array) $record, $data);
    }

    private function recordKind(stdClass $record): string
    {
        return in_array($record->status, ['holiday', 'weekly_off'], true) ? $record->status : 'working';
    }

    private function checkStatus(BusinessDataContext $context, int $employee, string $date, string $kind, string $status): void
    {
        if (($kind !== 'working' || in_array($status, ['weekly_off', 'holiday'], true)) && $kind !== $status) {
            throw ValidationException::withMessages(['status' => 'Attendance status must match the employee’s work calendar.']);
        }
        $leave = $this->approvedDays($context)->where('hr_leave_requests.employee_id', $employee)->where('day.leave_on', $date)->first(['day.units']);
        if ($leave?->units === 2 && $status !== 'absent') {
            throw ValidationException::withMessages(['status' => 'Full-day leave is already approved on this date.']);
        }
    }

    private function measurement(string $date, array $schedule, array $data): array
    {
        $in = $this->punch($data['check_in'] ?? null);
        $out = $this->punch($data['check_out'] ?? null);
        $status = $data['status'];
        $overtime = (int) ($data['overtime_minutes'] ?? 0);
        $values = ['status' => $status, 'checked_in_at' => null, 'checked_out_at' => null, 'worked_minutes' => null,
            'late_minutes' => 0, 'early_minutes' => 0, 'overtime_minutes' => 0];
        if (! $in && ! $out && $overtime === 0) {
            return $values;
        }
        if (! $in || ! $out || $out->lessThanOrEqualTo($in) || $out->isFuture() || ! in_array($status, ['present', 'half_day'], true)
            || ! $schedule['scheduled_start'] || ! $schedule['scheduled_end']) {
            throw ValidationException::withMessages(['check_out' => 'Enter both past timestamps in order for a present or half-day record.']);
        }
        $start = CarbonImmutable::parse($schedule['scheduled_start'], 'UTC');
        $end = CarbonImmutable::parse($schedule['scheduled_end'], 'UTC');
        if ($in->lessThan($start->subHours(4)) || $in->greaterThanOrEqualTo($end) || $out->greaterThan($end->addHours(4))) {
            throw ValidationException::withMessages(['check_in' => 'Timestamps must fall within the shift window for '.$date.'.']);
        }
        $worked = max(0, (int) $in->diffInMinutes($out) - $schedule['break_minutes']);
        $outside = max(0, (int) $in->diffInMinutes($out->min($start))) + max(0, (int) $in->max($end)->diffInMinutes($out));
        if ($overtime > min($worked, $outside)) {
            throw ValidationException::withMessages(['overtime_minutes' => 'Approved overtime cannot exceed worked time outside the shift.']);
        }
        $late = (int) $start->diffInMinutes($in);

        return [
            'status' => $status, 'checked_in_at' => $in->utc()->toDateTimeString(), 'checked_out_at' => $out->utc()->toDateTimeString(),
            'worked_minutes' => $worked, 'late_minutes' => $late > $schedule['grace_minutes'] ? $late : 0,
            'early_minutes' => max(0, (int) $out->diffInMinutes($end)), 'overtime_minutes' => $overtime,
        ];
    }

    private function punch(string|CarbonImmutable|null $value): ?CarbonImmutable
    {
        return is_string($value) ? WorkCalendar::local($value) : $value;
    }
}
