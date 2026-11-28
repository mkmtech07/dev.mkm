<?php

namespace App\Services\Payroll;

use App\Services\BusinessDataContext;
use App\Services\Hr\WorkCalendar;
use Illuminate\Support\Facades\DB;
use stdClass;

class PayrollRuns
{
    public function __construct(
        private readonly PayrollAccess $access,
        private readonly PayrollCalculation $calculation,
        private readonly SalaryConfiguration $settings,
        private readonly PayrollLedger $ledger,
        private readonly PayrollSettlement $settlement,
        private readonly CommissionReview $commissions,
        private readonly EmployeeFinancing $financing,
    ) {}

    public function create(BusinessDataContext $context, string $period, array $selection): int
    {
        $runs = $this->access->scoped($context, 'payroll_runs')->where('scope_id', $context->branch?->id ?? 0)->where('period', $period);
        $this->ledger->require(! $runs->where('status', '!=', 'finalized')->exists(), 'period', 'An open run already exists for this month and scope.');
        $id = $this->access->insert($context, 'payroll_runs', [
            'branch_id' => $context->branch?->id, 'scope_id' => $context->branch?->id ?? 0, 'period' => $period, 'status' => 'draft',
            'employee_selection' => $selection ? json_encode(array_values($selection), JSON_THROW_ON_ERROR) : null,
        ]);
        $this->access->audit($context, 'run', $id, 'created');

        return $id;
    }

    public function record(BusinessDataContext $context, int $id, bool $exact = false): stdClass
    {
        return $this->access->scoped($context, 'payroll_runs')->when($exact, fn ($query) => $query->where('scope_id', $context->branch?->id ?? 0))
            ->find($id) ?? abort(404);
    }

    public function selection(BusinessDataContext $context, int $id, array $selection): void
    {
        $run = $this->record($context, $id, true);
        $this->editable($run);
        $this->access->business($context, 'payroll_runs')->where('id', $id)->update([
            'employee_selection' => $selection ? json_encode(array_values($selection), JSON_THROW_ON_ERROR) : null,
            'status' => 'draft', 'updated_at' => now(),
        ]);
        $this->access->audit($context, 'run', $id, 'selection', ['employee_ids' => $selection]);
    }

    public function input(BusinessDataContext $context, int $runId, array $data): void
    {
        $run = $this->record($context, $runId, true);
        $this->editable($run);
        $this->calculation->employees($context, $run->period)->findOrFail($data['employee_id']);
        $this->access->business($context, 'payroll_components')->where('active', true)
            ->whereIn('category', [...SalaryConfiguration::STATUTORY, ...SalaryConfiguration::REVIEWED])->find($data['component_id']) ?? abort(404);
        $key = ['run_id' => $runId, 'employee_id' => $data['employee_id'], 'component_id' => $data['component_id']];
        $rows = $this->access->business($context, 'payroll_inputs')->where($key);
        $previous = (clone $rows)->first();
        $values = [...$data, ...$key, 'reviewed_by' => $context->membership->user_id];
        if ($previous) {
            $rows->update([...$values, 'updated_at' => now()]);
        } else {
            $this->access->insert($context, 'payroll_inputs', $values);
        }
        $this->access->audit($context, 'run', $runId, 'input_reviewed', ['previous' => $previous, 'input' => $values]);
    }

    public function removeInput(BusinessDataContext $context, int $runId, int $input): void
    {
        $run = $this->record($context, $runId, true);
        $this->editable($run);
        $rows = $this->access->business($context, 'payroll_inputs')->where('run_id', $runId)->where('id', $input);
        $previous = (clone $rows)->first() ?? abort(404);
        $rows->delete();
        $this->access->audit($context, 'run', $runId, 'input_removed', ['previous' => $previous]);
    }

    public function reviewRecovery(BusinessDataContext $context, int $runId, array $data): void
    {
        $run = $this->record($context, $runId, true);
        $this->editable($run);
        $financing = $this->financing->record($context, $data['financing_id']);
        $this->calculation->employees($context, $run->period)->findOrFail($financing->employee_id);
        $due = collect($this->financing->due($context, $financing->employee_id, $run->period))->firstWhere('id', $financing->id);
        $this->ledger->require($data['amount_minor'] <= ($due['amount'] ?? 0), 'amount_minor',
            'Enter an amount within the scheduled recovery and outstanding principal.');
        $key = ['run_id' => $runId, 'financing_id' => $financing->id];
        $rows = $this->access->business($context, 'payroll_recovery_reviews')->where($key);
        $old = (clone $rows)->first();
        $values = [...$data, ...$key, 'reviewed_by' => $context->membership->user_id];
        if ($old) {
            $rows->update([...$values, 'updated_at' => now()]);
        } else {
            $this->access->insert($context, 'payroll_recovery_reviews', $values);
        }
        $this->access->audit($context, 'run', $runId, 'recovery_reviewed', ['previous' => $old, 'review' => $values]);
    }

