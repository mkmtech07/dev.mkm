<?php

namespace App\Http\Controllers\Admin\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingDocuments;
use App\Services\BusinessDataContext;
use App\Services\Hr\HrAccess;
use App\Services\Payroll\EmployeeFinancing;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollLedger;
use App\Services\Payroll\PayrollReports;
use App\Services\Payroll\PayrollSettlement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class SettlementController extends Controller
{
    public function __construct(
        private readonly PayrollAccess $access,
        private readonly PayrollSettlement $settlement,
        private readonly EmployeeFinancing $financing,
        private readonly PayrollReports $reports,
        private readonly HrAccess $hr,
        private readonly BillingDocuments $pdf,
    ) {}

    public function obligations(Request $request, Tenant $tenant, string $section = 'payments'): Response
    {
        $context = $this->access->context($request, $section === 'payslips' ? 'operate' : 'historical');
        $scope = $context->branch?->id ?? 0;
        $enabled = $this->access->allows($context, 'operate');
        $statements = $this->reports->statements($context, active: ! $enabled)
            ->when(! $enabled && $section === 'payments', function ($query) use ($context): void {
                $query->where(fn ($open) => $open->whereRaw('payroll_statements.net_minor > COALESCE(paid.paid_minor, 0)')
                    ->orWhereIn('payroll_statements.id', $this->reports->statutory($context)->whereRaw('line.amount_minor > COALESCE(settled.paid_minor, 0)')->select('statement.id'))
                    ->orWhereIn('payroll_statements.id', $this->access->business($context, 'payroll_events')->whereIn('kind',
                        [...PayrollSettlement::PAYMENTS, ...PayrollSettlement::STAT_SETTLEMENTS])->select('statement_id')));
            })->latest('payroll_statements.period')->latest('payroll_statements.id')->paginate(25);
        $statements->through(fn ($row) => (object) array_intersect_key((array) $row, array_flip([
            'id', 'period', 'employee_code', 'employee_name', 'branch_name', 'kind', 'net_minor', 'paid_minor', 'outstanding_minor', 'payment_status',
        ])));

        return $this->page($request, 'obligations', compact('tenant', 'scope', 'section', 'enabled', 'statements'));
    }

    public function statement(Request $request, Tenant $tenant, int $statement): Response
    {
        $context = $this->access->context($request, 'operate');

        return $this->statementPage($request, $tenant, $context, $this->settlement->statement($context, $statement, finalized: false), false, false);
    }

    public function obligation(Request $request, Tenant $tenant, int $statement): Response
    {
        $context = $this->access->context($request, 'historical');

        return $this->statementPage($request, $tenant, $context, $this->settlement->statement($context, $statement), false, true);
    }

    public function personal(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'personal');
        $employee = $this->hr->linkedEmployee($context);
        $scope = $context->branch?->id ?? 0;
        $statements = $this->reports->statements($context, employee: $employee->id)->latest('payroll_statements.period')->latest('payroll_statements.id')
            ->paginate(20, ['*'], 'statements');
        $financing = $this->reports->financing($context, $employee->id)->latest('payroll_financing.id')->paginate(20, ['*'], 'financing');
        $events = $this->reports->events($context, $employee->id)->whereIn('payroll_events.kind', [
            ...PayrollSettlement::PAYMENTS, ...EmployeeFinancing::MOVEMENTS,
        ])->latest('payroll_events.event_on')->latest('payroll_events.id')->paginate(20, ['payroll_events.id', 'payroll_events.event_on',
            'payroll_events.kind', 'payroll_events.amount_minor', 'payroll_events.method', 'payroll_events.reference'], 'events');

        return $this->page($request, 'personal', compact('tenant', 'scope', 'statements', 'financing', 'events'), json: false);
    }

    public function personalStatement(Request $request, Tenant $tenant, int $statement): Response
    {
        $context = $this->access->context($request, 'personal');
        $employee = $this->hr->linkedEmployee($context);

        return $this->statementPage($request, $tenant, $context, $this->settlement->statement($context, $statement, $employee->id), true, false);
    }

    public function download(Request $request, Tenant $tenant, int $statement): Response
    {
        $personal = $request->routeIs('admin.business.payroll.me.download');
        $context = $this->access->context($request, $personal ? 'personal' : 'operate');
        $employee = $personal ? $this->hr->linkedEmployee($context)->id : null;
        $record = $this->settlement->statement($context, $statement, $employee);
        $lines = $this->settlement->lines($context, $statement)->get();
        $inputs = json_decode($record->inputs, true, flags: JSON_THROW_ON_ERROR);
        $reversed = $this->settlement->reversed($context, $statement);
        $outstanding = $this->settlement->outstanding($context, $record);
        $payments = $this->access->business($context, 'payroll_events')->where('statement_id', $statement)
            ->whereIn('kind', PayrollSettlement::PAYMENTS)->orderBy('event_on')->orderBy('id')->get();

        return $this->pdf->renderHtml(view('admin.business.payroll.pdf', compact('record', 'lines', 'inputs', 'reversed', 'outstanding', 'payments'))->render(), 'pdf', 'payslip-'.$statement);
    }

    public function payment(Request $request, Tenant $tenant, int $statement, ?int $line = null): Response
    {
        $id = $this->access->write($request, 'historical',
            fn (BusinessDataContext $context) => $this->settlement->payment($context, $statement, $this->money($request), $line));

        return $this->result($request, $id);
    }

    public function reverseEvent(Request $request, Tenant $tenant, int $event): Response
    {
        $id = $this->access->write($request, 'correct',
            fn (BusinessDataContext $context) => $this->settlement->reverseMoney($context, $event, $this->correction($request)));

        return $this->result($request, $id);
    }

    public function reverseStatement(Request $request, Tenant $tenant, int $statement): Response
    {
        $id = $this->access->write($request, 'correct',
            fn (BusinessDataContext $context) => $this->settlement->reverseAccrual($context, $statement, $this->correction($request)));

        return $this->result($request, $id);
    }

    public function supplement(Request $request, Tenant $tenant, int $statement): Response
    {
        $id = $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $statement) {
            $lines = $request->input('lines');
            if (is_array($lines)) {
                $request->merge(['lines' => array_values(array_filter($lines, fn ($line) => ! is_array($line)
                    || filled($line['component_id'] ?? null) || filled($line['amount_minor'] ?? null)))]);
            }

            return $this->settlement->proposeSupplement($context, $statement, $request->validate([
                'event_on' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:500',
                'lines' => 'required|array|min:1|max:64', 'lines.*' => 'required|array:component_id,basis,amount_minor',
                'lines.*.component_id' => 'required|integer|distinct|min:1', 'lines.*.basis' => 'required|string|max:250',
                'lines.*.amount_minor' => 'required|integer|min:0|max:10000000000',
            ]));
        });

        return $request->expectsJson() ? $this->result($request, $id)
            : to_route('admin.business.payroll.statement', [$tenant, $id])->with('success', 'Supplement submitted for approval.');
    }

    public function decideSupplement(Request $request, Tenant $tenant, int $statement, string $decision): Response
    {
        $this->access->write($request, 'approve', fn (BusinessDataContext $context) => $this->settlement->decideSupplement(
            $context, $statement, $decision === 'approve', $request->validate(['reason' => 'required|string|max:500'])['reason'],
        ));

        return $this->result($request, $statement);
    }

    public function financing(Request $request, Tenant $tenant, ?int $record = null): Response
    {
        $context = $this->access->context($request, 'historical');
        $scope = $context->branch?->id ?? 0;
        $enabled = $this->access->allows($context, 'operate');
        $canApprove = $this->access->allows($context, 'approve');
        $canCorrect = $this->access->allows($context, 'correct');
        $rows = $this->reports->financing($context)->when(! $enabled, fn ($query) => $query->whereIn('payroll_financing.status', ['disbursed', 'cancelled'])
            ->whereIn('payroll_financing.id', $this->access->business($context, 'payroll_events')->where('kind', 'disbursement')->select('financing_id')));
        if ($record) {
            $entry = $rows->where('payroll_financing.id', $record)->first() ?? abort(404);
            $installments = $this->access->business($context, 'payroll_installments')->where('financing_id', $record)->orderBy('period')->get();
            $events = $this->reports->events($context)->where('financing_id', $record)->latest('event_on')->latest('id')->paginate(25);

            return $this->page($request, 'financing-detail', compact('tenant', 'scope', 'entry', 'enabled', 'canApprove', 'canCorrect', 'installments', 'events'));
        }
        $rows = $rows->latest('payroll_financing.id')->paginate(25);
        $employees = $enabled ? $this->access->scoped($context, 'hr_employees')->where('status', 'active')->orderBy('name')->get(['id', 'code', 'name']) : collect();

        return $this->page($request, 'financing', compact('tenant', 'scope', 'enabled', 'rows', 'employees'));
    }

    public function requestFinancing(Request $request, Tenant $tenant): Response
    {
        $personal = $request->routeIs('admin.business.payroll.me.request');
        $id = $this->access->write($request, $personal ? 'personal' : 'operate', function (BusinessDataContext $context) use ($request, $personal) {
            $data = $request->validate([
                'kind' => 'required|in:advance,loan', 'principal_minor' => 'required|integer|min:1|max:10000000000',
                'installment_count' => 'required|integer|min:1|max:60', 'first_period' => 'required|date_format:Y-m', 'reason' => 'required|string|max:500',
                ...($personal ? [] : ['employee_id' => 'required|integer|min:1']),
            ]);
            $data['first_period'] .= '-01';

            return $this->financing->request($context, $data, $personal ? $this->hr->linkedEmployee($context)->id : null);
        });

        return $this->result($request, $id, 201);
    }

    public function financingDecision(Request $request, Tenant $tenant, int $record, string $decision): Response
    {
        $this->access->write($request, 'approve', function (BusinessDataContext $context) use ($request, $record, $decision): void {
            $this->settlement->assertNotOwn($context, [$this->financing->record($context, $record)->employee_id]);
            $this->financing->decision($context, $record, $decision, $request->validate(['reason' => 'required|string|max:500'])['reason']);
        });

        return $this->result($request, $record);
    }

    public function financingMoney(Request $request, Tenant $tenant, int $record, string $kind): Response
    {
        $id = $this->access->write($request, $kind === 'disbursement' ? 'operate' : 'historical', function (BusinessDataContext $context) use ($request, $record, $kind) {
            $this->settlement->assertNotOwn($context, [$this->financing->record($context, $record)->employee_id]);

            return $this->financing->money($context, $record, $kind, $this->money($request, $kind !== 'disbursement'));
        });

        return $this->result($request, $id);
    }

    private function statementPage(Request $request, Tenant $tenant, BusinessDataContext $context, object $record, bool $personal, bool $obligation): Response
    {
        $enabled = $this->access->allows($context, 'operate');
        $restricted = $obligation && ! $enabled;
        $scope = $context->branch?->id ?? 0;
        $reversed = $this->settlement->reversed($context, $record->id);
        $lines = $restricted ? collect() : $this->settlement->lines($context, $record->id)->get($personal
            ? ['code', 'name', 'kind', 'amount_minor'] : ['*']);
        $inputs = $restricted ? [] : json_decode($record->inputs, true, flags: JSON_THROW_ON_ERROR);
        $payments = $this->access->business($context, 'payroll_events')->where('statement_id', $record->id)
            ->whereIn('kind', $personal ? PayrollSettlement::PAYMENTS : [...PayrollSettlement::PAYMENTS, ...PayrollSettlement::STAT_SETTLEMENTS, 'accrual_reverse'])
            ->orderBy('event_on')->orderBy('id')->paginate(25, ['id', 'kind', 'method', 'reference', 'event_on', 'amount_minor', 'reverses_id', 'actor_id', 'account_id']);
        $outstanding = $this->settlement->outstanding($context, $record);
        $liabilities = ! $personal && $record->finalized_at ? $this->reports->statutory($context)->where('statement.id', $record->id)->get() : collect();
        $canCorrect = ! $personal && $this->access->allows($context, 'correct');
        $canManage = ! $personal && $this->access->allows($context, 'manage');
        $components = $canManage && $record->finalized_at ? $this->access->business($context, 'payroll_components')
            ->where('active', true)->whereNotIn('category', ['commission', 'overtime'])->orderBy('name')->get(['id', 'name']) : collect();
        $supplement = $record->kind === 'supplement' && ! $record->finalized_at;
        $rejected = $supplement && $this->access->business($context, 'payroll_audit')->where('subject', 'statement')
            ->where('subject_id', $record->id)->where('action', 'supplement_rejected')->exists();
        if ($restricted || $personal) {
            unset($record->inputs);
        }
        if ($restricted) {
            unset($record->gross_minor, $record->deductions_minor, $record->employer_minor);
        }

        return $this->page($request, 'statement', compact('tenant', 'record', 'scope', 'reversed', 'lines', 'inputs', 'payments', 'outstanding', 'liabilities',
            'personal', 'restricted', 'canCorrect', 'canManage', 'components', 'supplement', 'rejected'), json: ! $personal);
    }

    private function money(Request $request, bool $amount = true): array
    {
        return $request->validate([
            'event_on' => 'required|date_format:Y-m-d', 'reference' => 'required|string|max:96',
            'method' => ['required', Rule::in(array_keys(PayrollLedger::METHODS))], 'account_id' => 'nullable|integer|min:1',
            'reason' => 'nullable|string|max:500', ...($amount ? ['amount_minor' => 'required|integer|min:1|max:10000000000'] : []),
        ]);
    }

    private function correction(Request $request): array
    {
        return $request->validate(['event_on' => 'required|date_format:Y-m-d', 'reference' => 'required|string|max:96', 'reason' => 'required|string|max:500']);
    }

    private function result(Request $request, int $id, int $status = 200): Response
    {
        return $request->expectsJson() ? response()->json(['id' => $id], $status) : back()->with('success', 'Payroll record updated.');
    }

    private function page(Request $request, string $view, array $data, bool $json = true): Response
    {
        return ($json && $request->expectsJson() ? response()->json($data) : response()->view('admin.business.payroll.'.$view, $data))
            ->header('Cache-Control', 'private, no-store');
    }
}
