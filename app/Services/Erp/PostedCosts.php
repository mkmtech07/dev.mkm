<?php

namespace App\Services\Erp;

use App\Services\BusinessDataContext;
use App\Services\Payroll\PayrollLedger;
use App\Services\Payroll\PayrollReports;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PostedCosts
{
    public function __construct(
        private readonly EnterpriseAccess $access,
        private readonly AccountingSources $sources,
        private readonly PayrollReports $payroll,
        private readonly OperationsAccess $operations,
    ) {}

    public function journals(BusinessDataContext $context): Builder
    {
        $sources = $this->access->sources($context);
        abort_unless($sources['accounting'], 403);
        $type = DB::raw('COALESCE(accounting_journals.source_type, original.source_type)');
        $id = DB::raw('COALESCE(accounting_journals.source_id, original.source_id)');

        return $this->operations->records($context, 'accounting_journals')
            ->leftJoin('accounting_journals as original', function ($join): void {
                $join->on('original.id', '=', 'accounting_journals.reverses_id')->on('original.tenant_id', '=', 'accounting_journals.tenant_id');
            })
            ->where('accounting_journals.status', 'posted')
            ->where(fn (Builder $rows) => $rows->whereNull($type)->orWhereIn($type, $this->sources->types($sources)))
            ->when($context->branch && $sources['payroll'], function (Builder $rows) use ($type, $id, $context): void {
                $rows->where(fn (Builder $visible) => $visible->whereNull($type)->orWhere($type, '!=', PayrollLedger::SOURCE)
                    ->orWhereIn($id, $this->payroll->events($context)->select('payroll_events.id')));
            });
    }

    public function lines(BusinessDataContext $context): Builder
    {
        return $this->journals($context)
            ->join('accounting_lines as line', fn ($join) => $join->on('line.journal_id', '=', 'accounting_journals.id')
                ->on('line.tenant_id', '=', 'accounting_journals.tenant_id'))
            ->join('accounting_accounts as account', fn ($join) => $join->on('account.id', '=', 'line.account_id')
                ->on('account.tenant_id', '=', 'line.tenant_id'))
            ->whereIn('account.classification', ['expense', 'cost_of_sales']);
    }
}
