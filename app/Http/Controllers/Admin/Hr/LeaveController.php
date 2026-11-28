<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Hr\EmployeeDirectory;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Leave;
use App\Services\Hr\WorkCalendar;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LeaveController extends Controller
{
    public function __construct(private readonly HrAccess $access, private readonly EmployeeDirectory $directory, private readonly Leave $leave) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $filter = $request->validate(['status' => 'nullable|in:pending,approved,rejected,cancelled', 'employee_id' => 'nullable|integer|min:1']);
        $rows = $this->leave->requests($context)->leftJoin('hr_employee_memberships as link', 'link.employee_id', '=', 'employee.id')
            ->addSelect('link.membership_id')
            ->when($filter['status'] ?? null, fn ($query, $value) => $query->where('hr_leave_requests.status', $value))
            ->when($filter['employee_id'] ?? null, fn ($query, $value) => $query->where('hr_leave_requests.employee_id', $value))
            ->latest('hr_leave_requests.id')->paginate(25)->withQueryString();

        return response()->view('admin.business.hr.leave', [
            'tenant' => $tenant, 'rows' => $rows, 'filter' => $filter, 'membership' => $context->membership,
            'employees' => $this->directory->rows($context)->orderBy('hr_employees.name')->get(),
            'types' => $this->access->business($context, 'hr_leave_types')->where('active', true)->orderBy('name')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request, Tenant $tenant): Response
    {
        $personal = $request->routeIs('admin.business.hr.me.*');
        $id = $this->access->write($request, $personal ? 'personal' : 'directory', function (BusinessDataContext $context) use ($request, $personal): int {
            $data = $request->validate([
                'employee_id' => $personal ? 'missing' : 'required|integer|min:1', 'leave_type_id' => 'required|integer|min:1',
                'starts_on' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before:9999-01-01',
                'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on|before:9999-01-01',
                'half_day' => 'required|boolean', 'reason' => 'required|string|max:500',
            ]);
            $employee = $personal ? $this->access->linkedEmployee($context) : $this->access->employee($context, $data['employee_id']);

            return $this->leave->submit($context, $employee, $data);
        });

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : back()->with('success', 'Leave requested.');
    }

    public function decide(Request $request, Tenant $tenant, int $id): Response
    {
        $personal = $request->routeIs('admin.business.hr.me.*');
        $this->access->write($request, $personal ? 'personal' : 'directory', function (BusinessDataContext $context) use ($request, $personal, $id): void {
            $data = $request->validate(['reason' => 'required|string|max:500',
                'decision' => $personal ? 'missing' : 'required|in:approved,rejected,cancelled']);
            $this->leave->decide($context, $id, $personal ? 'cancelled' : $data['decision'], $data['reason'],
                $personal ? $this->access->linkedEmployee($context) : null);
        });

        return $request->expectsJson() ? response()->noContent() : back()->with('success', 'Leave decision recorded.');
    }

    public function balances(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $data = $request->validate(['employee_id' => 'nullable|integer|min:1', 'year' => 'nullable|integer|between:1900,9998']);
        $year = $data['year'] ?? WorkCalendar::local('today')->year;
        $employee = isset($data['employee_id']) ? $this->access->employee($context, $data['employee_id']) : null;
        $rows = $this->leave->balances($context, $year)->when($employee, fn ($query) => $query->where('employee.id', $employee->id))
            ->orderBy('employee.name')->orderBy('employee.id')->orderBy('type.id')->paginate(25)->withQueryString();
        $events = $employee ? $this->access->records($context, 'hr_leave_balance_events')->where('employee_id', $employee->id)->where('year', $year)
            ->join('hr_leave_types as type', 'type.id', '=', 'hr_leave_balance_events.leave_type_id')
            ->latest('hr_leave_balance_events.id')->paginate(25, ['hr_leave_balance_events.*', 'type.name as type_name'], 'events_page')->withQueryString() : null;

        return response()->view('admin.business.hr.leave-balances', [
            'tenant' => $tenant, 'year' => $year, 'employee' => $employee, 'rows' => $rows, 'events' => $events,
            'manage' => $this->access->allows($context, 'manage'),
            'employees' => $this->directory->rows($context)->orderBy('hr_employees.name')->get(),
            'types' => $this->access->business($context, 'hr_leave_types')->where('active', true)->where('paid', true)->orderBy('name')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function allocate(Request $request, Tenant $tenant): Response
    {
        $id = $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request): int {
            $data = $request->validate([
                'employee_id' => 'required|integer|min:1', 'leave_type_id' => 'required|integer|min:1',
                'year' => 'required|integer|between:1900,9998', 'kind' => 'required|in:annual,opening,carry_forward,accrual,adjustment',
                'units' => 'nullable|integer|between:-732,732', 'month' => 'nullable|integer|between:1,12', 'reason' => 'required|string|max:500',
            ]);

            return $this->leave->allocate($context, $this->access->employee($context, $data['employee_id']), $data);
        });

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : back()->with('success', 'Leave balance event recorded.');
    }

    public function types(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'manage');

        return response()->view('admin.business.hr.leave-types', [
            'tenant' => $tenant, 'rows' => $this->access->business($context, 'hr_leave_types')->orderBy('name')->paginate(25),
        ]);
    }

    public function saveType(Request $request, Tenant $tenant, ?int $id = null): Response
    {
        $type = $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->leave->saveType($context, $id, $request->validate([
            'code' => ['required', 'max:24', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'], 'name' => 'required|string|max:100',
            'active' => 'required|boolean', 'paid' => 'required|boolean', 'allow_overdraw' => 'required|boolean',
            'annual_units' => 'required|integer|between:0,732', 'carry_units' => 'required|integer|between:0,732',
        ])));

        return $request->expectsJson() ? response()->json(['id' => $type], $id ? 200 : 201) : back()->with('success', 'Leave type saved.');
    }
}
