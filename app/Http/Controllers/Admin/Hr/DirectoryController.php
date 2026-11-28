<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Http\Controllers\Controller;
use App\Models\Hr\Employee;
use App\Models\Tenant;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Hr\EmployeeDirectory;
use App\Services\Hr\HrAccess;
use App\Support\CsvCell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class DirectoryController extends Controller
{
    public function __construct(private readonly HrAccess $access, private readonly EmployeeDirectory $directory) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'directory');
        $filters = $request->validate([
            'search' => 'nullable|string|max:120', 'status' => ['nullable', Rule::in(Employee::STATUSES)],
            'branch_id' => 'nullable|integer|min:1', 'department_id' => 'nullable|integer|min:1', 'employee_id' => 'nullable|integer|min:1',
        ]);
        $rows = $this->directory->rows($context, $filters)->orderBy('hr_employees.id');
        if ($request->routeIs('admin.business.hr.employees.export')) {
            return response()->streamDownload(function () use ($rows): void {
                $output = fopen('php://output', 'w');
                fputcsv($output, ['Code', 'Employee', 'Branch', 'Department', 'Designation', 'Status', 'Joined on', 'Employment type'], ',', '"', '');
                foreach ($rows->lazyById(500, 'hr_employees.id', 'id') as $row) {
                    $fields = [$row->code, $row->name, $row->branch, $row->department, $row->designation, $row->status, $row->joined_on, $row->employment_type];
                    fputcsv($output, array_map(CsvCell::protect(...), $fields), ',', '"', '');
                }
                fclose($output);
            }, 'employee-directory.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }
        $employees = $rows->paginate(30)->withQueryString();
        if ($request->expectsJson() || $request->routeIs('admin.business.hr.api.*')) {
            return response()->json($employees)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('admin.business.hr.employees', [
            'tenant' => $tenant, 'employees' => $employees, 'filters' => $filters,
            'branches' => $this->access->branches($context)->orderBy('name')->get(['id', 'name']),
            'departments' => $this->access->records($context, 'hr_departments', shared: true)->orderBy('name')->get(['id', 'name']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function form(Request $request, Tenant $tenant, ?int $id = null): Response
    {
        $context = $this->access->context($request, 'directory');
        $employee = $id ? $this->access->employee($context, $id) : null;
        $admin = $this->access->allows($context, 'manage');
        $members = $admin ? $this->directory->memberships($context)->join('users', 'users.id', '=', 'member.user_id')
            ->whereNotIn('member.id', $this->access->business($context, 'hr_employee_memberships')
                ->when($id, fn ($query) => $query->where('employee_id', '!=', $id))->select('membership_id'))
            ->orderBy('users.name')->get(['member.id', 'users.name', 'users.email']) : collect();
        $history = $employee ? $this->access->records($context, 'hr_employment_history')->where('employee_id', $id)
            ->join('tenant_branches as branch', 'branch.id', '=', 'hr_employment_history.branch_id')
            ->leftJoin('hr_departments as dept', 'dept.id', '=', 'hr_employment_history.department_id')
            ->leftJoin('hr_designations as designation', 'designation.id', '=', 'hr_employment_history.designation_id')
            ->leftJoin('hr_employees as manager', 'manager.id', '=', 'hr_employment_history.manager_id')
            ->latest('hr_employment_history.id')->paginate(15, ['hr_employment_history.*', 'branch.name as branch', 'dept.name as department',
                'designation.name as designation', 'manager.name as manager'], 'history_page') : null;

        return response()->view('admin.business.hr.employee', [
            'tenant' => $tenant, 'employee' => $employee, 'admin' => $admin, 'members' => $members, 'history' => $history, 'selectedBranch' => $context->branch,
            'branches' => $this->access->branches($context)->active()->orderBy('name')->get(['id', 'name']),
            'departments' => $this->access->records($context, 'hr_departments', shared: true)->orderBy('name')->get(),
            'designations' => $this->access->records($context, 'hr_designations', shared: true)->orderBy('name')->get(),
            'managers' => $this->directory->rows($context, ['status' => 'active'])->when($id, fn ($query) => $query->where('hr_employees.id', '!=', $id))
                ->orderBy('hr_employees.name')->get(),
            'documents' => $admin && $id ? $this->access->business($context, 'hr_employee_documents')->where('employee_id', $id)
                ->latest('id')->paginate(15, ['id', 'kind', 'label', 'created_at'], 'document_page') : null,
            'editable' => $admin || ! $employee || $employee->membership_id !== $context->membership->id,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, Tenant $tenant, ?int $id = null): Response
    {
        $saved = $this->access->write($request, 'directory', function (BusinessDataContext $context) use ($request, $id): Employee {
            $admin = $this->access->allows($context, 'manage');
            $today = today(Gst::TIMEZONE)->toDateString();
            $data = $request->validate([
                'version' => [$id ? 'required' : 'nullable', 'integer', 'min:1'],
                'code' => ['required', 'max:32', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'], 'name' => 'required|string|max:160',
                'branch_id' => 'nullable|integer|min:1', 'department_id' => 'nullable|integer|min:1',
                'designation_id' => 'nullable|integer|min:1', 'manager_id' => 'nullable|integer|min:1',
                'joined_on' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.$today,
                'effective_on' => 'nullable|date_format:Y-m-d|before_or_equal:'.$today, 'reason' => 'nullable|string|max:500',
                'employment_type' => ['required', Rule::in(Employee::TYPES)], 'status' => ['required', Rule::in(Employee::STATUSES)],
                ...($admin ? [
                    'membership_id' => 'nullable|integer|min:1',
                    'hr_personal' => 'sometimes|array:email,phone,birth_date,address,emergency_name,emergency_phone',
                    'hr_personal.email' => 'nullable|email|max:160', 'hr_personal.phone' => 'nullable|string|max:40',
                    'hr_personal.birth_date' => 'nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before:joined_on',
                    'hr_personal.address' => 'nullable|string|max:500', 'hr_personal.emergency_name' => 'nullable|string|max:160',
                    'hr_personal.emergency_phone' => 'nullable|string|max:40',
                    'hr_bank' => 'sometimes|array:holder,account,bank_name,ifsc',
                    'hr_bank.*' => 'nullable|string|max:120',
                    'hr_statutory' => 'sometimes|array:pan,uan,esi,other', 'hr_statutory.*' => 'nullable|string|max:80',
                ] : ['membership_id' => 'missing', 'hr_personal' => 'missing', 'hr_bank' => 'missing', 'hr_statutory' => 'missing']),
            ]);

            return $this->directory->save($context, $id ? $this->access->employee($context, $id) : null, $data);
        });

        return $request->expectsJson() ? response()->json(['id' => $saved->id, 'version' => $saved->version], $id ? 200 : 201)
            : to_route('admin.business.hr.employees.edit', [$tenant, $saved->id])->with('success', 'Employee saved.');
    }

    public function upload(Request $request, Tenant $tenant, int $id): Response
    {
        $path = null;
        $directory = (string) Str::uuid();
        try {
            $document = $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $id, $directory, &$path): int {
                $employee = $this->access->employee($context, $id);
                $data = $request->validate([
                    'kind' => 'required|in:photo,document', 'label' => 'required|string|max:120',
                    'attachment' => $request->input('kind') === 'photo'
                        ? 'required|file|max:4096|extensions:jpg,jpeg,png|mimes:jpg,jpeg,png'
                        : 'required|'.SupportingDocuments::RULE,
                ]);
                $path = SupportingDocuments::store($data['attachment'], $this->documentDirectory($employee, $directory));
                $document = $this->directory->insert($context, 'hr_employee_documents', [
                    'employee_id' => $id, 'kind' => $data['kind'], 'label' => $data['label'], 'directory' => $directory,
                    'path' => $path, 'uploaded_by' => $context->membership->user_id,
                ]);
                $this->directory->audit($context, 'employee.document_added', $id, ['document_id' => $document, 'kind' => $data['kind']]);

                return $document;
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return $request->expectsJson() ? response()->json(['id' => $document], 201) : back()->with('success', 'Private file saved.');
    }

    public function download(Request $request, Tenant $tenant, int $id, int $document): Response
    {
        $context = $this->access->context($request, 'manage');
        $employee = $this->access->employee($context, $id);
        $row = $this->access->business($context, 'hr_employee_documents')->where('employee_id', $id)->where('id', $document)->first() ?? abort(404);

        return SupportingDocuments::download($row->path, $this->documentDirectory($employee, $row->directory), 'employee-'.$row->kind.'-'.$document);
    }

    public function categories(Request $request, Tenant $tenant, string $kind): Response
    {
        $context = $this->access->context($request, 'manage');
        $rows = $this->access->records($context, 'hr_'.$kind, shared: true)->orderBy('hr_'.$kind.'.name');
        if ($kind === 'departments') {
            $rows->leftJoin('hr_department_managers as manager', 'manager.department_id', '=', 'hr_departments.id')
                ->select('hr_departments.*', 'manager.employee_id as department_manager');
        }

        return response()->view('admin.business.hr.categories', [
            'tenant' => $tenant, 'kind' => $kind, 'records' => $rows->paginate(25),
            'branches' => $this->access->branches($context)->active()->orderBy('name')->get(['id', 'name']),
            'managers' => $kind === 'departments' ? $this->access->records($context, 'hr_employees')->where('status', 'active')
                ->whereNotNull('department_id')->orderBy('name')->get(['id', 'name', 'department_id'])->groupBy('department_id') : collect(),
        ]);
    }

    public function saveCategory(Request $request, Tenant $tenant, string $kind, ?int $id = null): Response
    {
        $saved = $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $kind, $id): int {
            $data = $request->validate([
                'name' => 'required|string|max:100', 'code' => ['required', 'max:32', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
                'branch_id' => 'nullable|integer|min:1', 'active' => 'required|boolean',
                'department_manager' => 'nullable|integer|min:1',
            ]);

            return $this->directory->saveCategory($context, $kind, $id, $data);
        });

        return $request->expectsJson() ? response()->json(['id' => $saved], $id ? 200 : 201) : back()->with('success', 'Directory option saved.');
    }

    public function settings(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'manage');

        return response()->view('admin.business.hr.settings', ['tenant' => $tenant, 'settings' => $this->access->settings($context)]);
    }

    public function saveSettings(Request $request, Tenant $tenant): Response
    {
        $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request): void {
            $data = $request->validate(['self_service' => 'required|boolean', 'employee_clock' => 'required|boolean']);
            $data['employee_clock'] = $data['self_service'] && $data['employee_clock'];
            $settings = $this->access->business($context, 'hr_settings');
            if ($settings->exists()) {
                $settings->update([...$data, 'updated_at' => now()]);
            } else {
                $settings->insert([...$data, 'tenant_id' => $context->tenant()->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->directory->audit($context, 'settings.updated', null, $data);
        });

        return $request->expectsJson() ? response()->noContent() : back()->with('success', 'HR settings saved.');
    }

    private function documentDirectory(Employee $employee, string $directory): string
    {
        return 'hr-employees/'.$employee->tenant_id.'/'.$employee->id.'/'.$directory;
    }
}
