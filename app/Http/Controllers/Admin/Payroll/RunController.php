<?php

namespace App\Http\Controllers\Admin\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\Payroll\CommissionReview;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollCalculation;
use App\Services\Payroll\PayrollRuns;
use App\Services\Payroll\PayrollSettlement;
use App\Services\Payroll\SalaryConfiguration;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RunController extends Controller
{
    public function __construct(
        private readonly PayrollAccess $access,
        private readonly PayrollRuns $runs,
        private readonly PayrollCalculation $calculation,
        private readonly PayrollSettlement $settlement,
        private readonly CommissionReview $commissions,
    ) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'operate');
        $runs = $this->access->scoped($context, 'payroll_runs')->latest('period')->latest('id')->paginate(25);

        return $this->page($request, 'runs', ['tenant' => $tenant, 'runs' => $runs, 'scope' => $context->branch?->id ?? 0]);
    }

    public function show(Request $request, Tenant $tenant, int $run): Response
    {
        $context = $this->access->context($request, 'operate');
        $record = $this->runs->record($context, $run);
        $scope = $context->branch?->id ?? 0;
        $writable = $scope === $record->scope_id && $record->status !== 'finalized';
        $statements = $this->access->scoped($context, 'payroll_statements')->where('run_id', $run)->orderBy('id')->paginate(25, [
            'id', 'employee_id', 'employee_code', 'employee_name', 'kind', 'gross_minor', 'deductions_minor', 'employer_minor', 'net_minor', 'finalized_at',
        ]);
        $employees = $writable ? $this->calculation->employees($context, $record->period)->get(['id', 'code', 'name']) : collect();
        $components = $this->access->business($context, 'payroll_components')->where('active', true)
            ->whereIn('category', [...SalaryConfiguration::STATUTORY, ...SalaryConfiguration::REVIEWED])->orderBy('name')->get(['id', 'name']);
        $inputs = $this->access->business($context, 'payroll_inputs')->where('run_id', $run)->join('hr_employees as employee', 'employee.id', '=', 'employee_id')
            ->join('payroll_components as component', 'component.id', '=', 'component_id')->orderBy('payroll_inputs.id')
            ->get(['payroll_inputs.*', 'employee.name as employee_name', 'component.name as component_name']);
        $warnings = json_decode($record->warnings ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $canApprove = $this->access->allows($context, 'approve');
        $financing = $writable ? $this->access->scoped($context, 'payroll_financing')->where('payroll_financing.status', 'disbursed')
            ->whereIn('payroll_financing.employee_id', $employees->pluck('id'))->join('hr_employees as employee', 'employee.id', '=', 'payroll_financing.employee_id')
            ->orderBy('payroll_financing.id')->get(['payroll_financing.id', 'payroll_financing.kind', 'employee.name']) : collect();

        return $this->page($request, 'run', compact('tenant', 'record', 'scope', 'writable', 'statements', 'employees', 'components', 'inputs', 'warnings', 'canApprove', 'financing'));
    }

    private function page(Request $request, string $view, array $data): Response
    {
        $response = $request->expectsJson() ? response()->json($data) : response()->view('admin.business.payroll.'.$view, $data);

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, Tenant $tenant): Response
    {
        $id = $this->access->write($request, 'operate', function (BusinessDataContext $context) use ($request): int {
            $period = $request->validate(['period' => 'required|date_format:Y-m'])['period'].'-01';

            return $this->runs->create($context, $period, $this->selection($request));
        });

        return $this->result($request, $tenant, $id, 201);
    }

    public function changeSelection(Request $request, Tenant $tenant, int $run): Response
    {
        $this->access->write($request, 'operate', fn ($context) => $this->runs->selection($context, $run, $this->selection($request)));

        return $this->result($request, $tenant, $run);
    }

    public function transition(Request $request, Tenant $tenant, int $run, string $action): Response
    {
        $ability = in_array($action, ['approve', 'finalize'], true) ? 'approve' : 'operate';
        $this->access->write($request, $ability, fn (BusinessDataContext $context) => $this->runs->transition($context, $run, $action));

        return $this->result($request, $tenant, $run);
    }

    public function input(Request $request, Tenant $tenant, int $run): Response
    {
        $this->access->write($request, 'operate', fn ($context) => $this->runs->input($context, $run, $request->validate([
            'employee_id' => 'required|integer|min:1', 'component_id' => 'required|integer|min:1',
            'amount_minor' => 'required|integer|min:0|max:10000000000', 'basis' => 'required|string|max:250', 'reason' => 'required|string|max:500',
        ])));

        return $this->result($request, $tenant, $run);
    }

    public function removeInput(Request $request, Tenant $tenant, int $run, int $input): Response
    {
        $this->access->write($request, 'operate', fn ($context) => $this->runs->removeInput($context, $run, $input));

        return $this->result($request, $tenant, $run);
    }

    public function reviewRecovery(Request $request, Tenant $tenant, int $run): Response
    {
        $this->access->write($request, 'operate', fn ($context) => $this->runs->reviewRecovery($context, $run, $request->validate([
            'financing_id' => 'required|integer|min:1', 'amount_minor' => 'required|integer|min:0|max:10000000000', 'reason' => 'required|string|max:500',
        ])));

        return $this->result($request, $tenant, $run);
    }

    public function commissions(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'manage');
        $sources = $this->commissions->candidates($context)->orderByDesc('sales_invoices.id')->paginate(25);
        $scope = $context->branch?->id ?? 0;
        $runs = $this->access->scoped($context, 'payroll_runs')->where('scope_id', $scope)->where('status', '!=', 'finalized')->latest('period')->get();
        $claims = $this->access->scoped($context, 'payroll_commissions')->whereIn('run_id', $runs->pluck('id'))->latest('id')->paginate(25, ['*'], 'claims');
        $creditNotes = $this->access->business($context, 'sales_credit_notes')->whereIn('invoice_id', $sources->pluck('invoice_id'))
            ->orderBy('credit_date')->orderBy('id')->get(['invoice_id', 'number', 'credit_date', 'taxable_minor'])->groupBy('invoice_id');

        return $this->page($request, 'commissions', compact('tenant', 'sources', 'scope', 'runs', 'claims', 'creditNotes'));
    }

    public function commissionDecision(Request $request, Tenant $tenant, int $run, ?int $claim = null): Response
    {
        $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $run, $claim): void {
            $record = $this->runs->record($context, $run, true);
            if ($claim) {
                $this->commissions->withdraw($context, $record, $claim, $request->validate(['reason' => 'required|string|max:500'])['reason']);
            } else {
                $this->commissions->approve($context, $record, $request->validate([
                    'invoice_id' => 'required|integer|min:1', 'amount_minor' => 'required|integer|min:1|max:10000000000', 'reason' => 'required|string|max:500',
                ]));
            }
        });

        return $request->expectsJson() ? response()->json(['run_id' => $run]) : back()->with('success', 'Commission review recorded.');
    }

    private function selection(Request $request): array
    {
        return array_map('intval', $request->validate(['employee_ids' => 'nullable|array|max:1000', 'employee_ids.*' => 'integer|distinct|min:1'])['employee_ids'] ?? []);
    }

    private function result(Request $request, Tenant $tenant, int $id, int $status = 200): Response
    {
        return $request->expectsJson() ? response()->json(['id' => $id], $status)
            : to_route('admin.business.payroll.run', [$tenant, $id])->with('success', 'Payroll run updated.');
    }
}
