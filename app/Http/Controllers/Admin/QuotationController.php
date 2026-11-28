<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Billing\SalesInvoice;
use App\Models\Quotations\Quotation;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\BillingProfiles;
use App\Services\Billing\CommercialSnapshot;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Services\CustomerRecords;
use App\Services\Crm\CrmQuotes;
use App\Services\Inventory\InventoryAccess;
use App\Services\ModuleEntitlements;
use App\Services\Quotations\QuotationAccess;
use App\Services\Quotations\QuotationReports;
use App\Services\Quotations\QuotationWorkflow;
use App\Support\CsvCell;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuotationController extends Controller
{
    public function __construct(private readonly QuotationAccess $access, private readonly QuotationWorkflow $workflow,
        private readonly QuotationReports $reports) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'read');
        $filters = $this->filters($request);
        $records = $this->reports->records($context, $filters)->with('branch:id,name', 'salesperson:id,name')
            ->latest('quotation_date')->latest('id')->paginate(25)->withQueryString();
        $canManage = $context->branch && $this->access->allows($context, 'manage', true);

        return view('admin.business.quotations.index', [
            ...$this->filterOptions($context, $filters), 'tenant' => $tenant, 'filters' => $filters, 'records' => $records, 'canManage' => $canManage,
        ]);
    }

    public function show(Request $request, Tenant $tenant, int $quotation): View
    {
        $context = $this->access->context($request, 'read');
        $quote = $this->record($context, $quotation)->load('lines', 'salesperson:id,name');
        $canManage = $context->branch && $this->access->allows($context, 'manage', true);
        $canConvert = $context->branch && $this->access->allows($context, 'convert', true);
        $history = DB::table('quotation_events')->where('quotation_id', $quote->id)->join('users', 'users.id', '=', 'quotation_events.actor_id')
            ->select('quotation_events.*', 'users.name as actor')->orderByDesc('quotation_events.id')->paginate(20);
        $revisions = $context->branchRecords(Quotation::class, includeInactiveForBusinessWide: true)
            ->where(fn (Builder $rows) => $rows->whereKey($quote->original_id ?? $quote->id)->orWhere('original_id', $quote->original_id ?? $quote->id))
            ->orderBy('revision_number')->get(['id', 'revision_number', 'number', 'status', 'valid_until']);
        $invoice = $quote->invoice_id ? $context->branchRecords(SalesInvoice::class, includeInactiveForBusinessWide: true)
            ->find($quote->invoice_id, ['id', 'number', 'status', 'quotation_terms']) : null;

        return view('admin.business.quotations.show', compact('tenant', 'quote', 'invoice', 'history', 'revisions', 'canManage', 'canConvert'));
    }

    public function form(Request $request, Tenant $tenant, BillingProfiles $profiles, ?int $quotation = null): View
    {
        $context = $this->access->context($request, 'manage');
        $branch = $context->requireBranch();
        $quote = $quotation ? $this->record($context, $quotation)->load('lines') : null;
        abort_if($quote && $quote->status !== 'draft', 403);
        $settings = $this->workflow->settings($context);
        $today = today(Gst::TIMEZONE);
        $profile = null;
        $profileError = null;
        try {
            $profile = $profiles->effectiveProfile($context);
        } catch (ValidationException $error) {
            $profileError = $error->validator->errors()->first();
        }
        $defaults = [
            ...$settings, 'draft_key' => (string) Str::uuid(), 'quotation_date' => $today->toDateString(),
            'valid_until' => $today->copy()->addDays($settings['validity_days'])->toDateString(),
            'place_of_supply' => $profile?->details['state_code'],
            'payment_terms' => $settings['payment_terms'] ?? $profile?->details['payment_terms'] ?? null,
            'signatory' => $settings['signatory'] ?? $profile?->details['signatory'] ?? null,
            'rounding' => '0.00',
        ];
        if ($quote) {
            $defaults = [...$defaults, ...$quote->only(['draft_key', 'version', 'customer_id', 'title', 'subject', 'place_of_supply', ...array_keys(QuotationWorkflow::TEXT_LIMITS)]),
                ...$quote->address_overrides, 'quotation_date' => $quote->quotation_date->toDateString(), 'valid_until' => $quote->valid_until->toDateString(),
                'delivery_date' => $quote->delivery_date?->toDateString(), 'rounding' => BillingAmounts::format($quote->rounding_minor)];
        }
        $customers = $context->businessRecords(TenantCustomer::class);
        $relationship = $quote ? null : $request->validate(['crm_opportunity_id' => 'nullable|integer|min:1'])['crm_opportunity_id'] ?? null;
        $origin = $relationship ? app(CrmQuotes::class)->origin($context, $relationship) : null;
        if ($origin) {
            $defaults['subject'] = $origin->name;
        }
        $selectedId = $request->session()->getOldInput('customer_id', $quote?->customer_id ?? $origin?->customer_id);
        $customer = is_numeric($selectedId) ? $customers->find($selectedId, ['id', 'code', 'name']) : null;
        $prefillItem = $origin?->catalog_item_id ? $context->businessRecords(BillingItem::class)->where('active', true)->find($origin->catalog_item_id) : null;
        $lines = old('lines', $quote ? CommercialSnapshot::lineInputs($quote->lines) : ($prefillItem
            ? [['item_id' => $prefillItem->id, 'quantity' => '1.000', 'unit_price' => BillingAmounts::format($prefillItem->selling_minor), 'discount_type' => 'none', 'discount' => '0.00']] : []));
        $lines = is_array($lines) ? array_values(array_filter($lines, fn ($line) => is_array($line)
            && count(array_filter($line, fn ($value) => $value === null || is_scalar($value))) === count($line))) : [];
        $itemIds = collect($lines)->pluck('item_id')->filter(fn ($id) => is_numeric($id));
        $catalog = $context->businessRecords(BillingItem::class)->whereIn('id', $itemIds)->get(['id', 'name', 'code', 'selling_minor', 'unit'])->keyBy('id');
        $states = Gst::STATES;

        return view('admin.business.quotations.form', compact('tenant', 'branch', 'quote', 'profile', 'profileError', 'defaults', 'customer', 'lines', 'catalog', 'states', 'origin'));
    }

    public function save(Request $request, Tenant $tenant, ?int $quotation = null): RedirectResponse
    {
        $quote = $this->access->write($request, 'manage', function (BusinessDataContext $context) use ($request, $quotation) {
            $data = $request->validate([
                ...$this->calculationRules(), 'subject' => 'nullable|string|max:255', 'title' => 'sometimes|required|in:Quotation,Estimate',
                'quotation_date' => 'required|date_format:Y-m-d|after_or_equal:2017-07-01|before_or_equal:'.today(Gst::TIMEZONE)->toDateString(),
                'valid_until' => 'required|date_format:Y-m-d|after_or_equal:quotation_date',
                'delivery_date' => 'nullable|date_format:Y-m-d|after_or_equal:quotation_date',
                'draft_key' => $quotation ? 'nullable|uuid' : 'required|uuid',
                'version' => $quotation ? 'required|integer|min:1' : 'nullable|integer|min:1', 'submit_action' => 'nullable|in:save,finalize',
                'crm_opportunity_id' => $quotation ? 'prohibited' : 'nullable|integer|min:1',
                ...$this->textRules(QuotationWorkflow::TEXT_LIMITS),
            ]);
            $record = $quotation ? $this->record($context, $quotation, true) : null;
            $crm = app(CrmQuotes::class);
            if ($record) {
                $crm->checkLinkedCustomer($record, (int) $data['customer_id']);
            }
            $quote = $this->workflow->save($context, $data, $record);
            if (isset($data['crm_opportunity_id'])) {
                $crm->link($context, $data['crm_opportunity_id'], $quote);
            }
            if (($data['submit_action'] ?? null) === 'finalize' && $quote->status === 'draft') {
                $this->workflow->finalize($context, $quote, $quote->version);
            }

            return $quote;
        });

        return to_route('admin.business.quotations.show', [$tenant, $quote])->with('success', 'Quotation saved.');
    }

    public function action(Request $request, Tenant $tenant, int $quotation, string $action): RedirectResponse
    {
        $result = $this->access->write($request, $action === 'convert' ? 'convert' : 'manage',
            function (BusinessDataContext $context) use ($request, $quotation, $action) {
                $quote = $this->record($context, $quotation, true);
                return match ($action) {
                    'finalize' => $this->workflow->finalize($context, $quote, (int) $request->validate(['version' => 'required|integer|min:1'])['version']),
                    'duplicate', 'revise' => $this->workflow->copy($context, $quote, $request->validate(['draft_key' => 'required|uuid'])['draft_key'],
                        $action === 'revise' ? $request->validate(['reason' => 'required|string|max:500'])['reason'] : null),
                    'convert' => $this->workflow->convert($context, $quote),
                    default => $this->workflow->change($context, $quote, $action, $request->validate([
                        'reason' => in_array($action, ['reject', 'cancel'], true) ? 'required|string|max:500' : 'nullable|string|max:500',
                        'recipient' => 'nullable|string|max:160', 'reference' => 'nullable|string|max:160',
                    ])),
                };
            });
        if ($result instanceof SalesInvoice) {
            return to_route('admin.business.billing.invoices.show', [$tenant, $result])->with('success', 'Invoice draft available for review and issuance.');
        }
        if ($result instanceof Quotation) {
            return to_route('admin.business.quotations.'.($result->status === 'draft' ? 'edit' : 'show'), [$tenant, $result])
                ->with('success', 'Quotation copy available.');
        }

        return to_route('admin.business.quotations.show', [$tenant, $quotation])->with('success', 'Quotation status saved.');
    }

    public function document(Request $request, Tenant $tenant, int $quotation, string $format, BillingProfiles $profiles,
        BillingDocuments $documents): Response
    {
        $context = $this->access->context($request, 'read');
        $quote = $this->record($context, $quotation)->load('lines');
        $logo = $profiles->logo($tenant->id, $quote->supplier['logo_path'] ?? null);
        $html = view('admin.business.quotations.document', compact('quote', 'logo', 'format'))->render();

        return $documents->renderHtml($html, $format, 'quotation-'.$quote->id);
    }

    public function preview(Request $request, Tenant $tenant): JsonResponse
    {
        $context = $this->access->context($request, 'manage');
        abort_unless((int) $request->validate(['branch_id' => 'required|integer|min:1'])['branch_id'] === $context->requireBranch()->id, 403);
        $quote = $this->workflow->preview($context, $request->validate($this->calculationRules()));
        $totals = [
            ...Arr::only($quote, [...BillingAmounts::COMPONENTS, 'rounding_minor']),
            'tax_total_minor' => $quote['cgst_minor'] + $quote['sgst_minor'] + $quote['utgst_minor'] + $quote['igst_minor'],
        ];

        return response()->json([
            'totals' => $totals, 'display_totals' => array_map(BillingAmounts::format(...), $totals),
            'lines' => array_map(fn ($line) => [
                ...Arr::only($line, ['total_minor', 'unit_price_minor', 'tax_bps']), 'display_total' => BillingAmounts::format($line['total_minor']),
            ], $quote['lines']),
        ]);
    }

    public function lookup(Request $request, Tenant $tenant, string $directory, InventoryAccess $inventory): JsonResponse
    {
        $context = $this->access->context($request, 'manage');
        $branch = $context->requireBranch();
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:100000',
            'branch_id' => 'nullable|integer|min:1']);
        abort_unless((int) ($data['branch_id'] ?? $branch->id) === $branch->id, 403);
        $q = $data['q'] ?? '';
        $pattern = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        if ($directory === 'items') {
            $query = $context->businessRecords(BillingItem::class)->where('billing_items.active', true)
                ->select(['billing_items.id', 'code', 'name', 'unit', 'description', 'hsn_sac', 'selling_minor', 'tax_bps', 'tax_inclusive']);
            if ($inventory->enabled($context) && $inventory->allows($context, 'stock')) {
                $stock = $inventory->records($context, 'inventory_balances')
                    ->join('inventory_warehouses', 'inventory_balances.warehouse_id', '=', 'inventory_warehouses.id')
                    ->where('inventory_warehouses.active', true)->whereColumn('inventory_balances.item_id', 'billing_items.id')
                    ->selectRaw('COALESCE(SUM(inventory_balances.quantity_milli), 0)');
                $query->selectRaw('CASE WHEN billing_items.track_inventory THEN ('.$stock->toSql().') ELSE NULL END as available_milli', $stock->getBindings());
            }
            $query->when($q !== '', fn ($rows) => $rows->where(fn ($search) => $search->whereRaw("name like ? escape '!'", [$pattern])
                ->orWhereRaw("code like ? escape '!'", [$pattern])->orWhere('barcode', $q)));
        } else {
            $digits = preg_match('/\A[+0-9(). \-]+\z/', $q) ? preg_replace('/\D/', '', $q) : '';
            $query = $context->businessRecords(TenantCustomer::class)->where('status', TenantCustomer::ACTIVE)
                ->select(['id', 'name', 'code', 'mobile'])->when($q !== '',
                    fn ($rows) => $rows->where(fn ($search) => $search->whereRaw("name like ? escape '!'", [$pattern])
                        ->orWhereRaw("code like ? escape '!'", [$pattern])->when($digits !== '', fn ($phones) => $phones->orWhere('mobile', 'like', "%$digits%"))));
        }
        $data = $query->orderBy('name')->orderBy('id')->simplePaginate(15);

        return response()->json(['items' => $data->items(), 'more' => $data->hasMorePages()]);
    }

    public function createCustomer(Request $request, Tenant $tenant, CustomerRecords $customers, ModuleEntitlements $modules): JsonResponse
    {
        $customer = $this->access->write($request, 'manage', fn (BusinessDataContext $context) =>
            $customers->create($request, $context, $modules->forContext($context)['customers']['limit'], checkDuplicateContact: true));

        return response()->json($customer->only(['id', 'name', 'code', 'mobile']), 201);
    }

    public function settings(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'settings');

        return view('admin.business.quotations.settings', ['tenant' => $tenant, 'settings' => $this->workflow->settings($context)]);
    }

    public function saveSettings(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'settings', function (BusinessDataContext $context) use ($request): void {
            $data = $request->validate([
                'validity_days' => 'required|integer|min:1|max:365', 'series' => 'nullable|string|regex:/\A[A-Za-z0-9]{1,4}\z/',
                'title' => 'required|in:Quotation,Estimate', ...$this->textRules(Arr::except(QuotationWorkflow::TEXT_LIMITS, ['internal_notes'])),
            ]);
            $columns = ['validity_days', 'series', 'title', ...array_keys(Arr::except(QuotationWorkflow::TEXT_LIMITS, ['internal_notes'])), 'updated_by', 'updated_at'];
            DB::table('quotation_settings')->upsert([[
                ...array_fill_keys($columns, null), ...$data, 'series' => strtoupper($data['series'] ?? ''),
                'tenant_id' => $context->tenant()->id, 'updated_by' => $context->membership->user_id, 'updated_at' => now(), 'created_at' => now(),
            ]], ['tenant_id'], $columns);
        }, branchWrite: false);

        return to_route('admin.business.quotations.settings', $tenant)->with('success', 'Quotation settings saved.');
    }

    public function report(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'reports');
        $filters = $this->filters($request, reporting: true);
        $scope = $this->reports->opportunities($this->reports->records($context, $filters));
        $report = $this->reports->totals($scope);
        $groups = collect(['Customer', 'Branch', 'Salesperson'])->mapWithKeys(fn ($group) => [$group => $this->reports->breakdown($scope, $group)]);

        return view('admin.business.quotations.reports', [
            ...$this->filterOptions($context, $filters, reporting: true), 'tenant' => $tenant, 'filters' => $filters, 'report' => $report, 'groups' => $groups,
        ]);
    }

    public function export(Request $request, Tenant $tenant): StreamedResponse
    {
        $context = $this->access->context($request, 'reports');
        $filters = $this->filters($request, reporting: true);
        $scope = $this->reports->opportunities($this->reports->records($context, $filters))->with('branch:id,name', 'salesperson:id,name');

        return response()->streamDownload(function () use ($scope): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            $row = fn (array $fields) => fputcsv($stream, array_map(CsvCell::protect(...), $fields), ',', '"', '');
            $row(['Quotation', 'Revision', 'Date', 'Valid until', 'Status', 'Subject', 'Customer', 'Branch', 'Salesperson', 'Value (INR)']);
            foreach ($scope->lazyById(200, 'quotations.id', 'id') as $quote) {
                $row([$quote->reference(), $quote->revision_number, $quote->quotation_date->toDateString(), $quote->valid_until->toDateString(),
                    $quote->effectiveStatus(), $quote->subject, $quote->recipient['name'], $quote->branch->name, $quote->salesperson->name,
                    BillingAmounts::format($quote->total_minor)]);
            }
            fclose($stream);
        }, 'quotations.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function record(BusinessDataContext $context, int $id, bool $lock = false): Quotation
    {
        return $context->branchRecords(Quotation::class, includeInactiveForBusinessWide: ! $lock)
            ->when($lock, fn (Builder $rows) => $rows->lockForUpdate())->findOrFail($id);
    }

    private function filters(Request $request, bool $reporting = false): array
    {
        return $request->validate([
            'search' => 'nullable|string|max:100', 'branch' => 'nullable|integer|min:1', 'customer_id' => 'nullable|integer|min:1', 'customer_code' => 'nullable|string|max:60',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'status' => ['nullable', Rule::in($reporting ? array_diff(Quotation::STATUSES, ['superseded']) : Quotation::STATUSES)],
        ]);
    }

    private function filterOptions(BusinessDataContext $context, array $filters, bool $reporting = false): array
    {
        $branches = $context->branch ? collect([$context->branch->id => $context->branch->name])
            : $context->tenant()->branches()->orderBy('name')->pluck('name', 'id');
        $selection = isset($filters['customer_id']) ? $context->businessRecords(TenantCustomer::class)->find($filters['customer_id'], ['id', 'code', 'name']) : null;

        return ['branches' => $branches, 'customerSelection' => $selection,
            'statuses' => $reporting ? array_diff(Quotation::STATUSES, ['superseded']) : Quotation::STATUSES];
    }

    private function calculationRules(): array
    {
        return [
            'customer_id' => 'required|integer|min:1', 'billing_profile_id' => 'nullable|integer|min:1',
            'recipient_address' => 'nullable|string|max:500', 'delivery_address' => 'nullable|string|max:500',
            'place_of_supply' => ['required', 'string', Rule::in(array_keys(Gst::STATES))], 'rounding' => 'nullable',
            'lines' => 'required|array|list|min:1|max:100', 'lines.*' => 'array:item_id,quantity,unit_price,discount_type,discount',
            'lines.*.item_id' => 'required|integer|min:1', 'lines.*.quantity' => 'required', 'lines.*.unit_price' => 'nullable',
            'lines.*.discount_type' => 'required|in:none,fixed,percent', 'lines.*.discount' => 'nullable',
        ];
    }

    private function textRules(array $limits): array
    {
        return array_map(fn (int $limit) => 'nullable|string|max:'.$limit, $limits);
    }
}
