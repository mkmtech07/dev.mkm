<?php

namespace App\Services\Payroll;

use App\Services\BusinessDataContext;
use App\Services\Hr\HrAccess;
use App\Services\Hr\WorkCalendar;
use stdClass;

class EmployeeFinancing
{
    public const MOVEMENTS = ['disbursement', 'repayment', 'recovery', 'repayment_reverse', 'recovery_reverse', 'disbursement_reverse'];

    public function __construct(
        private readonly PayrollAccess $access,
        private readonly HrAccess $hr,
        private readonly PayrollLedger $ledger,
    ) {}

    public function request(BusinessDataContext $context, array $data, ?int $personalEmployee = null): int
    {
        $employee = $this->hr->employee($context, $personalEmployee ?? $data['employee_id']);
        $this->ledger->require($employee->status === 'active', 'employee_id', 'Choose an active employee.');
        $id = $this->access->insert($context, 'payroll_financing', [
            ...$data, 'employee_id' => $employee->id, 'branch_id' => $employee->branch_id, 'status' => 'requested',
            'requested_by' => $context->membership->user_id,
        ]);
        $this->access->audit($context, 'financing', $id, 'requested');

        return $id;
    }

    public function decision(BusinessDataContext $context, int $id, string $decision, string $reason): void
    {
        $row = $this->record($context, $id);
        $valid = $row->status === 'requested' || ($row->status === 'approved' && $decision === 'cancelled');
        $this->ledger->require($valid, 'decision', 'This request is no longer open for the selected decision.');
        $this->ledger->require($decision === 'cancelled' || $row->requested_by !== $context->membership->user_id,
            'decision', 'A different operator must approve or reject this request.');
        $this->access->scoped($context, 'payroll_financing')->where('id', $id)->update(['status' => $decision, 'updated_at' => now()]);
        $this->access->audit($context, 'financing', $id, $decision, ['reason' => $reason]);
    }

    public function money(BusinessDataContext $context, int $id, string $kind, array $data): int
    {
        $row = $this->record($context, $id);
        $principal = (int) $row->principal_minor;
        $amount = $kind === 'disbursement' ? $principal : -(int) $data['amount_minor'];
        if ($kind === 'disbursement') {
            $this->ledger->require($row->status === 'approved' && $row->first_period >= substr($data['event_on'], 0, 7).'-01'
                && $principal >= $row->installment_count, 'financing', 'Use an approved request with a valid future installment schedule.');
        } else {
            $issued = $this->access->business($context, 'payroll_events')->where('financing_id', $id)->where('kind', 'disbursement')->value('event_on');
            $this->ledger->require($row->status === 'disbursed' && $issued && $data['event_on'] >= $issued
                && -$amount <= $this->balance($context, $id), 'amount_minor', 'Repayment must fall after disbursement and within outstanding principal.');
        }
        $liquidity = $this->ledger->liquidity($context, $row->branch_id, $data['method'], $data['account_id'] ?? null);
        $event = $this->ledger->event($context, [
            ...$data, 'branch_id' => $row->branch_id, 'financing_id' => $id, 'kind' => $kind,
            'amount_minor' => $amount, 'account_id' => is_int($liquidity) ? $liquidity : null,
        ], [PayrollLedger::receivable($row->kind) => $amount, $liquidity => -$amount]);
        if ($kind === 'disbursement') {
            $this->access->scoped($context, 'payroll_financing')->where('id', $id)->update(['status' => 'disbursed', 'updated_at' => now()]);
            $part = intdiv($principal, $row->installment_count);
            $remainder = $principal % $row->installment_count;
            for ($index = 0; $index < $row->installment_count; $index++) {
                $this->access->insert($context, 'payroll_installments', [
                    'financing_id' => $id, 'period' => WorkCalendar::local($row->first_period)->addMonths($index)->toDateString(),
                    'amount_minor' => $part + ($index < $remainder ? 1 : 0),
                ]);
            }
        }

        return $event;
    }

    public function record(BusinessDataContext $context, int $id): stdClass
    {
        return $this->access->scoped($context, 'payroll_financing')->find($id) ?? abort(404);
    }

    public function balance(BusinessDataContext $context, int $id): int
    {
        return $this->ledger->balance($context, 'financing_id', $id, self::MOVEMENTS);
    }

    public function due(BusinessDataContext $context, int $employee, string $period): array
    {
        $rows = $this->access->business($context, 'payroll_financing')->where('employee_id', $employee)->where('status', 'disbursed')->orderBy('id')->get();
        $due = [];
        foreach ($rows as $row) {
            $events = $this->access->business($context, 'payroll_events')->where('financing_id', $row->id);
            $disbursed = (clone $events)->where('kind', 'disbursement')->value('event_on');
            if (! $disbursed || $disbursed > WorkCalendar::local($period)->endOfMonth()->toDateString()) {
                continue;
            }
            $scheduled = (int) $this->access->business($context, 'payroll_installments')->where('financing_id', $row->id)
                ->where('period', '<=', $period)->sum('amount_minor');
            $collected = -(int) (clone $events)->whereIn('kind', ['recovery', 'repayment', 'recovery_reverse', 'repayment_reverse'])->sum('amount_minor');
            $outstanding = $this->balance($context, $row->id);
            $amount = min($outstanding, max(0, $scheduled - $collected));
            if ($amount > 0) {
                $due[] = ['id' => $row->id, 'kind' => $row->kind, 'amount' => $amount, 'outstanding' => $outstanding, 'branch_id' => $row->branch_id];
            }
        }

        return $due;
    }
}
