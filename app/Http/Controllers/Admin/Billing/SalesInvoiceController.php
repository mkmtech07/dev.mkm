<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Billing\SalesInvoice;
use App\Models\Quotations\Quotation;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\Gst;
use App\Services\Billing\SalesInvoices;
use App\Services\BusinessDataContext;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\SalesStock;
use App\Services\Pos\PosAccess;
use App\Services\Quotations\QuotationAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SalesInvoiceController extends Controller
{
    public function __construct(private readonly BillingAccess $access, private readonly SalesInvoices $invoices) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'invoices');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['draft', 'issued'])],
            'payment_status' => ['nullable', Rule::in(['unpaid', 'partial', 'paid'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $query = $this->access->visibleSales($context, SalesInvoice::class, 'id')->with('branch:id,name');
        if (isset($filters['search'])) {
            $pattern = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $recipientName = $query->getQuery()->getGrammar()->wrap('recipient->name');
            $query->where(fn (Builder $rows) => $rows->whereRaw("number like ? escape '!'", [$pattern])
                ->orWhereRaw("draft_key like ? escape '!'", [$pattern])->orWhereRaw("$recipientName like ? escape '!'", [$pattern]));
        }
        $invoices = $query->when(isset($filters['status']), fn ($rows) => $rows->where('status', $filters['status']))
            ->when(isset($filters['payment_status']), fn ($rows) => $rows->where('status', 'issued')->where('payment_status', $filters['payment_status']))
            ->when(isset($filters['from']), fn ($rows) => $rows->whereDate('invoice_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($rows) => $rows->whereDate('invoice_date', '<=', $filters['to']))
            ->latest('invoice_date')->latest('id')->paginate(20)->withQueryString();
        $canCreate = $context->branch && $this->access->allows($context, 'write_invoice');

        return view('admin.business.billing.invoices.index', compact('tenant', 'invoices', 'filters', 'canCreate'));
    }

    public function create(Request $request, Tenant $tenant, BillingProfiles $profiles): View
    {
        return $this->form($tenant, $this->access->context($request, 'write_invoice'), $profiles);
    }

    public function edit(Request $request, Tenant $tenant, int $invoice, BillingProfiles $profiles): View
    {
        $context = $this->access->context($request, 'write_invoice');
        $context->requireBranch();
        $invoice = $context->branchRecords(SalesInvoice::class)->findOrFail($invoice);
        abort_unless($invoice->status === 'draft' && ! $invoice->quotation_terms, 403);

        return $this->form($tenant, $context, $profiles, $invoice->load('lines'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        return $this->save($request, $tenant);
    }

    public function update(Request $request, Tenant $tenant, int $invoice): RedirectResponse
    {
        return $this->save($request, $tenant, $invoice);
    }

    public function show(Request $request, Tenant $tenant, int $invoice, InventoryAccess $inventory, SalesStock $stock): View
    {
        $context = $this->access->context($request, 'invoices');
        $canReadCredits = $this->access->allows($context, 'credits');
        $invoice = $this->access->visibleSales($context, SalesInvoice::class, 'id')
            ->with(['lines', 'payments.reversal', ...($canReadCredits ? ['credits.lines'] : [])])->findOrFail($invoice);
        $posAccess = app(PosAccess::class);
        $posId = $posAccess->records($context, 'pos_transactions')->where('invoice_id', $invoice->id)->value('id');
        $posLink = $posId && $posAccess->enabled($context)
            && $posAccess->cashierRecords($context, 'pos_transactions')->where('id', $posId)->exists();
        $documentAllowed = ! $posId || $this->access->posDocumentAllowed($context, $invoice);
        $storeAccess = app(\App\Services\Ecommerce\StoreAccess::class);
        $sourceOrderId = $storeAccess->allows($context, 'read') ? $storeAccess->orders($context)->where('invoice_id', $invoice->id)->value('id') : null;
        $sourceQuoteId = $invoice->quotation_terms && app(QuotationAccess::class)->allows($context, 'read')
            ? $context->branchRecords(Quotation::class, includeInactiveForBusinessWide: true)->where('invoice_id', $invoice->id)->value('id') : null;
        $abilities = [];
        foreach (['write_invoice', 'payments', 'credits', 'reverse'] as $ability) {
            $abilities[$ability] = $context->branch && $this->access->allows($context, $ability);
        }
        if ($posId || $sourceOrderId) {
            $abilities['payments'] = $abilities['credits'] = $abilities['reverse'] = false;
        }

        $issueWithStock = false;
        $stockWarehouses = $restockLines = $salesReturns = collect();
        if ($context->branch && $inventory->enabled($context)) {
            $issueWithStock = $invoice->status === 'draft' && $abilities['write_invoice'] && $invoice->lines()->whereIn(
                'item_id', $context->businessRecords(BillingItem::class)->where('track_inventory', true)->where('type', 'product')->select('billing_items.id'),
            )->exists();
            if (! $posId && ! $sourceOrderId && $invoice->status === 'issued' && $inventory->allows($context, 'operate')) {
                $sold = $stock->sold($context, $invoice->id)->get()->keyBy('reference_line_id');
                $salesReturns = $inventory->records($context, 'inventory_sales_returns')->where('invoice_id', $invoice->id)->latest('id')->get();
                $returned = DB::table('inventory_sales_return_lines')->whereIn('return_id', $salesReturns->pluck('id'))
                    ->groupBy('invoice_line_id')->selectRaw('invoice_line_id, SUM(quantity_milli) as quantity')->pluck('quantity', 'invoice_line_id');
                $restockLines = $invoice->lines->mapWithKeys(fn ($line) => [$line->id => [
                    'name' => $line->item_snapshot['name'], 'unit' => $line->item_snapshot['unit'],
                    'remaining' => -($sold->get($line->id)?->quantity_milli ?? 0) - $returned->get($line->id, 0),
                ]])->filter(fn ($line) => $line['remaining'] > 0);
            }
            if ($issueWithStock || $restockLines->isNotEmpty()) {
                $stockWarehouses = $inventory->records($context, 'inventory_warehouses')->where('active', true)->orderByDesc('is_default')->orderBy('name')
                    ->get(['id', 'name', 'is_default']);
            }
        }

        return view('admin.business.billing.invoices.show', compact('tenant', 'invoice', 'abilities', 'canReadCredits',
            'issueWithStock', 'stockWarehouses', 'restockLines', 'salesReturns', 'posId', 'posLink', 'documentAllowed', 'sourceQuoteId', 'sourceOrderId'));
    }

    public function issue(Request $request, Tenant $tenant, int $invoice): RedirectResponse
    {
        $warehouse = $request->validate(['warehouse_id' => ['nullable', 'integer', 'min:1']])['warehouse_id'] ?? null;
        $invoice = $this->access->write($request, 'write_invoice', true, fn (BusinessDataContext $context) => $this->invoices->issue(
            $context, $context->branchRecords(SalesInvoice::class)->lockForUpdate()->findOrFail($invoice), $warehouse,
        ));

        return to_route('admin.business.billing.invoices.show', [$tenant, $invoice])->with('success', 'Invoice issued.');
    }

    public function document(Request $request, Tenant $tenant, int $invoice, string $format, BillingDocuments $documents): Response
    {
        $context = $this->access->context($request, 'invoices');
        $invoice = $this->access->visibleSales($context, SalesInvoice::class, 'id')->findOrFail($invoice);
        abort_if(! $this->access->posDocumentAllowed($context, $invoice)
            && DB::table('pos_transactions')->where('invoice_id', $invoice->id)->exists(), 403, 'Ask an authorized manager to print this invoice.');

        return $documents->render($invoice, $format);
    }

    private function save(Request $request, Tenant $tenant, ?int $id = null): RedirectResponse
    {
        $invoice = $this->access->write($request, 'write_invoice', true, function (BusinessDataContext $context) use ($id, $request): SalesInvoice {
            $invoice = $id ? $context->branchRecords(SalesInvoice::class)->lockForUpdate()->findOrFail($id) : null;

            return $this->invoices->saveDraft($context, $this->draftData($request, $id !== null), $invoice);
        });

        return to_route('admin.business.billing.invoices.show', [$tenant, $invoice])->with('success', 'Invoice draft saved.');
    }

    private function draftData(Request $request, bool $editing): array
    {
        return $request->validate([
            'branch_id' => ['required', 'integer'], 'draft_key' => [$editing ? 'nullable' : 'required', 'uuid'],
            'customer_id' => ['nullable', 'integer', 'min:1'], 'recipient_name' => ['nullable', 'string', 'max:255'],
            'recipient_address' => ['nullable', 'string', 'max:500'], 'delivery_address' => ['nullable', 'string', 'max:500'],
            'invoice_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2017-07-01', 'before_or_equal:'.today(Gst::TIMEZONE)->toDateString()],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:invoice_date'],
            'place_of_supply' => ['required', 'string', Rule::in(array_keys(Gst::STATES))], 'supply_type' => ['sometimes', Rule::in(['domestic'])],
            'reverse_charge' => ['prohibited'], 'cess' => ['prohibited'],
            'notes' => ['nullable', 'string', 'max:2000'], 'payment_terms' => ['nullable', 'string', 'max:1000'], 'rounding' => ['nullable'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'], 'lines.*' => ['array'], 'lines.*.item_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required'], 'lines.*.unit_price' => ['nullable'],
            'lines.*.discount_type' => ['required', Rule::in(['none', 'fixed', 'percent'])], 'lines.*.discount' => ['nullable'],
        ]);
    }

    private function form(Tenant $tenant, BusinessDataContext $context, BillingProfiles $profiles, ?SalesInvoice $invoice = null): View
    {
        $branch = $context->requireBranch();
        $supplier = null;
        $profileError = null;
        try {
            $supplier = $profiles->forBranch($context);
        } catch (ValidationException $exception) {
            $profileError = $exception->validator->errors()->first('billing_profile');
        }
        $items = $context->businessRecords(BillingItem::class)->where('active', true)->orderBy('name')
            ->get(['id', 'code', 'name', 'unit', 'selling_minor', 'tax_class', 'tax_bps', 'tax_inclusive']);
        $customers = $context->businessRecords(TenantCustomer::class)->where('status', TenantCustomer::ACTIVE)->orderBy('name')->get(['id', 'name', 'code']);
        $draftKey = $invoice?->draft_key ?? (string) Str::uuid();
        $canConfigure = $this->access->allows($context, 'settings');

        return view('admin.business.billing.invoices.form', compact('tenant', 'invoice', 'branch', 'supplier', 'profileError', 'items', 'customers', 'draftKey', 'canConfigure'));
    }
}
