<?php

namespace App\Services\Payroll;

use App\Services\BusinessDataContext;
use App\Services\Hr\WorkCalendar;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PayrollReports
{
    public const TITLES = [
        'register' => 'Monthly payroll register', 'history' => 'Employee salary history', 'departments' => 'Department and branch summary',
        'components' => 'Salary component breakdown', 'payments' => 'Salary payment history', 'outstanding' => 'Outstanding salary',
        'financing' => 'Employee advance and loan balances', 'recoveries' => 'Recovery and repayment history',
        'statutory' => 'Statutory deductions and outstanding liabilities', 'employer' => 'Employer contributions',
        'settlements' => 'Statutory and deduction settlement', 'commissions' => 'Reviewed commissions', 'ledger' => 'Payroll-to-accounting reconciliation',
    ];

    public function __construct(private readonly PayrollAccess $access, private readonly PayrollCalculation $calculation) {}

    public function statements(BusinessDataContext $context, bool $active = false, ?int $employee = null): Builder
    {
        $rows = $employee ? $this->access->business($context, 'payroll_statements')->where('payroll_statements.employee_id', $employee)
            : $this->access->scoped($context, 'payroll_statements');
        $payments = $this->access->business($context, 'payroll_events')->whereIn('kind', PayrollSettlement::PAYMENTS)
            ->groupBy('statement_id')->selectRaw('statement_id, SUM(amount_minor) as paid_minor');
        $reversals = $this->access->business($context, 'payroll_events')->where('kind', 'accrual_reverse')->select('statement_id');
        $unpaid = $this->access->business($context, 'payroll_lines')->where('category', 'unpaid_leave')
            ->groupBy('statement_id')->selectRaw('statement_id, SUM(amount_minor) as unpaid_minor');

        return $rows->whereNotNull('payroll_statements.finalized_at')
            ->leftJoinSub($payments, 'paid', 'paid.statement_id', '=', 'payroll_statements.id')
            ->leftJoinSub($reversals, 'reversal', 'reversal.statement_id', '=', 'payroll_statements.id')
            ->leftJoinSub($unpaid, 'unpaid', 'unpaid.statement_id', '=', 'payroll_statements.id')
            ->leftJoin('tenant_branches as branch', 'branch.id', '=', 'payroll_statements.branch_id')
            ->when($active, fn ($query) => $query->whereNull('reversal.statement_id'))
            ->select('payroll_statements.*', 'branch.name as branch_name')
            ->selectRaw("CASE WHEN reversal.statement_id IS NOT NULL THEN 'reversed'
                WHEN payroll_statements.net_minor = 0 THEN 'no_payment_due'
                WHEN COALESCE(paid.paid_minor, 0) = payroll_statements.net_minor THEN 'paid'
                WHEN COALESCE(paid.paid_minor, 0) > 0 THEN 'part_paid' ELSE 'unpaid' END as payment_status,
                COALESCE(paid.paid_minor, 0) as paid_minor,
                CASE WHEN reversal.statement_id IS NULL THEN payroll_statements.net_minor - COALESCE(paid.paid_minor, 0) ELSE 0 END as outstanding_minor,
                payroll_statements.gross_minor + payroll_statements.employer_minor - COALESCE(unpaid.unpaid_minor, 0) as cost_minor");
    }

    public function financing(BusinessDataContext $context, ?int $employee = null): Builder
    {
        $rows = $employee ? $this->access->business($context, 'payroll_financing')->where('payroll_financing.employee_id', $employee)
            : $this->access->scoped($context, 'payroll_financing');
        $balances = $this->access->business($context, 'payroll_events')->whereIn('kind', EmployeeFinancing::MOVEMENTS)
            ->groupBy('financing_id')->selectRaw('financing_id, SUM(amount_minor) as balance_minor');

        return $rows->leftJoinSub($balances, 'balance', 'balance.financing_id', '=', 'payroll_financing.id')
            ->join('hr_employees as employee', 'employee.id', '=', 'payroll_financing.employee_id')
            ->join('tenant_branches as branch', 'branch.id', '=', 'payroll_financing.branch_id')
            ->select('payroll_financing.*', 'employee.name as employee_name', 'branch.name as branch_name')
            ->addSelect('employee.department_id')->selectRaw('COALESCE(balance.balance_minor, 0) as balance_minor');
    }

    public function events(BusinessDataContext $context, ?int $employee = null): Builder
    {
        $rows = $employee ? $this->access->business($context, 'payroll_events') : $this->access->scoped($context, 'payroll_events');

        return $rows->leftJoin('payroll_statements as statement', 'statement.id', '=', 'payroll_events.statement_id')
            ->leftJoin('payroll_financing as financing', 'financing.id', '=', 'payroll_events.financing_id')
            ->leftJoin('hr_employees as employee', 'employee.id', '=', 'financing.employee_id')
            ->join('tenant_branches as branch', 'branch.id', '=', 'payroll_events.branch_id')
            ->when($employee, fn ($query) => $query->where(fn ($own) => $own->where('statement.employee_id', $employee)->orWhere('financing.employee_id', $employee)))
            ->when(! $employee && $context->branch, fn ($query) => $query->where(fn ($scope) => $scope->whereNull('statement.id')
                ->orWhere(fn ($statement) => $statement->where('statement.cross_branch', false)->where('statement.branch_id', $context->branch->id))))
            ->select('payroll_events.*', 'branch.name as branch_name')
            ->selectRaw('COALESCE(statement.employee_id, financing.employee_id) as employee_id,
                COALESCE(statement.employee_name, employee.name) as employee_name, COALESCE(statement.department_id, employee.department_id) as department_id');
    }

    public function statutory(BusinessDataContext $context): Builder
    {
        $statements = $this->statements($context, active: true);
        $paid = $this->access->business($context, 'payroll_events')->whereIn('kind', PayrollSettlement::STAT_SETTLEMENTS)
            ->groupBy('line_id')->selectRaw('line_id, SUM(amount_minor) as paid_minor');

        return DB::query()->fromSub($statements, 'statement')
            ->join('payroll_lines as line', 'line.statement_id', '=', 'statement.id')
            ->leftJoinSub($paid, 'settled', 'settled.line_id', '=', 'line.id')
            ->whereIn('line.kind', ['deduction', 'employer'])
            ->whereNotIn('line.category', ['unpaid_leave', 'advance_recovery', 'loan_recovery'])
            ->select('statement.id as statement_id', 'statement.period', 'statement.employee_id', 'statement.employee_name',
                'statement.branch_id', 'statement.branch_name', 'statement.department_id', 'line.id', 'line.name',
                'line.category', 'line.kind', 'line.amount_minor', 'statement.payment_status')
            ->selectRaw('line.amount_minor - COALESCE(settled.paid_minor, 0) as balance_minor');
    }

    public function dashboard(BusinessDataContext $context): array
    {
        $period = WorkCalendar::local('today')->startOfMonth()->toDateString();
        $statements = DB::query()->fromSub($this->statements($context, active: true), 'statement');
        $monthly = (clone $statements)->where('period', $period)->selectRaw('COALESCE(SUM(gross_minor), 0) as gross,
            COALESCE(SUM(deductions_minor), 0) as deductions, COALESCE(SUM(net_minor), 0) as net, COALESCE(SUM(paid_minor), 0) as paid,
            COALESCE(SUM(employer_minor), 0) as employer, COALESCE(SUM(cost_minor), 0) as total_cost')->first();
        $runs = $this->access->scoped($context, 'payroll_runs');
        $status = (clone $runs)->where('period', $period)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $financing = DB::query()->fromSub($this->financing($context), 'financing')->selectRaw('kind, SUM(balance_minor) as amount')
            ->groupBy('kind')->pluck('amount', 'kind');
        $statutory = DB::query()->fromSub($this->statutory($context), 'liability')->whereIn('category', SalaryConfiguration::STATUTORY)->sum('balance_minor');

        return [
            'period' => $period, 'eligible' => $this->calculation->employees($context, $period)->count(), 'run_status' => $status,
            'pending_approval' => $runs->where('status', 'reviewed')->count(), 'monthly' => $monthly,
            'outstanding_salary' => (int) $statements->sum('outstanding_minor'),
            'advances' => (int) $financing->get('advance', 0), 'loans' => (int) $financing->get('loan', 0), 'statutory' => (int) $statutory,
        ];
    }

    public function report(BusinessDataContext $context, string $name, array $filters): array
    {
        $statementColumns = ['period' => 'Period', 'employee_code' => 'Code', 'employee_name' => 'Employee',
            'branch_name' => 'Branch', 'department' => 'Department', 'kind' => 'Statement type', 'gross_minor' => 'Gross',
            'deductions_minor' => 'Employee deductions', 'net_minor' => 'Net salary', 'employer_minor' => 'Employer contributions',
            'cost_minor' => 'Employer cost', 'paid_minor' => 'Paid', 'outstanding_minor' => 'Outstanding', 'payment_status' => 'Payment status'];
        $eventsColumns = ['event_on' => 'Date', 'employee_name' => 'Employee', 'branch_name' => 'Branch', 'kind' => 'Record',
            'reference' => 'Reference', 'method' => 'Recorded method', 'amount_minor' => 'Amount', 'actor_id' => 'Recorded by user ID'];
        $statements = $this->statements($context, active: $name === 'departments');
        $statementRows = $this->filtered(DB::query()->fromSub($statements, 'statement'), $filters, 'period', 'payment_status');
        if ($name === 'departments') {
            return [$statementRows->groupBy('period', 'branch_id', 'branch_name', 'department_id', 'department')
                ->select('period', 'branch_name', 'department')->selectRaw('COUNT(DISTINCT employee_id) as employees,
                    SUM(gross_minor) as gross_minor, SUM(deductions_minor) as deductions_minor, SUM(employer_minor) as employer_minor,
                    SUM(net_minor) as net_minor, SUM(cost_minor) as cost_minor')
                ->orderByDesc('period')->orderBy('branch_id')->orderBy('department_id'),
                ['period' => 'Period', 'branch_name' => 'Branch', 'department' => 'Department', 'employees' => 'Employees',
                    ...array_intersect_key($statementColumns, array_flip(['gross_minor', 'deductions_minor', 'employer_minor', 'net_minor', 'cost_minor']))]];
        }
        if (in_array($name, ['register', 'history', 'outstanding'], true)) {
            return [$statementRows->when($name === 'outstanding', fn ($query) => $query->where('outstanding_minor', '>', 0))->orderByDesc('period')->orderBy('id'), $statementColumns];
        }
        if ($name === 'financing') {
            return [$this->filtered(DB::query()->fromSub($this->financing($context), 'financing'), $filters, 'created_at', 'status')->orderByDesc('id'),
                ['employee_name' => 'Employee', 'branch_name' => 'Branch', 'kind' => 'Type', 'status' => 'Status', 'principal_minor' => 'Requested principal', 'balance_minor' => 'Outstanding']];
        }
        if ($name === 'statutory') {
            return [$this->filtered(DB::query()->fromSub($this->statutory($context), 'liability'), $filters, 'period', 'payment_status')
                ->whereIn('category', SalaryConfiguration::STATUTORY)->orderByDesc('period')->orderBy('id'),
                ['period' => 'Period', 'employee_name' => 'Employee', 'branch_name' => 'Branch', 'name' => 'Statutory component',
                    'kind' => 'Employee or employer', 'amount_minor' => 'Original liability', 'balance_minor' => 'Outstanding']];
        }
        if (in_array($name, ['components', 'employer'], true)) {
            $lines = DB::query()->fromSub($statementRows, 'statement')->join('payroll_lines as line', 'line.statement_id', '=', 'statement.id')
                ->when($name === 'employer', fn ($query) => $query->where('line.kind', 'employer'))
                ->select('statement.period', 'statement.employee_name', 'statement.branch_name', 'statement.payment_status', 'line.code', 'line.name', 'line.kind', 'line.amount_minor');

            return [$lines->orderByDesc('statement.period')->orderBy('line.id'), ['period' => 'Period', 'employee_name' => 'Employee', 'branch_name' => 'Branch',
                'code' => 'Code', 'name' => 'Component', 'kind' => 'Type', 'amount_minor' => 'Amount', 'payment_status' => 'Statement payment status']];
        }
        if ($name === 'commissions') {
            $rows = $this->access->scoped($context, 'payroll_commissions')->join('payroll_runs as run', 'run.id', '=', 'payroll_commissions.run_id')
                ->join('hr_employees as employee', 'employee.id', '=', 'payroll_commissions.employee_id')
                ->join('tenant_branches as branch', 'branch.id', '=', 'payroll_commissions.branch_id')
                ->select('payroll_commissions.*', 'run.period', 'run.status', 'employee.name as employee_name', 'employee.department_id', 'branch.name as branch_name');

            return [$this->filtered(DB::query()->fromSub($rows, 'commission'), $filters, 'period', 'status')->orderByDesc('id'),
                ['period' => 'Payroll period', 'employee_name' => 'Employee', 'branch_name' => 'Branch', 'invoice_id' => 'Invoice ID',
                    'status' => 'Run status', 'amount_minor' => 'Reviewed commission', 'approved_by' => 'Approver',
                    'created_at' => 'Approved at', 'reason' => 'Approval reason']];
        }
        $source = $this->events($context);
        if ($name === 'ledger') {
            $source->leftJoin('accounting_sources as source', function ($join): void {
                $join->on('source.tenant_id', '=', 'payroll_events.tenant_id')->on('source.source_id', '=', 'payroll_events.id')
                    ->where('source.source_type', PayrollLedger::SOURCE);
            })->addSelect('source.journal_id')->selectRaw("COALESCE(source.status, 'captured') as status");
            $eventsColumns += ['id' => 'Payroll source ID', 'status' => 'Ledger status', 'journal_id' => 'Journal ID'];
        } else {
            $kinds = match ($name) {
                'payments' => PayrollSettlement::PAYMENTS,
                'settlements' => PayrollSettlement::STAT_SETTLEMENTS,
                default => ['recovery', 'recovery_reverse', 'repayment', 'repayment_reverse'],
            };
            $source->whereIn('payroll_events.kind', $kinds)->addSelect('payroll_events.kind as status');
        }

        return [$this->filtered(DB::query()->fromSub($source, 'event'), $filters, 'event_on', 'status')->orderByDesc('event_on')->orderByDesc('id'), $eventsColumns];
    }

    private function filtered(Builder $query, array $filters, string $date, string $status): Builder
    {
        foreach (['employee_id', 'branch_id', 'department_id'] as $field) {
            $query->when($filters[$field] ?? null, fn ($rows, $id) => $rows->where($field, $id));
        }

        return $query->when($filters['from'] ?? null, fn ($rows, $from) => $rows->whereDate($date, '>=', $from))
            ->when($filters['to'] ?? null, fn ($rows, $to) => $rows->whereDate($date, '<=', $to))
            ->when($filters['status'] ?? null, fn ($rows, $state) => $rows->where($status, $state));
    }
}
