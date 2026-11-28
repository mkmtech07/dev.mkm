<?php

namespace App\Services\Pos;

use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PosReports
{
    public function __construct(private readonly PosAccess $access) {}

    public function transactions(BusinessDataContext $context, array $filters = []): Builder
    {
        return $this->filter($this->access->cashierRecords($context, 'pos_transactions'), 'pos_transactions', $filters)
            ->join('sales_invoices as invoices', 'invoices.id', '=', 'pos_transactions.invoice_id')
            ->join('pos_counters as counters', 'counters.id', '=', 'pos_transactions.counter_id')
            ->join('tenant_branches as branches', 'branches.id', '=', 'pos_transactions.branch_id')
            ->join('users as cashiers', 'cashiers.id', '=', 'pos_transactions.cashier_id')
            ->when(isset($filters['invoice']), fn (Builder $rows) => $rows->whereRaw(
                "invoices.number like ? escape '!'", [PosCatalog::pattern($filters['invoice'])],
            ))->select('pos_transactions.*', 'invoices.number', 'invoices.total_minor', 'invoices.credited_minor', 'invoices.paid_minor',
                'counters.name as counter_name', 'branches.name as branch_name', 'cashiers.name as cashier_name');
    }

    public function salesPeriod(Builder $query, array $filters): Builder
    {
        return $this->date($query, 'pos_transactions.sale_date', $filters);
    }

    public function totals(Builder $scope, array $filters): array
    {
        $sales = $this->salesPeriod(clone $scope, $filters)->select([])
            ->selectRaw('COUNT(*) as transaction_count, COALESCE(SUM(invoices.total_minor), 0) as gross')->first();
        $invoiceIds = (clone $scope)->select('pos_transactions.invoice_id');
        $credits = $this->date(DB::table('sales_credit_notes')->whereIn('invoice_id', clone $invoiceIds), 'credit_date', $filters);
        $refunds = $this->date(DB::table('pos_refunds')->whereIn('invoice_id', clone $invoiceIds), 'refund_date', $filters);
        $payments = $this->date(DB::table('sales_payments')->whereIn('invoice_id', $invoiceIds), 'payment_date', $filters)
            ->select('method')->selectRaw('SUM(CASE WHEN amount_minor > 0 THEN amount_minor ELSE 0 END) as received, SUM(amount_minor) as net')
            ->groupBy('method')->orderBy('method')->get();

        return [
            'count' => (int) $sales->transaction_count, 'gross' => (int) $sales->gross,
            'average' => $sales->transaction_count ? BillingAmounts::ratio((int) $sales->gross, 1, (int) $sales->transaction_count) : 0,
            'credits' => (int) $credits->sum('total_minor'), 'refunds' => (int) (clone $refunds)->sum('amount_minor'),
            'cash' => (int) ($payments->firstWhere('method', 'cash')->received ?? 0),
            'digital' => (int) $payments->whereIn('method', ['upi', 'card', 'bank_transfer'])->sum('received'),
            'net' => (int) $payments->sum('net'), 'payments' => $payments,
            'refund_methods' => $refunds->select('method')->selectRaw('COUNT(*) as refund_count, SUM(amount_minor) as total')
                ->groupBy('method')->orderBy('method')->get(),
        ];
    }

    public function dashboard(BusinessDataContext $context): array
    {
        $today = today(Gst::TIMEZONE)->toDateString();

        return [
            ...$this->totals($this->transactions($context), ['from' => $today, 'to' => $today]),
            'counters' => $this->access->records($context, 'pos_counters')->where('active', true)->count(),
            'shifts' => $this->access->records($context, 'pos_shifts')->whereNull('closed_at')->count(),
            'held' => $this->access->records($context, 'pos_holds')->where('status', 'held')->count(),
        ];
    }

    public function breakdown(Builder $sales, string $column, string $label): \Illuminate\Support\Collection
    {
        return (clone $sales)->select($column, $label.' as label')
            ->selectRaw('COUNT(*) as quantity, SUM(invoices.total_minor) as total')->groupBy($column, $label)->orderByDesc('total')->get();
    }

    public function products(Builder $sales): \Illuminate\Support\Collection
    {
        $ids = $sales->select('pos_transactions.invoice_id');
        $stock = DB::table('inventory_movements')->where('kind', 'sale')->where('reference_type', 'sales_invoice')
            ->whereIn('reference_id', clone $ids)->select('item_id')->selectRaw('-SUM(quantity_milli) as stock_milli')->groupBy('item_id');

        return DB::table('sales_invoice_lines as lines')->whereIn('lines.invoice_id', $ids)
            ->join('billing_items as items', 'items.id', '=', 'lines.item_id')
            ->leftJoinSub($stock, 'stock', 'stock.item_id', '=', 'lines.item_id')
            ->select('items.id', 'items.code', 'items.name', 'items.unit', 'stock.stock_milli')
            ->selectRaw('SUM(lines.quantity_milli) as quantity_milli, SUM(lines.total_minor) as total')
            ->groupBy('items.id', 'items.code', 'items.name', 'items.unit', 'stock.stock_milli')->orderByDesc('total')->orderBy('items.id')->limit(20)->get();
    }

    public function registerSummary(BusinessDataContext $context, array $filters): array
    {
        $shifts = $this->filter($this->access->records($context, 'pos_shifts'), 'pos_shifts', $filters);
        $shiftIds = (clone $shifts)->select('pos_shifts.id');
        $movements = $this->timestamps($this->access->records($context, 'pos_cash_movements')->whereIn('shift_id', $shiftIds),
            'pos_cash_movements.created_at', $filters);

        return [
            'movements' => $movements->select('kind')->selectRaw('COUNT(*) as entry_count, SUM(amount_minor) as total')->groupBy('kind')->orderBy('kind')->get(),
            'closed' => $this->timestamps((clone $shifts)->whereNotNull('closed_at'), 'closed_at', $filters)
                ->selectRaw('COUNT(*) as shift_count, COALESCE(SUM(expected_minor), 0) as expected, COALESCE(SUM(counted_minor), 0) as counted,
                    COALESCE(SUM(difference_minor), 0) as difference')->first(),
            'open' => $shifts->whereNull('closed_at')->count(),
        ];
    }

    public function options(BusinessDataContext $context): array
    {
        $counters = $this->access->records($context, 'pos_counters')->orderBy('name')->pluck('name', 'id');
        $branches = $context->branch ? collect([$context->branch->id => $context->branch->name])
            : $context->tenant()->branches()->orderBy('name')->pluck('name', 'id');
        $cashiers = $this->access->cashierRecords($context, 'pos_shifts')->join('users', 'users.id', '=', 'pos_shifts.cashier_id')
            ->select('users.id', 'users.name')->distinct()->orderBy('users.name')->pluck('users.name', 'users.id');

        return compact('counters', 'branches', 'cashiers');
    }

    private function filter(Builder $query, string $table, array $filters): Builder
    {
        return $query->when(isset($filters['branch']), fn (Builder $rows) => $rows->where("$table.branch_id", $filters['branch']))
            ->when(isset($filters['counter_id']), fn (Builder $rows) => $rows->where("$table.counter_id", $filters['counter_id']))
            ->when(isset($filters['cashier_id']), fn (Builder $rows) => $rows->where("$table.cashier_id", $filters['cashier_id']));
    }

    private function date(Builder $query, string $column, array $filters): Builder
    {
        return $query->when(isset($filters['from']), fn (Builder $rows) => $rows->where($column, '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $rows) => $rows->where($column, '<', Carbon::parse($filters['to'])->addDay()->toDateString()));
    }

    private function timestamps(Builder $query, string $column, array $filters): Builder
    {
        $bound = fn (string $date, int $days) => Carbon::parse($date, Gst::TIMEZONE)->addDays($days)
            ->setTimezone(config('app.timezone'))->toDateTimeString();

        return $query->when(isset($filters['from']), fn (Builder $rows) => $rows->where($column, '>=', $bound($filters['from'], 0)))
            ->when(isset($filters['to']), fn (Builder $rows) => $rows->where($column, '<', $bound($filters['to'], 1)));
    }
}
