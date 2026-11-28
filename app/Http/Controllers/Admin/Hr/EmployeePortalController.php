<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Hr\EmployeeDirectory;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrReports;
use App\Services\Hr\Leave;
use App\Services\Hr\WorkCalendar;
use App\Services\Payroll\PayrollAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EmployeePortalController extends Controller
{
    public function __construct(private readonly HrAccess $access, private readonly EmployeeDirectory $directory,
        private readonly HrReports $reports, private readonly Leave $leave) {}

    public function index(Request $request, Tenant $tenant, PayrollAccess $payroll): Response
    {
        $context = $this->access->context($request, 'personal');
        $employee = $this->access->linkedEmployee($context);
        $today = WorkCalendar::local('today');
        $filters = $this->reports->filters($request);
        $attendance = $this->reports->attendanceRows($context, [...$filters, 'employee_id' => $employee->id])
            ->latest('work_date')->paginate(15, ['*'], 'attendance_page')->withQueryString();
        $leave = $this->leave->requests($context)->where('hr_leave_requests.employee_id', $employee->id)
            ->latest('hr_leave_requests.id')->paginate(15, ['*'], 'leave_page')->withQueryString();
        $balances = $this->leave->balances($context, $filters['year'])->where('employee.id', $employee->id)->orderBy('type.name')->get();
        $shifts = $this->access->records($context, 'hr_shift_assignments')->where('employee_id', $employee->id)
            ->whereNull('cancelled_at')
            ->join('hr_shifts as shift', 'shift.id', '=', 'hr_shift_assignments.shift_id')
            ->latest('hr_shift_assignments.starts_on')->limit(12)->get(['shift.name', 'shift.starts_at', 'shift.ends_at',
                'hr_shift_assignments.starts_on', 'hr_shift_assignments.ends_on', 'shift.working_days']);
        $holidays = $this->access->business($context, 'hr_holidays')->whereIn('calendar_key', [0, $employee->branch_id])
            ->where('active', true)->whereBetween('holiday_on', [$today->toDateString(), $today->endOfYear()->toDateString()])
            ->orderBy('holiday_on')->paginate(15, ['holiday_on', 'name'], 'holiday_page')->withQueryString();
        $profileRequests = $this->access->records($context, 'hr_profile_corrections')->where('employee_id', $employee->id)
            ->latest('id')->limit(10)->get(['status', 'created_at']);
        $attendanceRequests = $this->access->records($context, 'hr_attendance_corrections')->where('hr_attendance_corrections.employee_id', $employee->id)
            ->join('hr_attendance as attendance', 'attendance.id', '=', 'hr_attendance_corrections.attendance_id')
            ->latest('hr_attendance_corrections.id')->limit(10)->get(['attendance.work_date', 'hr_attendance_corrections.status',
                'hr_attendance_corrections.decision_reason']);

        return response()->view('admin.business.hr.portal', [
            'tenant' => $tenant, 'employee' => $employee, 'attendance' => $attendance, 'leave' => $leave, 'balances' => $balances,
            'shifts' => $shifts, 'holidays' => $holidays, 'filters' => $filters, 'profileRequests' => $profileRequests, 'attendanceRequests' => $attendanceRequests,
            'clockEnabled' => (bool) $this->access->settings($context)->employee_clock,
            'showPersonalPayroll' => $payroll->allows($context, 'personal'),
            'types' => $this->access->business($context, 'hr_leave_types')->where('active', true)->orderBy('name')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function requestCorrection(Request $request, Tenant $tenant): Response
    {
        $id = $this->access->write($request, 'personal', function (BusinessDataContext $context) use ($request): int {
            $employee = $this->access->linkedEmployee($context);
            $data = $request->validate([
                'hr_personal' => 'required|array:email,phone,address',
                'hr_personal.email' => 'nullable|email|max:160', 'hr_personal.phone' => 'nullable|string|max:40',
                'hr_personal.address' => 'nullable|string|max:500',
            ]);
            $proposal = array_filter($data['hr_personal'], fn ($value) => $value !== null);
            if (! $proposal || ! array_diff_assoc($proposal, $employee->personal ?? [])) {
                throw ValidationException::withMessages(['hr_personal' => 'Enter at least one changed contact field.']);
            }
            abort_if($this->access->business($context, 'hr_profile_corrections')->where('employee_id', $employee->id)->where('status', 'pending')->exists(),
                409, 'A profile correction is already pending.');
            $id = $this->directory->insert($context, 'hr_profile_corrections', [
                'employee_id' => $employee->id, 'branch_id' => $employee->branch_id, 'employee_version' => $employee->version,
                'proposal' => Crypt::encryptString(json_encode($proposal, JSON_THROW_ON_ERROR)),
                'status' => 'pending', 'requested_by' => $context->membership->user_id,
            ]);
            $this->directory->audit($context, 'profile.correction_requested', $employee->id, ['correction_id' => $id, 'fields' => array_keys($proposal)]);

            return $id;
        });

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : back()->with('success', 'Profile correction requested.');
    }

    public function corrections(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'manage');
        $status = $request->validate(['status' => 'nullable|in:pending,approved,rejected'])['status'] ?? 'pending';
        $rows = $this->access->records($context, 'hr_profile_corrections')->where('hr_profile_corrections.status', $status)
            ->join('hr_employees as employee', 'employee.id', '=', 'hr_profile_corrections.employee_id')
            ->leftJoin('hr_employee_memberships as link', 'link.employee_id', '=', 'employee.id')
            ->latest('hr_profile_corrections.id')->paginate(25, ['hr_profile_corrections.*', 'employee.name as employee_name', 'link.membership_id'])
            ->withQueryString()->through(function ($row) {
                $row->proposal = json_decode(Crypt::decryptString($row->proposal), true, flags: JSON_THROW_ON_ERROR);

                return $row;
            });

        return response()->view('admin.business.hr.profile-corrections', [
            'tenant' => $tenant, 'rows' => $rows, 'membership' => $context->membership, 'status' => $status,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function decideCorrection(Request $request, Tenant $tenant, int $id): Response
    {
        $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $id): void {
            $data = $request->validate(['decision' => 'required|in:approved,rejected']);
            $query = $this->access->records($context, 'hr_profile_corrections')->where('id', $id);
            $correction = $query->first() ?? abort(404);
            $employee = $this->access->employee($context, $correction->employee_id);
            abort_if($correction->requested_by === $context->membership->user_id || $employee->membership_id === $context->membership->id, 403);
            abort_unless($correction->status === 'pending', 409);
            if ($data['decision'] === 'approved') {
                abort_unless($employee->version === $correction->employee_version && $employee->branch_id === $correction->branch_id, 409,
                    'The employee changed after the request. Reject it and request the current details.');
                $proposal = json_decode(Crypt::decryptString($correction->proposal), true, flags: JSON_THROW_ON_ERROR);
                $employee->personal = array_replace($employee->personal ?? [], $proposal);
                $employee->version++;
                $employee->save();
            }
            $query->update(['status' => $data['decision'], 'decided_by' => $context->membership->user_id, 'decided_at' => now(), 'updated_at' => now()]);
            $this->directory->audit($context, 'profile.correction_'.$data['decision'], $employee->id, ['correction_id' => $id]);
        });

        return $request->expectsJson() ? response()->noContent() : back()->with('success', 'Profile correction decision recorded.');
    }
}
