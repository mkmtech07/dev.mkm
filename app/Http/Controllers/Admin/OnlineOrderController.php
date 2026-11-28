<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Billing\SalesInvoice;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Ecommerce\OnlineOrders;
use App\Services\Ecommerce\OnlineOrderReports;
use App\Services\Ecommerce\OnlinePayments;
use App\Services\Ecommerce\OnlineReturns;
use App\Services\Ecommerce\StoreAccess;
use App\Services\Ecommerce\Storefront;
use App\Services\Pos\PosCatalog;
use App\Support\CsvCell;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\Response;

class OnlineOrderController extends Controller
{
    public function __construct(private readonly StoreAccess $access, private readonly Storefront $stores,
        private readonly OnlineOrders $orders, private readonly OnlineReturns $returns, private readonly OnlinePayments $onlinePayments,
        private readonly OnlineOrderReports $reports) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'read');
        $enabled = $this->access->enabled($context);
        $store = DB::table('online_stores')->where('tenant_id', $tenant->id)->first();
        $query = $this->filtered($request, $context);
        $ledger = $this->reports->ledger(clone $query, $tenant->id);
        $summary = $this->reports->summary(clone $ledger);
        $payments = $this->reports->payments($ledger);
        $tenders = $this->reports->tenders(clone $query, $tenant->id);
        $daily = $this->reports->daily(clone $query);
        $sources = $this->reports->accounting(clone $query, $tenant->id);
        $couponUsage = (clone $query)->join('online_coupons as coupon', 'coupon.id', '=', 'online_orders.coupon_id')
            ->groupBy('coupon.id', 'coupon.code')->orderByDesc('redemptions')->limit(20)
            ->get(['coupon.code', DB::raw('COUNT(*) AS redemptions')]);
        $products = $this->reports->products(clone $query, $tenant->id);
        $orders = $query->latest('online_orders.id')->paginate(20)->withQueryString();
        $canConfigure = $enabled && $this->access->allows($context, 'configure');
        $canCatalog = $enabled && $store && $this->access->allows($context, 'catalog')
            && ($canConfigure || $context->branch?->id === $store->branch_id);

        return view('admin.business.ecommerce.orders', compact('tenant', 'store', 'orders', 'summary', 'daily',
            'sources', 'payments', 'tenders', 'couponUsage', 'products', 'canConfigure', 'canCatalog', 'enabled'));
    }

    public function show(Request $request, Tenant $tenant, int $record): View
    {
        $context = $this->access->context($request, 'read');
        $order = $this->access->orders($context)->find($record) ?? abort(404);
        $snapshot = $this->stores->decode($order->snapshot);
        $events = DB::table('online_order_events')->where('tenant_id', $tenant->id)->where('order_id', $record)->orderBy('id')->get();
        $holds = $this->orders->holds($order)->join('billing_items as item', 'item.id', '=', 'online_stock_reservations.item_id')
            ->get(['item.code', 'online_stock_reservations.quantity_milli', 'online_stock_reservations.status']);
        $invoice = $order->invoice_id ? SalesInvoice::query()->where('tenant_id', $tenant->id)->where('branch_id', $order->branch_id)
            ->with(['payments', 'credits'])->find($order->invoice_id) : null;
        $returns = $this->returns->records($order)->orderByDesc('id')->get();
        $manualPayments = $this->onlinePayments->submissions($order)->orderBy('id')->get();
        $refunds = $this->onlinePayments->refunds($order)->orderBy('id')->get();
        $canFulfill = $this->access->allows($context, 'fulfill');
        $canCollect = $this->access->allows($context, 'collect');

        return view($request->routeIs('admin.business.ecommerce.packing') ? 'admin.business.ecommerce.packing' : 'admin.business.ecommerce.order',
            compact('tenant', 'order', 'snapshot', 'events', 'holds', 'invoice', 'returns', 'manualPayments', 'refunds', 'canFulfill', 'canCollect'));
    }

    public function transition(Request $request, Tenant $tenant, int $record, string $action): RedirectResponse
    {
        $this->access->write($request, $action === 'collect' ? 'collect' : 'fulfill', false, function (BusinessDataContext $context) use ($request, $record, $action): void {
            $order = $this->access->orders($context)->lockForUpdate()->find($record) ?? abort(404);
            $branch = $context->tenant()->branches()->active()->find($order->branch_id) ?? abort(403);
            $data = $request->validate([
                'note' => [$action === 'cancel' ? 'required' : 'nullable', 'string', 'max:1000'],
                'carrier' => ['nullable', 'string', 'max:120'], 'tracking_reference' => ['nullable', 'string', 'max:120'],
            ]);
            $this->orders->transition(new BusinessDataContext($context->membership, $branch), $order, $action, $data);
        });

        return back()->with('success', 'Order updated.');
    }

    public function transitionReturn(Request $request, Tenant $tenant, int $record, string $action, ?int $returnId = null): RedirectResponse
    {
        $financial = in_array($action, ['credit', 'refund'], true);
        $this->access->write($request, $financial ? 'collect' : 'fulfill', false, function (BusinessDataContext $context) use ($request, $record, $action, $returnId): void {
            $order = $this->access->orders($context)->lockForUpdate()->find($record) ?? abort(404);
            $branch = $context->tenant()->branches()->active()->find($order->branch_id) ?? abort(403);
            $data = $request->validate([
                'note' => ['required', 'string', 'max:500'],
                'restock' => ['sometimes', 'accepted'], 'tax_confirmed' => ['sometimes', 'accepted'],
                'confirmed' => [$action === 'refund' ? 'required' : 'sometimes', 'accepted'],
                ...($action === 'refund' ? [
                    'request_key' => [$returnId ? 'required' : 'sometimes', 'uuid'],
                    'amount' => [$returnId ? 'required' : 'sometimes'], 'payment_id' => [$returnId ? 'required' : 'sometimes', 'integer', 'min:1'],
                    'reference' => ['nullable', 'string', OnlinePayments::REFERENCE],
                ] : []),
            ]);
            $this->returns->transition(new BusinessDataContext($context->membership, $branch), $order, $action, $data, $returnId);
        });

        return back()->with('success', 'Return updated.');
    }

    public function invoice(Request $request, Tenant $tenant, int $record, BillingDocuments $documents): Response
    {
        $order = $this->access->orders($this->access->context($request, 'read'))->find($record) ?? abort(404);
        $invoice = SalesInvoice::query()->where('tenant_id', $tenant->id)->where('branch_id', $order->branch_id)
            ->where('status', 'issued')->findOrFail($order->invoice_id);

        return $documents->render($invoice, 'pdf');
    }

    public function export(Request $request, Tenant $tenant): StreamedResponse
    {
        $context = $this->access->context($request, 'read');
        $query = $this->reports->ledger($this->filtered($request, $context), $tenant->id);

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Order', 'Placed at', 'Status', 'Payment method', 'Payment status', 'Fulfillment', 'Branch', 'Warehouse',
                'Customer ID', 'Order value INR', 'Shipping INR', 'Coupon', 'Invoice', 'Net collected INR', 'Credits INR',
                'Balance INR', 'Return requests', 'Refund INR', 'Pending payment claims INR', 'Confirmed manual receipts INR',
                'Advances received INR', 'Advances applied INR', 'Advances refunded INR', 'Advance balance INR',
                'Remaining order balance INR', 'Active hold milliunits', 'Released hold milliunits',
                'Consumed hold milliunits', 'Stock sold milliunits', 'Issued invoice total INR', 'Net sales before GST INR'], escape: '');
            foreach ($query->lazyById(200, 'online_orders.id', 'id') as $order) {
                $snapshot = $this->stores->decode($order->snapshot);
                fputcsv($stream, array_map(fn ($value) => CsvCell::protect($value), [
                    $order->number, $order->created_at, $order->status, $order->payment_method, $order->payment_status, $order->fulfillment_status,
                    $order->branch_id, $order->warehouse_id, $order->customer_id, BillingAmounts::format($order->total_minor),
                    BillingAmounts::format($order->shipping_minor), $snapshot['coupon_code'] ?? '', $order->invoice_number ?? '',
                    BillingAmounts::format($order->paid_minor), BillingAmounts::format($order->credited_minor), BillingAmounts::format($order->balance_minor),
                    $order->return_count, BillingAmounts::format($order->refund_minor), BillingAmounts::format($order->pending_minor),
                    BillingAmounts::format($order->confirmed_minor), BillingAmounts::format($order->received_advance_minor),
                    BillingAmounts::format($order->applied_advance_minor), BillingAmounts::format($order->advance_refund_minor),
                    BillingAmounts::format($order->advance_balance_minor), BillingAmounts::format($order->remaining_minor),
                    $order->active_milli, $order->released_milli, $order->consumed_milli, $order->sold_milli,
                    BillingAmounts::format($order->invoice_total_minor), BillingAmounts::format($order->sales_value),
                ]), escape: '');
            }
            fclose($stream);
        }, 'online-orders.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function filtered(Request $request, BusinessDataContext $context): Builder
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(['placed', 'confirmed', 'completed', 'cancelled', 'expired'])],
            'payment_method' => ['nullable', Rule::in(array_keys(Storefront::PAYMENTS))],
            'branch_id' => ['nullable', 'integer', 'min:1'], 'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'], 'item_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->access->orders($context);
        foreach (['status', 'payment_method', 'branch_id', 'warehouse_id', 'customer_id'] as $column) {
            if (isset($data[$column])) {
                $query->where('online_orders.'.$column, $data[$column]);
            }
        }
        if (isset($data['from'])) {
            $query->where('online_orders.created_at', '>=', Carbon::parse($data['from'], Gst::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone')));
        }
        if (isset($data['to'])) {
            $query->where('online_orders.created_at', '<', Carbon::parse($data['to'], Gst::TIMEZONE)->addDay()->startOfDay()->setTimezone(config('app.timezone')));
        }
        if (isset($data['search'])) {
            $query->whereRaw("online_orders.number like ? escape '!'", [PosCatalog::pattern($data['search'])]);
        }
        if (isset($data['item_id'])) {
            $query->whereExists(fn ($items) => $items->selectRaw('1')->from('online_order_lines')->whereColumn('online_order_lines.order_id', 'online_orders.id')
                ->where('online_order_lines.item_id', $data['item_id']));
        }

        return $query;
    }
}
