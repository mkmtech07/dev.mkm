<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Tenant;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\PurchaseAccounts;
use App\Services\Inventory\PurchaseOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public const SECTIONS = ['orders' => 'Purchase orders', 'receipts' => 'Goods receipts', 'invoices' => 'Purchase invoices',
        'payments' => 'Supplier payments', 'returns' => 'Purchase returns'];

    public function __construct(private readonly InventoryAccess $access, private readonly PurchaseOrders $orders, private readonly PurchaseAccounts $accounts) {}

    public function index(Request $request, Tenant $tenant, string $section, ?int $record = null): View
    {
        $financeSection = in_array($section, ['invoices', 'payments'], true);
        $context = $this->access->context($request, $financeSection ? 'finance' : 'suppliers', 'purchases');
        $finance = $this->access->allows($context, 'finance');
        $canWrite = $context->branch && $this->access->allows($context, $financeSection ? 'finance' : 'orders');
        $table = 'purchase_'.$section;
        $query = $this->access->records($context, $table);
        $entry = $record ? (clone $query)->find($record) : null;
        abort_if($record && ! $entry, 404);
        $rows = $query->join('inventory_warehouses as w', 'w.id', '=', $table.'.warehouse_id')
            ->latest($table.'.id')->paginate(20, [$table.'.*', 'w.name as warehouse']);
        if ($entry) {
            $entry->warehouse = $this->access->records($context, 'inventory_warehouses')->where('id', $entry->warehouse_id)->value('name');
        }
        $lines = $entry ? $this->lines($section, $entry->id) : collect();
        $related = $entry ? $this->related($context, $section, $entry, $finance) : [];
        $suppliers = $warehouses = $items = collect();
        if ($canWrite && ! $entry && in_array($section, ['orders', 'invoices'], true)) {
            $suppliers = $this->access->records($context, 'purchase_suppliers', false)->where('active', true)->orderBy('name')->get(['id', 'code', 'name']);
            $warehouses = $this->access->records($context, 'inventory_warehouses')->where('active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']);
            $items = $context->businessRecords(BillingItem::class)->where('active', true)->where('track_inventory', $section === 'orders')
                ->orderBy('name')->get(['id', 'name', 'code', 'unit', 'tax_bps']);
        }
        $receipts = $canWrite && $section === 'invoices' && ! $entry
            ? $this->access->records($context, 'purchase_receipts')->whereNotIn('id', DB::table('purchase_invoices')->whereNotNull('receipt_id')->select('receipt_id'))
                ->latest('id')->get(['id', 'number']) : collect();
        $today = today(Gst::TIMEZONE)->toDateString();

        return view('admin.business.inventory.purchases', compact('tenant', 'section', 'finance', 'canWrite', 'entry', 'rows', 'lines',
            'related', 'suppliers', 'warehouses', 'items', 'receipts', 'today') + ['title' => self::SECTIONS[$section]]);
    }

    public function order(Request $request, Tenant $tenant): RedirectResponse
    {
        $id = $this->access->write($request, 'orders', fn (BusinessDataContext $context) => $this->orders->draft($context, $request->validate([
            ...$this->commonRules(), ...$this->pricedRules(), 'expected_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.today(Gst::TIMEZONE)->toDateString()],
            'payment_terms' => ['nullable', 'string', 'max:500'],
        ])), 'purchases');

        return $this->show($tenant, 'orders', $id, 'Purchase order saved.');
    }

    public function orderAction(Request $request, Tenant $tenant, int $record, string $action): RedirectResponse
    {
        $this->access->write($request, 'orders', fn (BusinessDataContext $context) => $this->orders->change($context, $record, $action), 'purchases');

        return $this->show($tenant, 'orders', $record, 'Purchase order updated.');
    }

    public function receive(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $id = $this->access->write($request, 'orders', fn (BusinessDataContext $context) => $this->orders->receive($context, $record,
            $request->validate([...$this->commonRules(), ...$this->quantityRules()])), 'purchases');

        return $this->show($tenant, 'receipts', $id, 'Goods receipt posted.');
    }

    public function invoice(Request $request, Tenant $tenant): RedirectResponse
    {
        $id = $this->access->write($request, 'finance', function (BusinessDataContext $context) use ($request) {
            $data = $request->validate([
                ...$this->commonRules(), 'receipt_id' => ['nullable', 'integer', 'min:1'],
                'supplier_reference' => ['required', 'string', 'max:120'],
                'invoice_date' => $this->dateRules(),
            ]);
            if (! isset($data['receipt_id'])) {
                $data += $request->validate($this->pricedRules());
            }

            return $this->accounts->invoice($context, $data);
        }, 'purchases');

        return $this->show($tenant, 'invoices', $id, 'Purchase invoice recorded.');
    }

    public function payment(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'finance', fn (BusinessDataContext $context) => $this->accounts->payment($context, $record, $request->validate([
            ...$this->commonRules(), 'amount' => ['required'], 'paid_on' => $this->dateRules(),
            'method' => ['required', Rule::in(['cash', 'upi', 'card', 'bank_transfer', 'cheque', 'other'])],
            'reference' => ['nullable', 'string', 'max:120'],
        ])), 'purchases');

        return $this->show($tenant, 'invoices', $record, 'Supplier payment recorded.');
    }

    public function returnGoods(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $id = $this->access->write($request, 'orders', fn (BusinessDataContext $context) => $this->accounts->returnGoods($context, $record,
            $request->validate([...$this->commonRules(), ...$this->quantityRules(), 'notes' => ['required', 'string', 'max:1000']])), 'purchases');

        return $this->show($tenant, 'returns', $id, 'Purchase return posted.');
    }

    public function print(Request $request, Tenant $tenant, int $record): View
    {
        $context = $this->access->context($request, 'finance', 'purchases');
        $invoice = $this->access->records($context, 'purchase_invoices')->where('purchase_invoices.id', $record)
            ->join('inventory_warehouses as w', 'w.id', '=', 'purchase_invoices.warehouse_id')
            ->join('tenant_branches as b', 'b.id', '=', 'purchase_invoices.branch_id')
            ->leftJoin('purchase_orders as po', 'po.id', '=', 'purchase_invoices.order_id')
            ->leftJoin('purchase_receipts as gr', 'gr.id', '=', 'purchase_invoices.receipt_id')
            ->first(['purchase_invoices.*', 'w.name as warehouse', 'b.name as branch', 'po.number as order_number', 'gr.number as receipt_number']);
        abort_unless($invoice, 404);

        return view('admin.business.inventory.purchase-print', ['tenant' => $tenant, 'invoice' => $invoice, 'lines' => $this->lines('invoices', $record)]);
    }

    private function lines(string $section, int $id): \Illuminate\Support\Collection
    {
        return match ($section) {
            'orders' => DB::table('purchase_order_lines')->where('order_id', $id)->orderBy('id')->get(),
            'invoices' => DB::table('purchase_invoice_lines')->where('invoice_id', $id)->orderBy('id')->get(),
            'receipts' => DB::table('purchase_receipt_lines as l')->join('purchase_order_lines as ol', 'ol.id', '=', 'l.order_line_id')
                ->where('l.receipt_id', $id)->orderBy('l.id')->select('l.*', 'ol.item_snapshot', 'ol.unit_price_minor', 'ol.tax_bps')
                ->selectSub(DB::table('purchase_return_lines')->whereColumn('receipt_line_id', 'l.id')->selectRaw('COALESCE(SUM(quantity_milli), 0)'), 'returned_milli')->get(),
            'returns' => DB::table('purchase_return_lines as l')->join('purchase_receipt_lines as rl', 'rl.id', '=', 'l.receipt_line_id')
                ->join('purchase_order_lines as ol', 'ol.id', '=', 'rl.order_line_id')
                ->where('l.return_id', $id)->orderBy('l.id')->get(['l.*', 'ol.item_snapshot', 'ol.unit_price_minor', 'ol.tax_bps']),
            default => collect(),
        };
    }

    private function related(BusinessDataContext $context, string $section, object $entry, bool $finance): array
    {
        $relations = match ($section) {
            'orders' => ['receipts' => ['order_id', $entry->id]],
            'receipts' => ['orders' => ['id', $entry->order_id], 'returns' => ['receipt_id', $entry->id],
                ...($finance ? ['invoices' => ['receipt_id', $entry->id]] : [])],
            'invoices' => ['receipts' => ['id', $entry->receipt_id], 'orders' => ['id', $entry->order_id], 'payments' => ['invoice_id', $entry->id],
                'returns' => ['invoice_id', $entry->id]],
            'payments' => ['invoices' => ['id', $entry->invoice_id]],
            'returns' => ['receipts' => ['id', $entry->receipt_id], ...($finance ? ['invoices' => ['id', $entry->invoice_id]] : [])],
        };

        return Arr::map($relations, fn ($link, $type) => $link[1] === null ? collect() : $this->access->records($context, 'purchase_'.$type)
            ->where($link[0], $link[1])->latest('id')->get(['id', 'number']));
    }

    private function commonRules(): array
    {
        return ['request_key' => ['required', 'uuid'], 'notes' => ['nullable', 'string', 'max:1000']];
    }

    private function pricedRules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', 'min:1'], 'supplier_id' => ['required', 'integer', 'min:1'],
            'place_of_supply' => ['required', 'string', Rule::in(array_keys(Gst::STATES))],
            'lines' => ['required', 'array', 'min:1', 'max:100'], 'lines.*.item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['required'], 'lines.*.unit_price' => ['required'],
            'lines.*.discount_type' => ['required', Rule::in(['none', 'fixed', 'percent'])],
            'lines.*.discount' => ['nullable'], 'lines.*.tax_inclusive' => ['sometimes', 'boolean'],
        ];
    }

    private function quantityRules(): array
    {
        return ['lines' => ['required', 'array', 'min:1', 'max:100'], 'lines.*.line_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['required']];
    }

    private function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'before_or_equal:'.today(Gst::TIMEZONE)->toDateString()];
    }

    private function show(Tenant $tenant, string $section, int $record, string $message): RedirectResponse
    {
        return to_route('admin.business.purchases.documents.show', [$tenant, $section, $record])->with('success', $message);
    }
}
