<?php

namespace App\Services\Erp;

use App\Services\Accounting\AccountingAccess;
use App\Services\Accounting\FinancialReports;
use App\Services\BusinessDataContext;
use App\Services\Payroll\PayrollLedger;
use App\Services\Payroll\PayrollReports;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AccountingSources
{
    private const TYPES = [
        'accounting' => ['erp_depreciation'],
        'billing' => ['sales_invoice', 'sales_credit', 'sales_payment', 'sales_payment_reversal', 'sales_refund'],
        'inventory_costs' => ['inventory_movement'],
        'purchase_costs' => ['purchase_invoice', 'supplier_payment', 'purchase_return'],
        'expenses' => ['expense', 'income', 'expense_payment'],
        'ecommerce' => ['online_advance_receipt', 'online_advance_refund', 'online_advance_apply'],
        'pos' => ['pos_shift_open', 'pos_shift_close', 'pos_cash_transfer', 'pos_variance'],
        'payroll' => [PayrollLedger::SOURCE],
    ];

    public function __construct(
        private readonly AccountingAccess $access,
        private readonly FinancialReports $reports,
        private readonly PayrollReports $payroll,
    ) {}

    public function types(array $sources): array
    {
        return array_merge([], ...array_values(array_intersect_key(self::TYPES, array_filter($sources))));
    }

    public function statements(BusinessDataContext $context, ReportingWindow $window, array $sources): ?array
    {
        $filters = ['from' => $window->from, 'to' => $window->to];
        $types = $this->types($sources);
        $restricted = $this->access->records($context, 'accounting_journals')
            ->leftJoin('accounting_journals as original', fn ($join) => $join->on('original.id', '=', 'accounting_journals.reverses_id')
                ->on('original.tenant_id', '=', 'accounting_journals.tenant_id'))
            ->where('accounting_journals.status', 'posted')
            ->where('accounting_journals.journal_date', '<=', $window->to)
            ->where(function (Builder $journal) use ($types, $context, $sources): void {
                $journal->whereRaw('COALESCE(accounting_journals.source_type, original.source_type) IS NOT NULL')
                    ->whereNotIn(DB::raw('COALESCE(accounting_journals.source_type, original.source_type)'), $types);
                if ($context->branch && $sources['payroll']) {
                    $payrollEvents = $this->payroll->events($context)->select('payroll_events.id');
                    $journal->orWhere(fn (Builder $row) => $row
                        ->whereRaw('COALESCE(accounting_journals.source_type, original.source_type) = ?', [PayrollLedger::SOURCE])
                        ->whereNotIn(DB::raw('COALESCE(accounting_journals.source_id, original.source_id)'), $payrollEvents));
                }
            })->selectRaw('1');

        // Suppress totals if an inaccessible source contributes. A filtered ledger would give a partial balance.
        $trial = $this->reports->trial($context, $filters, $this->reports->entries($context, $filters)->whereNotExists($restricted));

        return $trial->isEmpty() ? null : $this->reports->statements($trial);
    }
}
