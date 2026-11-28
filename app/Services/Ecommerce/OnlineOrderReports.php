<?php

namespace App\Services\Ecommerce;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class OnlineOrderReports
{
    public function ledger(Builder $orders, int $tenant): Builder
    {
        $scope = (clone $orders)->select('online_orders.id');
        $receipts = $this->orderRecords('online_payment_submissions', $tenant, $scope)->groupBy('order_id')->selectRaw(
            "order_id, SUM(CASE WHEN status = 'pending' THEN submitted_minor ELSE 0 END) AS pending_minor,
            COUNT(CASE WHEN status = 'pending' THEN 1 END) AS pending_count,
            SUM(CASE WHEN status = 'confirmed' THEN confirmed_minor ELSE 0 END) AS confirmed_minor,
            SUM(CASE WHEN status = 'confirmed' AND received_as_advance = 1 THEN confirmed_minor ELSE 0 END) AS received_advance_minor,
            SUM(CASE WHEN status = 'confirmed' AND received_as_advance = 1 AND ledger_payment_id IS NOT NULL THEN confirmed_minor ELSE 0 END) AS applied_advance_minor"
        );
        $refunds = $this->orderRecords('online_payment_refunds', $tenant, $scope)->groupBy('order_id')->selectRaw(
            'order_id, SUM(amount_minor) AS refund_minor,
            SUM(CASE WHEN submission_id IS NOT NULL THEN amount_minor ELSE 0 END) AS advance_refund_minor,
            SUM(CASE WHEN return_id IS NOT NULL THEN amount_minor ELSE 0 END) AS return_refund_minor'
        );
        $returns = $this->orderRecords('online_return_requests', $tenant, $scope)->groupBy('order_id')
            ->selectRaw("order_id, COUNT(*) AS return_count, COUNT(CASE WHEN status = 'refunded' THEN 1 END) AS refunded_returns");
        $holds = $this->orderRecords('online_stock_reservations', $tenant, $scope)->groupBy('order_id')->selectRaw(
            "order_id, COUNT(CASE WHEN status = 'active' THEN 1 END) AS active_count,
            SUM(CASE WHEN status = 'active' THEN quantity_milli ELSE 0 END) AS active_milli,
            SUM(CASE WHEN status = 'released' THEN quantity_milli ELSE 0 END) AS released_milli,
            SUM(CASE WHEN status = 'consumed' THEN quantity_milli ELSE 0 END) AS consumed_milli"
        );
        $tracked = $this->orderRecords('online_order_lines', $tenant, $scope)->where('tracked', true)->groupBy('order_id')
            ->selectRaw('order_id, SUM(quantity_milli) AS tracked_milli');
        $movements = DB::table('inventory_movements')->where('tenant_id', $tenant)->where('reference_type', 'sales_invoice')
            ->where('kind', 'sale')->groupBy('reference_id')->selectRaw('reference_id, -SUM(quantity_milli) AS sold_milli');
        $credits = DB::table('sales_credit_notes')->where('tenant_id', $tenant)->groupBy('invoice_id')
            ->selectRaw('invoice_id, SUM(taxable_minor) AS credit_taxable');

        return $orders->leftJoin('sales_invoices as invoice', 'invoice.id', '=', 'online_orders.invoice_id')
            ->leftJoinSub($receipts, 'receipts', 'receipts.order_id', '=', 'online_orders.id')
            ->leftJoinSub($refunds, 'refunds', 'refunds.order_id', '=', 'online_orders.id')
            ->leftJoinSub($returns, 'return_totals', 'return_totals.order_id', '=', 'online_orders.id')
            ->leftJoinSub($holds, 'holds', 'holds.order_id', '=', 'online_orders.id')
            ->leftJoinSub($tracked, 'tracked', 'tracked.order_id', '=', 'online_orders.id')
            ->leftJoinSub($movements, 'movements', 'movements.reference_id', '=', 'invoice.id')
            ->leftJoinSub($credits, 'credits', 'credits.invoice_id', '=', 'invoice.id')
            ->select('online_orders.*', 'invoice.number as invoice_number', 'invoice.balance_minor', 'invoice.paid_minor',
                'invoice.credited_minor', 'invoice.total_minor as invoice_total_minor', 'invoice.status as invoice_status')
            ->selectRaw('COALESCE(receipts.pending_minor, 0) AS pending_minor, COALESCE(receipts.pending_count, 0) AS pending_count,
                COALESCE(receipts.confirmed_minor, 0) AS confirmed_minor, COALESCE(receipts.received_advance_minor, 0) AS received_advance_minor,
                COALESCE(receipts.applied_advance_minor, 0) AS applied_advance_minor, COALESCE(refunds.advance_refund_minor, 0) AS advance_refund_minor,
                COALESCE(receipts.received_advance_minor, 0) - COALESCE(receipts.applied_advance_minor, 0) - COALESCE(refunds.advance_refund_minor, 0) AS advance_balance_minor,
                COALESCE(refunds.refund_minor, 0) AS refund_minor, COALESCE(refunds.return_refund_minor, 0) AS return_refund_minor,
                COALESCE(return_totals.return_count, 0) AS return_count, COALESCE(return_totals.refunded_returns, 0) AS refunded_returns,
                COALESCE(tracked.tracked_milli, 0) AS tracked_milli, COALESCE(holds.active_count, 0) AS active_count,
                COALESCE(holds.active_milli, 0) AS active_milli, COALESCE(holds.released_milli, 0) AS released_milli,
                COALESCE(holds.consumed_milli, 0) AS consumed_milli, COALESCE(movements.sold_milli, 0) AS sold_milli,
                CASE WHEN invoice.status = \'issued\' THEN invoice.taxable_minor - COALESCE(credits.credit_taxable, 0) ELSE 0 END AS sales_value,
                CASE WHEN invoice.id IS NOT NULL THEN invoice.balance_minor
                    WHEN online_orders.status IN (\'placed\', \'confirmed\') THEN online_orders.total_minor - COALESCE(receipts.confirmed_minor, 0)
                    ELSE 0 END AS remaining_minor');
    }

    public function summary(Builder $ledger): stdClass
    {
        return DB::query()->fromSub($ledger, 'report')->selectRaw(
            "COUNT(*) AS order_count, COALESCE(SUM(total_minor), 0) AS order_value,
            COALESCE(SUM(CASE WHEN invoice_status = 'issued' THEN invoice_total_minor - credited_minor ELSE 0 END), 0) AS invoiced,
            COALESCE(SUM(sales_value), 0) AS sales_value, COALESCE(SUM(shipping_minor), 0) AS shipping_value,
            COUNT(CASE WHEN status = 'placed' THEN 1 END) AS unconfirmed,
            COUNT(CASE WHEN payment_status IN ('pending', 'partial') THEN 1 END) AS awaiting_payment,
            COUNT(CASE WHEN fulfillment_status = 'packed' THEN 1 END) AS packed,
            COUNT(CASE WHEN status = 'cancelled' THEN 1 END) AS cancelled, COUNT(CASE WHEN status = 'completed' THEN 1 END) AS completed,
            COUNT(CASE WHEN payment_status = 'paid' THEN 1 END) AS paid,
            COUNT(CASE WHEN return_count > 0 THEN 1 END) AS returned_orders,
            COALESCE(SUM(return_count), 0) AS return_count, COALESCE(SUM(active_count), 0) AS active_count,
            COALESCE(SUM(refund_minor), 0) AS refund_minor,
            COALESCE(SUM(CASE WHEN payment_status = 'refunded' THEN refund_minor ELSE 0 END), 0) AS fully_refunded_minor,
            COALESCE(SUM(CASE WHEN payment_status != 'refunded' THEN refund_minor ELSE 0 END), 0) AS partially_refunded_minor,
            COALESCE(SUM(pending_count), 0) AS pending_count, COALESCE(SUM(pending_minor), 0) AS pending_minor,
            COALESCE(SUM(confirmed_minor), 0) AS confirmed_minor, COALESCE(SUM(received_advance_minor), 0) AS received_advance_minor,
            COALESCE(SUM(applied_advance_minor), 0) AS applied_advance_minor, COALESCE(SUM(advance_refund_minor), 0) AS advance_refund_minor,
            COALESCE(SUM(advance_balance_minor), 0) AS advance_balance_minor, COALESCE(SUM(remaining_minor), 0) AS remaining_minor,
            COALESCE(SUM(tracked_milli), 0) AS tracked_milli, COALESCE(SUM(active_milli), 0) AS active_milli,
            COALESCE(SUM(released_milli), 0) AS released_milli, COALESCE(SUM(consumed_milli), 0) AS consumed_milli,
            COALESCE(SUM(sold_milli), 0) AS sold_milli, COUNT(invoice_id) AS linked_invoices,
            COUNT(CASE WHEN invoice_id IS NOT NULL AND (invoice_total_minor != total_minor OR invoice_status != 'issued') THEN 1 END) AS invoice_differences,
            COUNT(CASE WHEN tracked_milli != active_milli + released_milli + consumed_milli OR sold_milli != consumed_milli THEN 1 END) AS stock_differences"
        )->first();
    }

    public function payments(Builder $ledger): Collection
    {
        return DB::query()->fromSub($ledger, 'report')->groupBy('payment_method', 'payment_status')->orderBy('payment_method')
            ->selectRaw('payment_method, payment_status, COUNT(*) AS order_count, SUM(total_minor) AS order_value,
                COALESCE(SUM(paid_minor), 0) AS net_collected, SUM(advance_balance_minor) AS advance_balance')->get();
    }

    public function tenders(Builder $orders, int $tenant): Collection
    {
        $orderIds = (clone $orders)->select('online_orders.id');
        $invoices = (clone $orders)->whereNotNull('online_orders.invoice_id')->select('online_orders.invoice_id');
        $manual = $this->orderRecords('online_payment_submissions', $tenant, $orderIds)
            ->selectRaw("method, CASE WHEN status = 'pending' THEN submitted_minor ELSE 0 END AS claimed,
                CASE WHEN status = 'confirmed' THEN confirmed_minor ELSE 0 END AS received, 0 AS refunded")
            ->whereIn('status', ['pending', 'confirmed']);
        $cash = DB::table('sales_payments')->where('tenant_id', $tenant)->whereIn('invoice_id', $invoices)
            ->where('method', 'cash')->where('amount_minor', '>', 0)
            ->selectRaw('method, 0 AS claimed, amount_minor AS received, 0 AS refunded');
        $refunds = $this->orderRecords('online_payment_refunds', $tenant, $orderIds)
            ->selectRaw('method, 0 AS claimed, 0 AS received, amount_minor AS refunded');

        return DB::query()->fromSub($manual->unionAll($cash)->unionAll($refunds), 'tenders')->groupBy('method')->orderBy('method')
            ->selectRaw('method, SUM(claimed) AS claimed, SUM(received) AS received, SUM(refunded) AS refunded')->get();
    }

    public function products(Builder $orders, int $tenant): Collection
    {
        $credits = DB::table('sales_credit_lines')->where('tenant_id', $tenant)->groupBy('invoice_line_id')
            ->selectRaw('invoice_line_id, SUM(quantity_milli) AS credited_milli, SUM(taxable_minor) AS credit_taxable');
        $invoices = $orders->whereNotNull('online_orders.invoice_id')->select('online_orders.invoice_id');

        return DB::table('sales_invoice_lines as line')->where('line.tenant_id', $tenant)->whereIn('line.invoice_id', $invoices)
            ->join('online_orders as placed', 'placed.invoice_id', '=', 'line.invoice_id')
            ->join('online_order_lines as item_line', fn ($join) => $join->on('item_line.order_id', '=', 'placed.id')
                ->on('item_line.item_id', '=', 'line.item_id'))
            ->join('billing_items as item', 'item.id', '=', 'line.item_id')
            ->leftJoinSub($credits, 'credits', 'credits.invoice_line_id', '=', 'line.id')->where('item_line.is_shipping', false)
            ->groupBy('item.id', 'item.name', 'item.code')->orderByDesc('quantity_milli')->limit(20)
            ->get(['item.name', 'item.code', DB::raw('SUM(line.quantity_milli) AS quantity_milli'),
                DB::raw('COALESCE(SUM(credits.credited_milli), 0) AS credited_milli'),
                DB::raw('SUM(line.taxable_minor - COALESCE(credits.credit_taxable, 0)) AS sales_minor')]);
    }

    public function daily(Builder $orders): Paginator
    {
        $date = DB::getDriverName() === 'sqlite'
            ? "DATE(online_orders.created_at, '+330 minutes')"
            : 'DATE(DATE_ADD(online_orders.created_at, INTERVAL 330 MINUTE))';

        return $orders->selectRaw($date.' AS order_day, online_orders.status, COUNT(*) AS order_count, SUM(total_minor) AS order_value')
            ->groupByRaw($date.', online_orders.status')->orderByDesc('order_day')->orderBy('online_orders.status')->simplePaginate(20, ['*'], 'daily_page')->withQueryString();
    }

    public function accounting(Builder $orders, int $tenant): Collection
    {
        $orderIds = (clone $orders)->select('online_orders.id');
        $invoiceIds = (clone $orders)->whereNotNull('online_orders.invoice_id')->select('online_orders.invoice_id');
        $receipts = $this->orderRecords('online_payment_submissions', $tenant, $orderIds);
        $refunds = $this->orderRecords('online_payment_refunds', $tenant, $orderIds);
        $sources = DB::table('accounting_sources')->where('tenant_id', $tenant);
        $related = [
            'online_advance_receipt' => $receipts->select('id'),
            'online_advance_refund' => $refunds->whereNotNull('submission_id')->select('id'),
            'sales_invoice' => $invoiceIds,
            'sales_payment' => DB::table('sales_payments')->whereIn('invoice_id', clone $invoiceIds)->select('id'),
            'online_advance_apply' => DB::table('sales_payments')->whereIn('invoice_id', clone $invoiceIds)->select('id'),
            'sales_refund' => DB::table('sales_payments')->whereIn('invoice_id', clone $invoiceIds)->select('id'),
            'sales_credit' => DB::table('sales_credit_notes')->whereIn('invoice_id', clone $invoiceIds)->select('id'),
        ];
        $sources->where(function (Builder $rows) use ($related, $invoiceIds): void {
            foreach ($related as $type => $ids) {
                $rows->orWhere(fn (Builder $entry) => $entry->where('source_type', $type)->whereIn('source_id', $ids));
            }
            $stock = DB::table('inventory_movements')->where(fn (Builder $moves) => $moves
                ->where(fn (Builder $sale) => $sale->where('reference_type', 'sales_invoice')->whereIn('reference_id', clone $invoiceIds))
                ->orWhere(fn (Builder $returned) => $returned->where('reference_type', 'sales_return')->whereIn('reference_id',
                    DB::table('inventory_sales_returns')->whereIn('invoice_id', clone $invoiceIds)->select('id'))));
            $rows->orWhere(fn (Builder $entry) => $entry->where('source_type', 'inventory_movement')->whereIn('source_id', $stock->select('id')));
        });

        return $sources->groupBy('source_type', 'status')->orderBy('source_type')
            ->selectRaw('source_type, status, COUNT(*) AS source_count, COUNT(journal_id) AS journal_count')->get();
    }

    private function orderRecords(string $table, int $tenant, Builder $scope): Builder
    {
        return DB::table($table)->where('tenant_id', $tenant)->whereIn('order_id', clone $scope);
    }
}
