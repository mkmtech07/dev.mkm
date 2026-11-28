<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Hr\Attendance;
use App\Services\Hr\EmployeeDirectory;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrReports;
use App\Services\Hr\WorkCalendar;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class TimeController extends Controller
{
    public function __construct(private readonly HrAccess $access, private readonly EmployeeDirectory $directory,
        private readonly WorkCalendar $calendar, private readonly Attendance $attendance, private readonly HrReports $reports) {}

    public function shifts(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $manage = $this->access->allows($context, 'manage');
        $shifts = $this->access->records($context, 'hr_shifts', shared: true)->orderBy('name')->paginate(20);
        $assignments = $this->access->records($context, 'hr_shift_assignments')
            ->join('hr_employees as employee', 'employee.id', '=', 'hr_shift_assignments.employee_id')
            ->join('hr_shifts as shift', 'shift.id', '=', 'hr_shift_assignments.shift_id')->latest('hr_shift_assignments.starts_on')
            ->paginate(20, ['hr_shift_assignments.*', 'employee.name as employee_name', 'shift.name as shift_name'], 'assignments_page');

        return response()->view('admin.business.hr.shifts', [
            'tenant' => $tenant, 'shifts' => $shifts, 'assignments' => $assignments, 'manage' => $manage,
            'branches' => $manage ? $this->access->branches($context)->active()->orderBy('name')->get(['id', 'name']) : collect(),
            'employees' => $manage ? $this->directory->rows($context, ['status' => 'active'])->orderBy('hr_employees.name')->get() : collect(),
            'options' => $manage ? $this->access->records($context, 'hr_shifts', shared: true)->where('active', true)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function saveShift(Request $request, Tenant $tenant): Response
    {
        $saved = $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->calendar->saveShift($context, $request->validate([
            'name' => 'required|string|max:100', 'branch_id' => 'nullable|integer|min:1',
            'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|different:starts_at',
            'break_minutes' => 'required|integer|min:0|max:720', 'grace_minutes' => 'required|integer|min:0|max:180',
            'days' => 'required|array|min:1|max:7', 'days.*' => 'required|integer|between:1,7|distinct',
            ...$this->dateRange(),
        ])));

        return $this->created($request, $saved, 'Shift saved.');
    }

    public function shiftState(Request $request, Tenant $tenant, int $id): Response
    {
        $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $id): void {
            $data = $request->validate(['active' => 'required|boolean']);
            $this->calendar->shiftState($context, $id, (bool) $data['active']);
        });

        return $request->expectsJson() ? response()->noContent() : back()->with('success', 'Shift updated.');
    }

    public function assign(Request $request, Tenant $tenant): Response
    {
        $saved = $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request): int {
            $data = $request->validate(['employee_id' => 'required|integer|min:1', 'shift_id' => 'required|integer|min:1', ...$this->dateRange()]);

            return $this->calendar->assign($context, $this->access->employee($context, $data['employee_id']), $data);
        });

        return $this->created($request, $saved, 'Shift assigned.');
    }

    public function cancelAssignment(Request $request, Tenant $tenant, int $id): Response
    {
        $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $id): void {
            $data = $request->validate(['reason' => 'required|string|max:500']);
            $this->calendar->cancelAssignment($context, $id, $data['reason']);
        });

        return $request->expectsJson() ? response()->noContent() : back()->with('success', 'Future shift assignment cancelled.');
    }

    public function holidays(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $manage = $this->access->allows($context, 'manage');
        $year = $request->validate(['year' => 'nullable|integer|between:1900,9998'])['year'] ?? WorkCalendar::local('today')->year;
        $holidays = $this->access->records($context, 'hr_holidays', shared: true)->whereBetween('holiday_on', [$year.'-01-01', $year.'-12-31'])
            ->leftJoin('tenant_branches as branch', 'branch.id', '=', 'hr_holidays.branch_id')->orderBy('holiday_on')
            ->paginate(30, ['hr_holidays.*', 'branch.name as branch_name'])->withQueryString();

        return response()->view('admin.business.hr.holidays', [
            'tenant' => $tenant, 'holidays' => $holidays, 'year' => $year, 'manage' => $manage,
            'branches' => $manage ? $this->access->branches($context)->active()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function saveHoliday(Request $request, Tenant $tenant): Response
    {
        $saved = $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->calendar->saveHoliday($context, $request->validate([
            'name' => 'required|string|max:120', 'branch_id' => 'nullable|integer|min:1', 'active' => 'required|boolean',
            'holiday_on' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before:9999-01-01',
        ])));

        return $this->created($request, $saved, 'Holiday saved.');
    }

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $filters = $this->reports->filters($request);
        $rows = $this->reports->attendanceRows($context, $filters)->orderByDesc('work_date')->orderBy('employee_id')->paginate(25)->withQueryString();

        return response()->view('admin.business.hr.attendance', [
            'tenant' => $tenant, 'rows' => $rows, 'filters' => $filters,
            'employees' => $this->directory->rows($context)->orderBy('hr_employees.name')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function manual(Request $request, Tenant $tenant): Response
    {
        $saved = $this->access->write($request, 'directory', function (BusinessDataContext $context) use ($request): int {
            $data = $request->validate([
                'employee_id' => 'required|integer|min:1',
                'work_date' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.WorkCalendar::local('today')->toDateString(),
                ...$this->measurements(),
            ]);

            return $this->attendance->manual($context, $this->access->employee($context, $data['employee_id']), $data);
        });

        return $this->created($request, $saved, 'Attendance recorded.');
    }

    public function clock(Request $request, Tenant $tenant, string $action): Response
    {
        $id = $this->access->write($request, 'personal', fn (BusinessDataContext $context) => $this->attendance
            ->clock($context, $this->access->linkedEmployee($context), $action));

        return $request->expectsJson() ? response()->json(['id' => $id], $action === 'in' ? 201 : 200)
            : back()->with('success', $action === 'in' ? 'Checked in.' : 'Checked out.');
    }

    public function correction(Request $request, Tenant $tenant, int $id): Response
    {
        $personal = $request->routeIs('admin.business.hr.me.*');
        $saved = $this->access->write($request, $personal ? 'personal' : 'directory', function (BusinessDataContext $context) use ($request, $personal, $id): int {
            $record = $this->access->records($context, 'hr_attendance')->where('id', $id)
                ->when($personal, fn ($query) => $query->where('employee_id', $this->access->linkedEmployee($context)->id))->first() ?? abort(404);

            $data = $request->validate([
                ...$this->measurements($personal), 'reason' => 'required|string|max:500',
            ]);
            if ($personal && in_array($data['status'], ['present', 'half_day'], true)) {
                $data['overtime_minutes'] = $record->overtime_minutes;
            }

            return $this->attendance->correction($context, $record, $data);
        });

        return $this->created($request, $saved, 'Attendance correction requested.');
    }

    public function corrections(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $status = $request->validate(['status' => 'nullable|in:pending,approved,rejected'])['status'] ?? 'pending';
        $rows = $this->access->records($context, 'hr_attendance_corrections')->where('hr_attendance_corrections.status', $status)
            ->join('hr_employees as employee', 'employee.id', '=', 'hr_attendance_corrections.employee_id')
            ->leftJoin('hr_employee_memberships as link', 'link.employee_id', '=', 'employee.id')
            ->join('hr_attendance as attendance', 'attendance.id', '=', 'hr_attendance_corrections.attendance_id')
            ->latest('hr_attendance_corrections.id')->paginate(25, ['hr_attendance_corrections.*', 'employee.name as employee_name',
                'link.membership_id', 'attendance.work_date'])->withQueryString();

        return response()->view('admin.business.hr.attendance-corrections', [
            'tenant' => $tenant, 'rows' => $rows, 'membership' => $context->membership, 'status' => $status,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, Tenant $tenant, int $id): Response
    {
        $this->access->write($request, 'directory', function (BusinessDataContext $context) use ($request, $id): void {
            $data = $request->validate(['decision' => 'required|in:approved,rejected', 'reason' => 'required|string|max:500']);
            $this->attendance->decide($context, $id, $data['decision'], $data['reason']);
        });

        return $request->expectsJson() ? response()->noContent() : back()->with('success', 'Correction decision recorded.');
    }

    private function measurements(bool $personal = false): array
    {
        return [
            'status' => ['required', Rule::in(Attendance::STATUSES)], 'check_in' => 'nullable|date_format:Y-m-d\TH:i',
            'check_out' => 'nullable|date_format:Y-m-d\TH:i',
            'overtime_minutes' => $personal ? 'missing' : 'nullable|integer|min:0|max:480',
        ];
    }

    private function dateRange(): array
    {
        return ['starts_on' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before:9999-01-01',
            'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on|before:9999-01-01'];
    }

    private function created(Request $request, int $id, string $message): Response
    {
        return $request->expectsJson() ? response()->json(['id' => $id], 201) : back()->with('success', $message);
    }
}
