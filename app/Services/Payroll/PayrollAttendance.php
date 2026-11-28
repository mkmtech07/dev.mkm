<?php

namespace App\Services\Payroll;

use App\Models\Hr\Employee;
use App\Services\BusinessDataContext;
use App\Services\Hr\WorkCalendar;

class PayrollAttendance
{
    public function __construct(private readonly PayrollAccess $access, private readonly WorkCalendar $calendar) {}

    public function summarize(BusinessDataContext $context, Employee $employee, string $period, string $policy): array
    {
        $end = WorkCalendar::local($period)->endOfMonth()->toDateString();
        $history = $this->access->business($context, 'hr_employment_history')->where('employee_id', $employee->id);
        $opening = (clone $history)->where('effective_on', '<=', $period)->latest('effective_on')->latest('id')->first();
        $changes = $history->where('effective_on', '>', $period)->where('effective_on', '<=', $end)
            ->orderBy('effective_on')->orderBy('id')->get()->keyBy('effective_on');
        $scope = new BusinessDataContext($context->membership, null);
        $calendar = $this->calendar->days($scope, $employee, $period, $end);
        $attendance = $this->access->business($context, 'hr_attendance')->where('employee_id', $employee->id)
            ->whereBetween('work_date', [$period, $end])->get()->keyBy('work_date');
        $leave = $this->access->business($context, 'hr_leave_requests')->where('hr_leave_requests.employee_id', $employee->id)
            ->whereIn('hr_leave_requests.status', ['pending', 'approved'])
            ->join('hr_leave_days as day', 'day.leave_request_id', '=', 'hr_leave_requests.id')
            ->whereBetween('day.leave_on', [$period, $end])
            ->get(['hr_leave_requests.id', 'hr_leave_requests.status', 'hr_leave_requests.paid', 'hr_leave_requests.branch_id', 'day.leave_on', 'day.units'])
            ->groupBy('leave_on');
        $pending = $this->access->business($context, 'hr_attendance_corrections')->where('hr_attendance_corrections.status', 'pending')
            ->where('hr_attendance_corrections.employee_id', $employee->id)->join('hr_attendance as attendance', 'attendance.id', '=', 'attendance_id')
            ->whereBetween('attendance.work_date', [$period, $end])->pluck('attendance.work_date')->flip();
        $shiftIds = array_values(array_filter(array_unique(array_column($calendar, 'shift_id'))));
        $shiftDays = $this->access->business($context, 'hr_shifts')->whereIn('id', $shiftIds)->pluck('working_days', 'id');
        $firstScheduled = collect($calendar)->first(fn ($day) => ! empty($day['shift_id']));
        $referenceShift = $firstScheduled;
        $holidays = $this->access->business($context, 'hr_holidays')->where('active', true)
            ->whereBetween('holiday_on', [$period, $end])->get(['calendar_key', 'holiday_on'])->groupBy('holiday_on');
        $warnings = [];
        $notes = [];
        $days = [];
        $branches = [];
        $latest = null;
        $divisor = 0;
        $employment = $opening;

        foreach ($calendar as $date => $schedule) {
            $employment = $changes->get($date, $employment);
            $employed = $employment?->status === 'active';
            if ($employed) {
                $branches[$employment->branch_id] = true;
                $latest = $employment;
            }
            $record = $attendance->get($date);
            $requests = $leave->get($date, collect());
            $approved = $requests->where('status', 'approved');
            $approvedLeave = $approved->first();
            $kind = $schedule['kind'];

            if (! empty($schedule['shift_id'])) {
                $referenceShift = $schedule;
            }
            $baseline = $kind === 'working';
            if (! $employed && $referenceShift) {
                $weekday = WorkCalendar::local($date)->dayOfWeekIso;
                $holiday = $holidays->get($date)?->contains(fn ($row) => in_array((int) $row->calendar_key, [0, (int) $referenceShift['branch_id']], true));
                $baseline = ! $holiday && ($shiftDays[$referenceShift['shift_id']] & (1 << ($weekday - 1))) !== 0;
            }
            if ($policy === 'calendar' || $baseline) {
                $divisor += 2;
            }
            if (! $employed) {
                continue;
            }
            $unpaid = 0;
            $overtime = 0;
            if ($kind === 'working') {
                $absent = match ($record?->status) {
                    'absent' => 2,
                    'half_day' => 1,
                    default => 0,
                };
                $leaveUnits = (int) ($approvedLeave?->units ?? 0);
                $unpaid = ($approvedLeave && ! $approvedLeave->paid ? $leaveUnits : 0) + max(0, $absent - $leaveUnits);
                $overtime = (int) ($record?->overtime_minutes ?? 0);
                if (! $record && $leaveUnits < 2) {
                    $notes[] = "$date has missing attendance. No absence was inferred.";
                }
            }
            if ($pending->has($date) || $record?->status === 'clocked_in' || $requests->contains('status', 'pending')
                || $approved->count() > 1 || ($approvedLeave && ($kind !== 'working' || $approvedLeave->branch_id !== $employment->branch_id
                    || ($approvedLeave->units === 2 && in_array($record?->status, ['present', 'half_day'], true))))
                || ($record && $record->branch_id !== $employment->branch_id)) {
                $warnings[] = "$date has unresolved attendance or leave.";
            }
            if ($policy === 'working' && $kind === 'unscheduled') {
                $warnings[] = "$date requires an effective shift for working-day proration.";
            }
            $days[$date] = [
                'schedule' => $schedule, 'attendance_id' => $record?->id, 'attendance_version' => $record?->version,
                'attendance_status' => $record?->status, 'worked_minutes' => $record?->worked_minutes,
                'leave_id' => $approvedLeave?->id, 'leave_units' => (int) ($approvedLeave?->units ?? 0), 'leave_paid' => $approvedLeave?->paid,
                'approved_overtime_minutes' => $overtime, 'unpaid_units' => $unpaid,
                'eligible_units' => $policy === 'calendar' || $baseline ? 2 : 0,
                'employment_id' => $employment->id,
            ];
        }

        if ($latest && $context->branch && ! isset($branches[$context->branch->id])) {
            return [];
        }
        if (! $latest) {
            return [];
        }
        if ($context->branch && count($branches) > 1) {
            $warnings[] = 'Use a business-wide payroll run for a mid-period branch transfer.';
        }
        if (! $divisor) {
            $warnings[] = 'The proration period has no payable day units.';
        }

        return compact('days', 'divisor', 'latest', 'branches', 'warnings', 'notes');
    }
}
