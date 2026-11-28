<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrReports;
use App\Services\Hr\WorkCalendar;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    private const ATTENDANCE_COLUMNS = [
        'work_date' => 'Date', 'employee_name' => 'Employee', 'branch_name' => 'Branch', 'status' => 'Status', 'worked_minutes' => 'Worked (min)',
        'late_minutes' => 'Late (min)', 'early_minutes' => 'Early departure (min)', 'overtime_minutes' => 'Overtime (min)', 'leave_days' => 'Leave days',
    ];

    public const TITLES = [
        'headcount' => 'Department and branch summary', 'attendance' => 'Daily and monthly attendance', 'late-early' => 'Late arrivals and early departures',
        'overtime' => 'Approved overtime', 'leave-utilization' => 'Leave utilization', 'leave-balances' => 'Leave balances',
    ];

    public function __construct(private readonly HrAccess $access, private readonly HrReports $reports) {}

    public function dashboard(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $today = WorkCalendar::local('today')->toDateString();
        $headcount = $this->reports->headcount($context, [])->orderBy('branch.name')->orderBy('dept.name')->get();
        $time = $this->reports->attendanceRows($context, ['from' => $today, 'to' => $today]);
        $summary = (clone $time)->select('time_rows.status')->selectRaw('COUNT(*) as employees')
            ->groupBy('time_rows.status')->pluck('employees', 'status');
        $onLeave = $time->whereNotNull('leave_units')->count();
        $corrections = $this->access->records($context, 'hr_attendance_corrections')->where('status', 'pending')->count();
        $leave = $this->access->records($context, 'hr_leave_requests')->where('status', 'pending')->count();
        $holidays = $this->access->records($context, 'hr_holidays', shared: true)->where('active', true)->where('holiday_on', '>=', $today)
            ->leftJoin('tenant_branches as branch', 'branch.id', '=', 'hr_holidays.branch_id')->orderBy('holiday_on')->limit(7)
            ->get(['holiday_on', 'hr_holidays.name', 'branch.name as branch_name']);

        return response()->view('admin.business.hr.dashboard', [
            'tenant' => $tenant, 'today' => $today, 'headcount' => $headcount, 'holidays' => $holidays, 'summary' => $summary,
            'metrics' => ['Active employees' => $headcount->where('status', 'active')->sum('employees'),
                'Present today' => $summary->get('present', 0), 'Absent today' => $summary->get('absent', 0), 'Approved leave today' => $onLeave,
                'Pending attendance corrections' => $corrections, 'Pending leave requests' => $leave],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, Tenant $tenant, string $report = 'headcount'): Response
    {
        $context = $this->access->context($request, 'directory');
        $filters = $this->reports->filters($request);
        [$rows, $columns] = match ($report) {
            'headcount' => [$this->reports->headcount($context, $filters)->orderBy('branch.name')->orderBy('dept.name')->orderBy('hr_employees.status'),
                ['branch_name' => 'Branch', 'department' => 'Department', 'status' => 'Status', 'employees' => 'Employees']],
            'leave-balances' => [$this->reports->balances($context, $filters)->orderBy('employee.name')->orderBy('employee.id')->orderBy('type.id'),
                ['employee_name' => 'Employee', 'type_name' => 'Leave type', 'days' => 'Days remaining']],
            'leave-utilization' => [$this->reports->utilization($context, $filters)->orderBy('day.leave_on')->orderBy('day.id'),
                ['leave_on' => 'Date', 'employee_name' => 'Employee', 'branch_name' => 'Branch', 'type_name' => 'Leave type', 'paid' => 'Pay treatment', 'days' => 'Days']],
            default => [$this->reports->attendanceRows($context, $filters)
                ->when($report === 'late-early', fn ($query) => $query->where(fn ($flags) => $flags->where('late_minutes', '>', 0)->orWhere('early_minutes', '>', 0)))
                ->when($report === 'overtime', fn ($query) => $query->where('overtime_minutes', '>', 0))
                ->orderBy('work_date')->orderBy('employee_id'), self::ATTENDANCE_COLUMNS],
        };
        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($rows, $columns): void {
                $output = fopen('php://output', 'w');
                fputcsv($output, array_values($columns), ',', '"', '');
                foreach ($rows->lazy(500) as $row) {
                    fputcsv($output, array_map(fn ($field) => CsvCell::protect($this->value($row, $field)), array_keys($columns)), ',', '"', '');
                }
                fclose($output);
            }, 'hr-'.$report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }
        $page = $rows->paginate(30)->withQueryString()->through(fn ($row) => array_map(fn ($field) => $this->value($row, $field), array_keys($columns)));

        return response()->view('admin.business.hr.report', [
            'tenant' => $tenant, 'report' => $report, 'titles' => self::TITLES, 'page' => $page, 'columns' => $columns, 'filters' => $filters,
            'branches' => $this->access->branches($context)->orderBy('name')->get(['id', 'name']),
            'departments' => $this->access->records($context, 'hr_departments', shared: true)->orderBy('name')->get(['id', 'name']),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function value(object $row, string $field): int|string|null
    {
        return match ($field) {
            'days' => $this->days($row->units),
            'leave_days' => $row->leave_units === null ? null : $this->days($row->leave_units),
            'paid' => $row->paid ? 'Paid' : 'Unpaid',
            default => $row->{$field},
        };
    }

    private function days(int $units): int|string
    {
        return $units % 2 === 0 ? intdiv($units, 2) : number_format($units / 2, 1, '.', '');
    }
}