    public function transition(BusinessDataContext $context, int $id, string $action): void
    {
        $run = $this->record($context, $id, true);
        if ($run->status === 'finalized' && $action === 'finalize') {
            return;
        }
        if ($action === 'calculate') {
            $this->editable($run);
        } else {
            $required = ['review' => 'calculated', 'approve' => 'reviewed', 'finalize' => 'approved'];
            $this->ledger->require($run->status === $required[$action], 'status', 'Complete the preceding payroll workflow step.');
        }
        $data = $this->calculation->prepare($context, $run);
        $signature = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        if ($action === 'calculate') {
            $this->replacePreviews($context, $run, $data['statements']);
        } else {
            $this->ledger->require($run->calculation_hash === $signature, 'status', 'Source data changed. Recalculate and repeat review and approval.');
            $this->ledger->require(! $data['warnings'], 'status', 'Resolve all calculation warnings before continuing.');
        }
        if ($action === 'approve' || $action === 'finalize') {
            $this->commissions->verifyRun($context, $id);
            $this->assertIndependent($context, $run, $action);
        }
        if ($action === 'finalize') {
            $this->finalize($context, $run);
        }
        $status = ['calculate' => 'calculated', 'review' => 'reviewed', 'approve' => 'approved', 'finalize' => 'finalized'][$action];
        $this->access->business($context, 'payroll_runs')->where('id', $id)->update([
            'status' => $status, 'warnings' => json_encode(['blocking' => $data['warnings'], 'notices' => $data['notices']], JSON_THROW_ON_ERROR),
            'calculation_hash' => $signature, 'updated_at' => now(),
        ]);
        $this->access->audit($context, 'run', $id, $status, ['calculation_hash' => $signature]);
    }

    public function editable(stdClass $run): void
    {
        $this->ledger->require($run->status !== 'finalized', 'status', 'Finalized payroll is immutable. Use the correction workflow.');
    }

    private function replacePreviews(BusinessDataContext $context, stdClass $run, array $statements): void
    {
        $rows = $this->access->business($context, 'payroll_statements')->where('run_id', $run->id)->whereNull('finalized_at');
        $this->access->business($context, 'payroll_lines')->whereIn('statement_id', (clone $rows)->select('id'))->delete();
        $rows->delete();
        foreach ($statements as [$statement, $lines]) {
            $this->settlement->saveStatement($context, $statement, $lines);
        }
    }

    private function assertIndependent(BusinessDataContext $context, stdClass $run, string $action): void
    {
        $this->settlement->assertNotOwn($context, $this->access->business($context, 'payroll_statements')->where('run_id', $run->id)->pluck('employee_id')->all());
        if ($action !== 'approve' || ! $this->settings->settings($context)->separate_approval) {
            return;
        }
        $actor = $context->membership->user_id;
        $operators = $this->access->business($context, 'payroll_audit')->where('subject', 'run')->where('subject_id', $run->id);
        foreach (['created', 'calculated', 'reviewed', 'selection'] as $step) {
            $this->ledger->require((clone $operators)->where('action', $step)->latest('id')->value('actor_id') !== $actor,
                'status', 'A different operator must approve this run.');
        }
        $this->ledger->require(! $this->access->business($context, 'payroll_inputs')->where('run_id', $run->id)->where('reviewed_by', $actor)->exists()
            && ! $this->access->business($context, 'payroll_recovery_reviews')->where('run_id', $run->id)->where('reviewed_by', $actor)->exists()
            && ! $this->access->business($context, 'payroll_commissions')->where('run_id', $run->id)->where('approved_by', $actor)->exists(),
            'status', 'A different operator must approve the reviewed payroll inputs.');
    }

    private function finalize(BusinessDataContext $context, stdClass $run): void
    {
        $date = WorkCalendar::local($run->period)->endOfMonth()->toDateString();
        $rows = $this->access->business($context, 'payroll_statements')->where('run_id', $run->id)->whereNull('finalized_at')->orderBy('id');
        foreach ($rows->get() as $statement) {
            $this->ledger->require(! $this->access->business($context, 'payroll_finalized_periods')->where('employee_id', $statement->employee_id)
                ->where('period', $run->period)->exists(), 'period', 'This employee already has finalized payroll for the month.');
            $this->access->insert($context, 'payroll_finalized_periods', [
                'employee_id' => $statement->employee_id, 'period' => $run->period, 'statement_id' => $statement->id,
            ]);
            $this->settlement->accrue($context, $statement, $date);
        }
    }
}
