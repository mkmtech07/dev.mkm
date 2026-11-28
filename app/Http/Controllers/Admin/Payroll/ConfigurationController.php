<?php

namespace App\Http\Controllers\Admin\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\SalaryConfiguration;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ConfigurationController extends Controller
{
    public const PAGES = [
        'components' => 'Salary Components', 'structures' => 'Salary Structures', 'salaries' => 'Employee Salaries',
        'statutory' => 'Statutory Settings', 'settings' => 'Payroll Settings',
    ];

    public function __construct(private readonly PayrollAccess $access, private readonly SalaryConfiguration $salary) {}

    public function show(Request $request, Tenant $tenant, string $section): Response
    {
        $context = $this->access->context($request, 'manage');
        $data = ['tenant' => $tenant, 'scope' => $context->branch?->id ?? 0, 'section' => $section, 'title' => self::PAGES[$section]];
        $components = $this->access->business($context, 'payroll_components')->orderBy('position')->orderBy('id');
        $structures = $this->access->business($context, 'payroll_structures')->latest('effective_on')->orderBy('id');
        $employees = $this->access->scoped($context, 'hr_employees')->orderBy('name')->orderBy('id');
        $data += match ($section) {
            'settings' => ['settings' => $this->salary->settings($context)],
            'components' => ['page' => $components->paginate(25), 'categories' => SalaryConfiguration::CATEGORIES],
            'structures' => ['page' => $page = $structures->paginate(25), 'components' => $components->where('active', true)->get(),
                'lines' => $this->access->business($context, 'payroll_structure_lines')->whereIn('structure_id', $page->pluck('id'))
                    ->join('payroll_components as component', 'component.id', '=', 'payroll_structure_lines.component_id')
                    ->get(['structure_id', 'component.name', 'basis', 'value'])->groupBy('structure_id')],
            'salaries' => ['employees' => (clone $employees)->get(['id', 'code', 'name']), 'structures' => $structures->where('active', true)->get(),
                'page' => $this->employeeHistory($context, 'payroll_assignments', $employees)
                    ->join('payroll_structures as template', 'template.id', '=', 'payroll_assignments.structure_id')->addSelect('template.name as subject')->paginate(25)],
            'statutory' => ['employees' => (clone $employees)->get(['id', 'code', 'name']),
                'components' => $components->whereIn('category', SalaryConfiguration::STATUTORY)->where('active', true)->get(),
                'page' => $this->employeeHistory($context, 'payroll_statutory_rules', $employees)
                    ->join('payroll_components as component', 'component.id', '=', 'payroll_statutory_rules.component_id')->addSelect('component.name as subject')->paginate(25)],
        };

        return response()->view('admin.business.payroll.configuration', $data)->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, Tenant $tenant, string $section, ?int $id = null): Response
    {
        $result = $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $section, $id) {
            abort_if($id && ! in_array($section, ['components', 'structures'], true), 404);

            return match ($section) {
                'settings' => $this->salary->saveSettings($context, $request->validate([
                    'proration' => 'required|in:calendar,working', 'separate_approval' => 'required|boolean', 'allow_upi' => 'required|boolean',
                ])),
                'components' => $this->salary->component($context, $request->validate([
                    'name' => 'required|string|max:100', 'code' => 'required|alpha_dash:ascii|max:24',
                    'category' => ['required', Rule::in(array_keys(SalaryConfiguration::CATEGORIES))],
                    'active' => 'required|boolean', 'position' => 'required|integer|min:0|max:65535',
                    'effective_on' => 'nullable|date_format:Y-m-d',
                ]), $id),
                'structures' => $id
                    ? $this->salary->structureState($context, $id, $request->validate(['active' => 'required|boolean'])['active'])
                    : $this->salary->structure($context, $this->structureInput($request)),
                'salaries' => $this->salary->assign($context, $request->validate([
                    'employee_id' => 'required|integer|min:1', 'structure_id' => 'required|integer|min:1',
                    'effective_on' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:500',
                ])),
                'statutory' => $this->salary->statutoryRule($context, $request->validate([
                    'employee_id' => 'required|integer|min:1', 'component_id' => 'required|integer|min:1',
                    'effective_on' => 'required|date_format:Y-m-d', 'eligible' => 'required|boolean', 'basis' => 'required|string|max:250',
                ])),
            };
        });

        return $request->expectsJson() ? response()->json(['id' => $result]) : back()->with('success', 'Payroll configuration saved.');
    }

    private function employeeHistory(BusinessDataContext $context, string $table, $employees)
    {
        return $this->access->business($context, $table)->whereIn('employee_id', $employees->reorder()->select('hr_employees.id'))
            ->join('hr_employees as employee', 'employee.id', '=', $table.'.employee_id')
            ->select($table.'.*', 'employee.name as employee_name')->orderByDesc($table.'.effective_on')->orderByDesc($table.'.id');
    }

    private function structureInput(Request $request): array
    {
        $this->cleanLines($request);

        return $request->validate([
            'name' => 'required|string|max:100', 'effective_on' => 'required|date_format:Y-m-d',
            'lines' => 'required|array|min:1|max:64', 'lines.*' => 'required|array:component_id,basis,value',
            'lines.*.component_id' => 'required|integer|distinct|min:1', 'lines.*.basis' => 'required|in:fixed,basic,gross,hourly',
            'lines.*.value' => 'required|integer|min:0|max:10000000000',
        ]);
    }

    private function cleanLines(Request $request): void
    {
        $lines = $request->input('lines');
        if (is_array($lines)) {
            $request->merge(['lines' => array_values(array_filter($lines, fn ($line) => ! is_array($line) || filled($line['component_id'] ?? null)
                || filled($line['value'] ?? null)))]);
        }
    }
}
