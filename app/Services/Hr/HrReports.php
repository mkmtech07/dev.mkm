<?php

namespace App\Services\Hr;

use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrReports
{
    public function __construct(private readonly HrAccess $access, private readonly Attendance $attendance, private readonly Leave $leave) {}

    public function filters(Request $request, bool $monthly = true): array
    {
        $day = WorkCalendar::local('today');
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before:9999-01-01',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before:9999-01-01',
            'employee_id' => 'nullable|integer|min:1', 'branch_id' => 'nullable|integer|min:1', 'department_id' => 'nullable|integer|min:1',
            'status' => 'nullable|in:present,absent,half_day,holiday,weekly_off,clocked_in,approved_leave',
            'employment_status' => 'nullable|in:active,inactive,suspended,resigned,terminated',
            'year' => 'nullable|integer|between:1900,9998',
        ]);
        $filters['from'] ??= isset($filters['to']) ? WorkCalendar::local($filters['to'])->startOfMonth()->toDateString()
            : ($monthly ? $day->startOfMonth()->toDateString() : $day->toDateString());
        $filters['to'] ??= $day->max(WorkCalendar::local($filters['from']))->toDateString();
        $filters['year'] ??= $day->year;
        if ($filters['to'] < $filters['from']) {
            throw ValidationException::withMessages(['to' => 'The through date must be on or after the from date.']);
        }

        return $filters;
    }

    public function attendanceRows(BusinessDataContext $context, array $filters): Builder
    {
        $dates = [$filters['from'], $filters['to']];
        $leaveDays = $this->attendance->approvedDays($context)->whereBetween('day.leave_on', $dates)
            ->select('hr_leave_requests.employee_id', 'hr_leave_requests.branch_id', 'day.leave_on', 'day.units', 'hr_leave_requests.paid');
        $recorded = $this->access->records($context, 'hr_attendance')->whereBetween('hr_attendance.work_date', $dates)
            ->leftJoinSub(clone $leaveDays, 'approved', fn ($join) => $join->on('approved.employee_id', '=', 'hr_attendance.employee_id')
                ->on('approved.branch_id', '=', 'hr_attendance.branch_id')->on('approved.leave_on', '=', 'hr_attendance.work_date'))
            ->select('hr_attendance.id as attendance_id', 'hr_attendance.employee_id', 'hr_attendance.branch_id', 'hr_attendance.work_date')
            ->selectRaw("CASE WHEN approved.units = 2 THEN 'approved_leave' ELSE hr_attendance.status END as status")
            ->addSelect('hr_attendance.checked_in_at', 'hr_attendance.checked_out_at', 'hr_attendance.worked_minutes', 'hr_attendance.late_minutes',
                'hr_attendance.early_minutes', 'hr_attendance.overtime_minutes', 'approved.units as leave_units', 'approved.paid');
        $leaveOnly = DB::query()->fromSub($leaveDays, 'approved')
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('hr_attendance as record')
                ->where('record.tenant_id', $context->tenant()->id)->whereColumn('record.employee_id', 'approved.employee_id')
                ->whereColumn('record.branch_id', 'approved.branch_id')->whereColumn('record.work_date', 'approved.leave_on'))
            ->selectRaw("NULL as attendance_id, approved.employee_id, approved.branch_id, approved.leave_on as work_date, 'approved_leave' as status,
                NULL as checked_in_at, NULL as checked_out_at, NULL as worked_minutes, 0 as late_minutes, 0 as early_minutes,
                0 as overtime_minutes, approved.units as leave_units, approved.paid");
        $rows = DB::query()->fromSub($recorded->unionAll($leaveOnly), 'time_rows')
            ->join('hr_employees as employee', 'employee.id', '=', 'time_rows.employee_id')
            ->join('tenant_branches as branch', 'branch.id', '=', 'time_rows.branch_id')
            ->select('time_rows.*', 'employee.code', 'employee.name as employee_name', 'branch.name as branch_name')
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('time_rows.status', $status));

        return $this->subjectFilters($rows, $filters, 'time_rows', 'work_date', $context);
    }

    public function headcount(BusinessDataContext $context, array $filters): Builder
    {
        return $this->access->records($context, 'hr_employees')
            ->join('tenant_branches as branch', 'branch.id', '=', 'hr_employees.branch_id')
            ->leftJoin('hr_departments as dept', 'dept.id', '=', 'hr_employees.department_id')
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->where('hr_employees.branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('hr_employees.department_id', $id))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('hr_employees.id', $id))
            ->when($filters['employment_status'] ?? null, fn (Builder $query, string $status) => $query->where('hr_employees.status', $status))
            ->groupBy('branch.id', 'branch.name', 'dept.id', 'dept.name', 'hr_employees.status')
            ->selectRaw('branch.name as branch_name, dept.name as department, hr_employees.status, COUNT(*) as employees');
    }

    public function utilization(BusinessDataContext $context, array $filters): Builder
    {
        $rows = $this->attendance->approvedDays($context)->whereBetween('day.leave_on', [$filters['from'], $filters['to']])
            ->join('hr_employees as employee', 'employee.id', '=', 'hr_leave_requests.employee_id')
            ->join('tenant_branches as branch', 'branch.id', '=', 'hr_leave_requests.branch_id')
            ->join('hr_leave_types as type', 'type.id', '=', 'hr_leave_requests.leave_type_id')
            ->select('day.leave_on', 'employee.name as employee_name', 'branch.name as branch_name',
                'type.name as type_name', 'hr_leave_requests.paid', 'day.units');

        return $this->subjectFilters($rows, $filters, 'hr_leave_requests', 'leave_on', $context, 'day');
    }

    public function balances(BusinessDataContext $context, array $filters): Builder
    {
        return $this->leave->balances($context, $filters['year'])
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('employee.id', $id))
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->where('employee.branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('employee.department_id', $id));
    }

    private function subjectFilters(Builder $rows, array $filters, string $table, string $date, BusinessDataContext $context, ?string $dateTable = null): Builder
    {
        $dateTable ??= $table;
        $history = $this->access->business($context, 'hr_employment_history')
            ->whereColumn('hr_employment_history.employee_id', $table.'.employee_id')
            ->whereColumn('hr_employment_history.effective_on', '<=', $dateTable.'.'.$date)
            ->orderByDesc('effective_on')->orderByDesc('id')->limit(1)->select('department_id');

        return $rows->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where($table.'.employee_id', $id))
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->where($table.'.branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where($history, '=', $id));
    }
}
