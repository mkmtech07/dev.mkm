<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Models\Billing\BillingItem;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Services\Billing\Gst;
use App\Services\Billing\BillingAccess;
use App\Services\BusinessDataContext;
use App\Services\CustomerRecords;
use App\Services\ModuleEntitlements;
use App\Services\Pos\PosAccess;
use App\Services\Pos\PosCatalog;
use App\Services\Pos\PosCheckout;
use App\Services\Pos\PosHolds;
use App\Services\Pos\Registers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SellingController extends Controller
{
    public function __construct(private readonly PosAccess $access, private readonly Registers $registers,
        private readonly PosCatalog $catalog, private readonly PosHolds $holds, private readonly PosCheckout $checkout) {}

    public function sell(Request $request, Tenant $tenant): View|RedirectResponse
    {
        $context = $this->access->context($request, 'operate');
        $shift = $context->branch ? $this->access->records($context, 'pos_shifts')
            ->where('open_cashier_id', $context->membership->user_id)->first() : null;
        if (! $shift) {
            return to_route('admin.business.pos.shifts.index', $tenant)->with('success', 'Select a branch and open your shift to start selling.');
        }
        $counter = $this->registers->availableCounters($context)->where('pos_counters.id', $shift->counter_id)->first();
        abort_unless($counter, 403, 'The counter or warehouse is unavailable. Reconcile your shift from Cashier shifts.');
        $canManage = $this->access->allows($context, 'manage');
        $categories = $context->businessRecords(BillingItem::class)->where('active', true)->whereNotNull('category')
            ->distinct()->orderBy('category')->pluck('category');
        $config = [
            'businessId' => $tenant->id, 'branchId' => $context->branch->id, 'shiftId' => $shift->id, 'counterId' => $counter->id,
            'categories' => $categories, 'methods' => SalesPayment::METHODS, 'states' => $canManage ? Gst::STATES : [],
            'resumeId' => $request->validate(['resume' => 'nullable|integer|min:1'])['resume'] ?? null,
            'urls' => collect(['products', 'barcode', 'customers', 'customers.store', 'quote', 'checkout', 'holds.save',
                'holds.resume', 'holds.cancel', 'approval.request'])->mapWithKeys(fn ($name) => [$name => route('admin.business.pos.'.$name,
                    str_starts_with($name, 'holds.') && $name !== 'holds.save' ? [$tenant, 'POS_RECORD'] : [$tenant])])->all(),
        ];

        return view('admin.business.pos.sell', compact('tenant', 'context', 'shift', 'counter', 'config'));
    }

    public function products(Request $request, Tenant $tenant): JsonResponse
    {
        [$context, $shift] = $this->terminal($request);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:100000']);
        $items = $this->catalog->items($context, $shift)->when(isset($data['q']), function ($items) use ($data) {
            $q = $data['q'];
            $pattern = PosCatalog::pattern($q);
            $items->where(fn ($rows) => $rows->where('billing_items.code', $q)->orWhere('billing_items.barcode', $q)
                ->orWhereRaw("billing_items.name like ? escape '!'", [$pattern])->orWhereRaw("billing_items.code like ? escape '!'", [$pattern]));
        })->when(isset($data['category']), fn ($items) => $items->where('billing_items.category', $data['category']))
            ->orderBy('billing_items.name')->orderBy('billing_items.id')->simplePaginate(24);

        return response()->json(['items' => $items->items(), 'more' => $items->hasMorePages()]);
    }

    public function barcode(Request $request, Tenant $tenant): JsonResponse
    {
        [$context, $shift] = $this->terminal($request);
        $barcode = $request->validate(['barcode' => 'required|string|max:64'])['barcode'];
        $items = $this->catalog->items($context, $shift)->where('billing_items.barcode', $barcode)->limit(2)->get();
        if ($items->count() !== 1) {
            throw ValidationException::withMessages(['barcode' => $items->isEmpty()
                ? 'No active item matches this barcode.' : 'More than one active item matches this barcode. Search by SKU to choose the item.']);
        }

        return response()->json($items->first());
    }

    public function customers(Request $request, Tenant $tenant): JsonResponse
    {
        [$context] = $this->terminal($request);
        Gate::authorize('viewAny', [TenantCustomer::class, $context]);
        $q = $request->validate(['q' => 'required|string|max:100'])['q'];
        $pattern = PosCatalog::pattern($q);
        $phone = preg_match('/\A[+0-9(). \-]+\z/', $q) && preg_match('/[0-9]/', $q) ? PosCatalog::pattern(preg_replace('/\D/', '', $q)) : $pattern;
        $customers = $context->businessRecords(TenantCustomer::class)->where('status', TenantCustomer::ACTIVE)
            ->where(fn ($rows) => $rows->whereRaw("name like ? escape '!'", [$pattern])
                ->orWhereRaw("code like ? escape '!'", [$pattern])->orWhereRaw("mobile like ? escape '!'", [$phone]))
            ->orderBy('name')->orderBy('id')->limit(15)->get(['id', 'name', 'code', 'mobile']);

        return response()->json($customers);
    }

    public function createCustomer(Request $request, Tenant $tenant, CustomerRecords $customers, ModuleEntitlements $modules): JsonResponse
    {
        return $this->access->write($request, 'operate', function (BusinessDataContext $context) use ($request, $customers, $modules) {
            $this->registers->shift($context, $this->shiftId($request), true);
            $customer = $customers->create($request, $context, $modules->forContext($context)['customers']['limit'], checkDuplicateContact: true);

            return response()->json($customer->only(['id', 'name', 'code', 'mobile']), 201);
        });
    }

    public function quote(Request $request, Tenant $tenant): JsonResponse
    {
        [$context, $shift] = $this->terminal($request);

        return response()->json($this->catalog->publicQuote($this->catalog->quote($context, $shift, $this->cart($request))));
    }

    public function complete(Request $request, Tenant $tenant, BillingAccess $billing): JsonResponse
    {
        [$transaction, $canPrintInvoice] = $this->access->write($request, 'operate', function (BusinessDataContext $context) use ($request, $billing): array {
            $transaction = $this->checkout->complete($context, [
                ...$this->cart($request, withHold: true),
                ...$request->validate([
                    'shift_id' => 'required|integer|min:1', 'request_key' => 'required|uuid', 'quote_hash' => 'required|regex:/\A[a-f0-9]{64}\z/',
                    'cash_tendered' => 'nullable', 'payments' => 'required|array|list|min:1|max:12',
                    'payments.*' => 'array:method,amount,reference,confirmed', 'payments.*.method' => ['required', Rule::in(array_keys(SalesPayment::METHODS))],
                    'payments.*.amount' => 'required', 'payments.*.reference' => 'nullable|string|max:120', 'payments.*.confirmed' => 'sometimes|accepted',
                ]),
            ]);
            $invoice = $context->businessRecords(SalesInvoice::class)->findOrFail($transaction->invoice_id, ['id', 'recipient']);

            return [$transaction, $billing->posDocumentAllowed($context, $invoice)];
        });

        return response()->json([
            'transaction_id' => $transaction->id, 'invoice_id' => $transaction->invoice_id,
            'cash_change_minor' => $transaction->cash_change_minor,
            'receipt' => route('admin.business.pos.transactions.receipt', [$tenant, $transaction->id]),
            'invoice' => $canPrintInvoice
                ? route('admin.business.billing.invoices.document', [$tenant, $transaction->invoice_id, 'pdf']) : null,
        ]);
    }

    public function requestApproval(Request $request, Tenant $tenant): JsonResponse
    {
        $id = $this->access->write($request, 'operate', fn (BusinessDataContext $context) => $this->checkout->requestApproval(
            $context, $this->registers->shift($context, $this->shiftId($request), true), [
                ...$this->cart($request), ...$request->validate(['quote_hash' => 'required|regex:/\A[a-f0-9]{64}\z/', 'reason' => 'required|string|max:500']),
            ],
        ));

        return response()->json(['approval_id' => $id]);
    }

    public function approvals(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'manage');
        $approvals = $this->access->records($context, 'pos_discount_approvals')
            ->join('pos_shifts', 'pos_shifts.id', '=', 'pos_discount_approvals.shift_id')->whereNull('pos_shifts.closed_at')
            ->join('pos_counters', 'pos_counters.id', '=', 'pos_discount_approvals.counter_id')
            ->join('users', 'users.id', '=', 'pos_discount_approvals.requested_by')
            ->select('pos_discount_approvals.*', 'users.name as cashier_name', 'pos_counters.name as counter_name')
            ->orderByRaw('CASE WHEN approved_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('pos_discount_approvals.id')->paginate(25);

        return view('admin.business.pos.approvals', compact('tenant', 'context', 'approvals'));
    }

    public function approve(Request $request, Tenant $tenant, int $record): RedirectResponse
    {
        $this->access->write($request, 'manage', fn (BusinessDataContext $context) => $this->checkout->approve($context, $record));

        return to_route('admin.business.pos.approvals.index', $tenant)->with('success', 'Discount approved for the quoted cart.');
    }

    public function heldBills(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'operate');
        $shift = $context->branch ? $this->access->records($context, 'pos_shifts')->where('open_cashier_id', $context->membership->user_id)->first() : null;
        $available = $shift && $this->registers->availableCounters($context)->where('pos_counters.id', $shift->counter_id)->exists();
        $search = $request->validate(['search' => 'nullable|string|max:100'])['search'] ?? null;
        $holds = $this->access->cashierRecords($context, 'pos_holds')->where('pos_holds.status', 'held')
            ->when($context->membership->role === BusinessRole::Cashier, fn ($rows) => $rows->whereIn('pos_holds.counter_id',
                $this->registers->availableCounters($context)->select('pos_counters.id')))
            ->join('pos_counters', 'pos_counters.id', '=', 'pos_holds.counter_id')->join('users', 'users.id', '=', 'pos_holds.cashier_id')
            ->leftJoin('tenant_customers', 'tenant_customers.id', '=', 'pos_holds.customer_id')
            ->when($search !== null, function ($rows) use ($search) {
                $pattern = PosCatalog::pattern($search);
                $rows->where(fn ($query) => $query->whereRaw("pos_holds.reference like ? escape '!'", [$pattern])
                    ->orWhereRaw("pos_holds.label like ? escape '!'", [$pattern])->orWhereRaw("tenant_customers.name like ? escape '!'", [$pattern]));
            })->select('pos_holds.*', 'pos_counters.name as counter_name', 'users.name as cashier_name', 'tenant_customers.name as customer_name')
            ->orderByDesc('pos_holds.updated_at')->paginate(25)->withQueryString();

        return view('admin.business.pos.holds', compact('tenant', 'context', 'shift', 'available', 'holds', 'search'));
    }

    public function hold(Request $request, Tenant $tenant): JsonResponse
    {
        $hold = $this->access->write($request, 'operate', fn (BusinessDataContext $context) => $this->holds->save(
            $context, $this->registers->shift($context, $this->shiftId($request), true), [
                ...$this->cart($request, withHold: true), ...$request->validate(['label' => 'nullable|string|max:120', 'request_key' => 'required|uuid']),
            ],
        ));

        return response()->json(['id' => $hold->id, 'reference' => $hold->reference, 'version' => $hold->version]);
    }

    public function resume(Request $request, Tenant $tenant, int $record): JsonResponse
    {
        [$context, $shift] = $this->terminal($request);

        return response()->json($this->holds->resume($context, $shift, $record));
    }

    public function cancel(Request $request, Tenant $tenant, int $record): RedirectResponse|JsonResponse
    {
        $this->access->write($request, 'operate', fn (BusinessDataContext $context) => $this->holds->cancel(
            $context, $this->registers->shift($context, $this->shiftId($request), true), $record,
            $request->validate(['version' => 'required|integer|min:1'])['version'],
        ));

        return $request->expectsJson() ? response()->json(['cancelled' => true])
            : to_route('admin.business.pos.holds.index', $tenant)->with('success', 'Held bill cancelled.');
    }

    private function terminal(Request $request): array
    {
        $context = $this->access->context($request, 'operate');

        return [$context, $this->registers->shift($context, $this->shiftId($request))];
    }

    private function shiftId(Request $request): int
    {
        return $request->validate(['shift_id' => 'required|integer|min:1'])['shift_id'];
    }

    private function cart(Request $request, bool $withHold = false): array
    {
        return $request->validate([
            'customer_id' => 'nullable|integer|min:1',
            'place_of_supply' => ['nullable', 'string', Rule::in(array_keys(Gst::STATES))],
            'lines' => 'required|array|list|min:1|max:100', 'lines.*' => 'array:item_id,quantity,discount_type,discount',
            'lines.*.item_id' => 'required|integer|min:1|distinct', 'lines.*.quantity' => 'required',
            'lines.*.discount_type' => 'required|in:none,fixed,percent', 'lines.*.discount' => 'nullable',
            ...($withHold ? ['hold_id' => 'nullable|integer|min:1', 'version' => 'required_with:hold_id|nullable|integer|min:1'] : []),
        ]);
    }
}
