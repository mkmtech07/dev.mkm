<?php

namespace App\Services\Accounting;

use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinancialReports
{
    public const HISTORICAL = [
        'sales_invoices' => ['sales_invoice', 'invoice_date'], 'sales_payments' => ['sales_payment', 'payment_date'],
        'sales_credit_notes' => ['sales_credit', 'credit_date'], 'inventory_movements' => ['inventory_movement', 'movement_date'],
        'purchase_invoices' => ['purchase_invoice', 'invoice_date'], 'purchase_payments' => ['supplier_payment', 'paid_on'],
        'purchase_returns' => ['purchase_return', 'returned_on'],
    ];

    public function __construct(private readonly AccountingAccess $access) {}

    public function entries(BusinessDataContext $context, array $filters = []): Builder
    {
        return $this->access->records($context, 'accounting_journals')->where('accounting_journals.status', 'posted')
            ->join('accounting_lines as lines', 'lines.journal_id', '=', 'accounting_journals.id')
            ->join('accounting_accounts as accounts', 'accounts.id', '=', 'lines.account_id')
            ->when(isset($filters['branch']), fn (Builder $rows) => $rows->where('accounting_journals.branch_id', $filters['branch']))
            ->when(isset($filters['account']), fn (Builder $rows) => $rows->where('lines.account_id', $filters['account']))
            ->when(isset($filters['party_kind']), function (Builder $rows) use ($filters) {
                $column = $filters['party_kind'] === 'customer' ? 'lines.customer_id' : 'lines.supplier_id';
                $rows->whereNotNull($column)->when(isset($filters['party']), fn (Builder $party) => $party->where($column, $filters['party']));
            })
            ->when(isset($filters['to']), fn (Builder $rows) => $rows->where('accounting_journals.journal_date', '<=', $filters['to']));
    }

    public function trial(BusinessDataContext $context, array $filters, ?Builder $entries = null): Collection
    {
        $from = $filters['from'];

        return ($entries ?? $this->entries($context, $filters))
            ->select('accounts.id', 'accounts.code', 'accounts.name', 'accounts.classification', 'accounts.subtype', 'accounts.system_key')
            ->selectRaw('SUM(CASE WHEN journal_date < ? THEN lines.amount_minor ELSE 0 END) AS opening,
                SUM(CASE WHEN journal_date >= ? AND lines.amount_minor > 0 THEN lines.amount_minor ELSE 0 END) AS debit,
                SUM(CASE WHEN journal_date >= ? AND lines.amount_minor < 0 THEN -lines.amount_minor ELSE 0 END) AS credit,
                SUM(lines.amount_minor) AS closing', [$from, $from, $from])
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.classification', 'accounts.subtype', 'accounts.system_key')
            ->orderBy('accounts.code')->get();
    }

    public function statements(Collection $trial): array
    {
        $movement = fn ($row) => (int) $row->debit - (int) $row->credit;
        $sales = $trial->where('classification', 'income')->whereIn('subtype', ['sales', 'contra_sales']);
        $revenue = -(int) $sales->sum($movement);
        $cogs = (int) $trial->where('classification', 'expense')->where('subtype', 'cogs')->sum($movement);
        $expenses = (int) $trial->where('classification', 'expense')->where('subtype', 'operating')->sum($movement);
        $other = -(int) $trial->where('classification', 'income')->where('subtype', 'other')->sum($movement);
        $earnings = $revenue - $cogs - $expenses + $other;
        $priorEarnings = -(int) $trial->whereIn('classification', ['income', 'expense'])->sum('opening');
        $assets = $trial->where('classification', 'asset');
        $liabilities = $trial->where('classification', 'liability');

        return [
            'revenue' => $revenue, 'product_sales' => -(int) $sales->where('system_key', 'products')->sum($movement),
            'service_revenue' => -(int) $sales->where('system_key', 'services')->sum($movement),
            'sales_returns' => (int) $sales->where('subtype', 'contra_sales')->sum($movement),
            'cogs' => $cogs, 'gross_profit' => $revenue - $cogs, 'expenses' => $expenses,
            'other_income' => $other, 'net_profit' => $earnings, 'cash' => (int) $assets->where('subtype', 'cash')->sum('closing'),
            'bank' => (int) $assets->where('subtype', 'bank')->sum('closing'),
            'receivable' => (int) $assets->where('system_key', 'receivable')->sum('closing'),
            'payable' => -(int) $liabilities->where('system_key', 'payable')->sum('closing'),
            'current_assets' => (int) $assets->whereNotIn('subtype', ['fixed', 'accumulated_depreciation'])->sum('closing'),
            'fixed_assets' => (int) $assets->whereIn('subtype', ['fixed', 'accumulated_depreciation'])->sum('closing'),
            'current_liabilities' => -(int) $liabilities->where('subtype', 'current')->sum('closing'),
            'long_term_liabilities' => -(int) $liabilities->where('subtype', 'non_current')->sum('closing'),
            'equity' => -(int) $trial->where('classification', 'equity')->sum('closing'),
            'retained' => -(int) $trial->where('system_key', 'retained')->sum('closing'),
            'prior_earnings' => $priorEarnings,
            'balance_difference' => (int) $trial->sum('closing'),
        ];
    }

    public function ledger(BusinessDataContext $context, array $filters, ?string $cashType = null): Builder
    {
        $partition = match ($filters['party_kind'] ?? null) {
            'customer' => 'lines.account_id, lines.customer_id',
            'supplier' => 'lines.account_id, lines.supplier_id',
            default => 'lines.account_id',
        };
        $history = $this->entries($context, $filters)
            ->leftJoin('accounting_reconciliations as reconciliation', 'reconciliation.line_id', '=', 'lines.id')
            ->when($cashType, fn (Builder $rows) => $rows->where('accounts.subtype', $cashType))
            ->when($filters['unmatched'] ?? false, fn (Builder $rows) => $rows->whereIn('accounts.subtype', Journals::LIQUID))
            ->select('lines.id', 'lines.amount_minor', 'lines.account_id', 'lines.customer_id', 'lines.supplier_id', 'accounts.code',
                'accounts.name', 'accounts.subtype', 'accounting_journals.id as journal_id', 'accounting_journals.branch_id',
                'accounting_journals.number', 'accounting_journals.journal_date', 'accounting_journals.narration', 'accounting_journals.kind',
                'accounting_journals.source_type', 'accounting_journals.source_id', 'reconciliation.reference as cleared_reference', 'reconciliation.cleared_on')
            ->selectRaw("SUM(lines.amount_minor) OVER (PARTITION BY $partition ORDER BY accounting_journals.journal_date, accounting_journals.id, lines.id) AS running");

        return DB::query()->fromSub($history, 'entries')->where('journal_date', '>=', $filters['from'])
            ->when($filters['unmatched'] ?? false, fn (Builder $rows) => $rows->whereNull('cleared_on'))
            ->orderBy('journal_date')->orderBy('journal_id')->orderBy('id');
    }

    public function control(BusinessDataContext $context, array $filters = []): array
    {
        $today = today(Gst::TIMEZONE)->toDateString();
        $trial = $this->trial($context, ['from' => $today, 'to' => $today, ...$filters])->keyBy('system_key');
        $scope = fn (string $table) => $this->access->records($context, $table)
            ->when(isset($filters['branch']), fn (Builder $rows) => $rows->where($table.'.branch_id', $filters['branch']));
        $balances = $scope('inventory_balances')->sum('value_minor');
        $inTransit = $scope('inventory_transfers')->where('inventory_transfers.status', 'dispatched')
            ->join('inventory_transfer_lines as line', 'line.transfer_id', '=', 'inventory_transfers.id')->sum('line.dispatched_value_minor');
        $receivals = $scope('purchase_receipts')->whereNotExists(DB::table('purchase_invoices')->selectRaw('1')->whereColumn('receipt_id', 'purchase_receipts.id'))
            ->join('purchase_receipt_lines as line', 'line.receipt_id', '=', 'purchase_receipts.id')->sum('line.taxable_minor');
        $priorReturns = $scope('purchase_returns')->whereNull('invoice_id')->sum('taxable_minor');
        $sources = $scope('accounting_sources')->whereIn('status', ['pending', 'failed']);
        $integrity = $scope('accounting_journals')->where('status', 'posted')
            ->leftJoin('accounting_lines as lines', 'lines.journal_id', '=', 'accounting_journals.id')
            ->select('accounting_journals.id')->groupBy('accounting_journals.id')->havingRaw('COUNT(lines.id) < 2 OR SUM(lines.amount_minor) <> 0');

        return [
            'comparisons' => [
                'Customer receivables' => [(int) $scope('sales_invoices')->where('status', 'issued')->sum('balance_minor'), (int) ($trial['receivable']->closing ?? 0)],
                'Supplier payables' => [(int) $scope('purchase_invoices')->sum('balance_minor'), -(int) ($trial['payable']->closing ?? 0)],
                'Warehouse inventory' => [(int) $balances, (int) ($trial['inventory']->closing ?? 0)],
                'Inventory in transit' => [(int) $inTransit, (int) ($trial['transit']->closing ?? 0)],
                'Goods received not invoiced' => [(int) $receivals - (int) $priorReturns, -(int) ($trial['grni']->closing ?? 0)],
            ],
            'pending' => $sources->count(), 'unbalanced' => DB::query()->fromSub($integrity, 'integrity')->count(),
        ];
    }

    public function history(BusinessDataContext $context): array
    {
        $counts = [];
        foreach (array_keys(self::HISTORICAL) as $table) {
            $counts[$table] = $this->historical($context, $table)->reorder()->count();
        }

        return $counts;
    }

    public function historical(BusinessDataContext $context, string $table): Builder
    {
        [$type, $date] = self::HISTORICAL[$table];
        $sourceTypes = $type === 'sales_payment' ? [$type, 'sales_refund', 'sales_payment_reversal'] : [$type];
        $amount = match ($table) {
            'sales_payments', 'purchase_payments' => 'amount_minor',
            'inventory_movements' => 'value_minor',
            default => 'total_minor',
        };

        return $this->access->records($context, $table)->when($type === 'sales_invoice', fn (Builder $rows) => $rows->where('status', 'issued'))
            ->whereNotExists(DB::table('accounting_sources')->selectRaw('1')->whereColumn('source_id', $table.'.id')
                ->whereColumn('tenant_id', $table.'.tenant_id')->whereIn('source_type', $sourceTypes))
            ->select('id', 'branch_id', $date.' as source_date', $amount.' as source_amount')->orderByDesc($date)->orderByDesc('id');
    }

    public function outstanding(BusinessDataContext $context, string $party, array $filters): Builder
    {
        $customer = $party === 'customer';
        [$table, $key, $names] = $customer ? ['sales_invoices', 'customer_id', 'tenant_customers']
            : ['purchase_invoices', 'supplier_id', 'purchase_suppliers'];
        $due = $customer ? "COALESCE($table.due_date, $table.invoice_date)" : "$table.invoice_date";
        $today = today(Gst::TIMEZONE);

        return $this->access->records($context, $table)->leftJoin($names.' as parties', 'parties.id', '=', "$table.$key")
            ->when($customer, fn (Builder $rows) => $rows->where("$table.status", 'issued'))
            ->when(isset($filters['branch']), fn (Builder $rows) => $rows->where("$table.branch_id", $filters['branch']))
            ->when(isset($filters['party']), fn (Builder $rows) => $rows->where("$table.$key", $filters['party']))
            ->where("$table.invoice_date", '>=', $filters['from'])
            ->where("$table.invoice_date", '<', \Illuminate\Support\Carbon::parse($filters['to'])->addDay()->toDateString())
            ->where("$table.balance_minor", '>', 0)->select("$table.id", "$table.number", "$table.invoice_date", "$table.balance_minor",
                "$table.$key as party_id", 'parties.name as party_name')
            ->selectRaw("$due as due_on, CASE WHEN $due >= ? THEN 'Current' WHEN $due >= ? THEN '1–30 days'
                WHEN $due >= ? THEN '31–60 days' WHEN $due >= ? THEN '61–90 days' ELSE 'Over 90 days' END AS aging",
                [$today->toDateString(), $today->copy()->subDays(30)->toDateString(), $today->copy()->subDays(60)->toDateString(),
                    $today->copy()->subDays(90)->toDateString()])->orderBy('due_on')->orderBy("$table.id");
    }
}
