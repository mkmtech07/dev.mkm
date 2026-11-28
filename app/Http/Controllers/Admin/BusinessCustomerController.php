<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CustomerType;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Models\Billing\SalesInvoice;
use App\Models\Billing\SalesPayment;
use App\Models\Quotations\Quotation;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\CustomerRecords;
use App\Services\Billing\BillingAccess;
use App\Services\ModuleEntitlements;
use App\Services\Quotations\QuotationAccess;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessCustomerController extends Controller
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $entitlements,
        private readonly CustomerRecords $customers) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->context($request, 'viewAny');
        $fullDetails = Gate::allows('viewFullDetails', [TenantCustomer::class, $context]);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::enum(CustomerType::class)],
            'status' => ['nullable', Rule::in(TenantCustomer::STATUSES)],
        ]);

        $query = $context->businessRecords(TenantCustomer::class)->getQuery();
        if (isset($filters['search'])) {
            $this->search($query, $filters['search'], $fullDetails);
        }
        $customers = $query
            ->when(isset($filters['type']), fn (Builder $query) => $query->where('type', $filters['type']))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->orderBy('name')->orderBy('id')->paginate(15, TenantCustomer::CONTACT_COLUMNS)->withQueryString();

        return view('admin.business.customers.index', compact('tenant', 'context', 'customers', 'filters', 'fullDetails'));
    }

    public function create(Request $request, Tenant $tenant): View
    {
        $context = $this->context($request, 'create');
        $fullDetails = Gate::allows('viewFullDetails', [TenantCustomer::class, $context]);

        return view('admin.business.customers.form', ['tenant' => $tenant, 'customer' => new TenantCustomer, 'fullDetails' => $fullDetails]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $customer = $this->write($request, 'create', fn (BusinessDataContext $context, array $module) =>
            $this->customers->create($request, $context, $module['limit']));

        return $this->detailsRedirect($tenant, $customer, 'Customer created.');
    }

    public function show(Request $request, Tenant $tenant, string $customer, BillingAccess $billing, QuotationAccess $quotations): View
    {
        $context = $this->context($request, 'viewAny');
        $fullDetails = Gate::allows('viewFullDetails', [TenantCustomer::class, $context]);
        $customer = $context->businessRecords(TenantCustomer::class)
            ->findOrFail($customer, $fullDetails ? ['*'] : TenantCustomer::CONTACT_COLUMNS);

        $billingHistory = null;
        if ($billing->allows($context, 'history') && $billing->entitled($context)) {
            $invoices = $context->branchRecords(SalesInvoice::class, includeInactiveForBusinessWide: true)
                ->where('customer_id', $customer->id)->where('status', 'issued');
            $payments = $context->branchRecords(SalesPayment::class, includeInactiveForBusinessWide: true)
                ->whereIn('invoice_id', (clone $invoices)->select('sales_invoices.id'));
            $billingHistory = [
                'invoices' => $invoices->latest('invoice_date')->latest('id')->simplePaginate(10, ['*'], 'invoice_page')->withQueryString(),
                'payments' => $payments->with('invoice:id,number')->latest('payment_date')->latest('id')->simplePaginate(10, ['*'], 'payment_page')->withQueryString(),
            ];
        }

        $quotationHistory = $quotations->allows($context, 'read') ? $context->branchRecords(Quotation::class, includeInactiveForBusinessWide: true)
            ->where('customer_id', $customer->id)->latest('quotation_date')->latest('id')->simplePaginate(10, ['*'], 'quotation_page')->withQueryString() : null;

        $crmProfile = app(\App\Services\Crm\CrmProfiles::class)->forCustomer($context, $customer);

        return view('admin.business.customers.show', compact('tenant', 'context', 'customer', 'fullDetails', 'billingHistory', 'quotationHistory', 'crmProfile'));
    }

    public function edit(Request $request, Tenant $tenant, string $customer): View
    {
        $context = $this->context($request, 'update');
        $customer = $context->businessRecords(TenantCustomer::class)->findOrFail($customer);

        return view('admin.business.customers.form', ['tenant' => $tenant, 'customer' => $customer, 'fullDetails' => true]);
    }

    public function update(Request $request, Tenant $tenant, string $customer): RedirectResponse
    {
        $customer = $this->write($request, 'update', function (BusinessDataContext $context) use ($request, $customer): TenantCustomer {
            $record = $context->businessRecords(TenantCustomer::class)->findOrFail($customer);
            $record->update($this->customers->validatedCustomer($request, $context, $record));

            return $record;
        });

        return $this->detailsRedirect($tenant, $customer, 'Customer updated.');
    }

    public function changeStatus(Request $request, Tenant $tenant, string $customer): RedirectResponse
    {
        $customer = $this->write($request, 'changeStatus', function (BusinessDataContext $context) use ($request, $customer): TenantCustomer {
            $record = $context->businessRecords(TenantCustomer::class)->findOrFail($customer);
            $record->status = $request->validate(['status' => ['required', Rule::in(TenantCustomer::STATUSES)]])['status'];
            $record->save();

            return $record;
        });

        return $this->detailsRedirect($tenant, $customer, 'Customer status updated.');
    }

    private function context(Request $request, string $ability): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        Gate::authorize($ability, [TenantCustomer::class, $context]);

        return $context;
    }

    private function write(Request $request, string $ability, Closure $write): TenantCustomer
    {
        return $this->workspace->writeData($request, $this->context($request, $ability), function (BusinessDataContext $context) use ($ability, $write): TenantCustomer {
            Gate::authorize($ability, [TenantCustomer::class, $context]);
            $module = $this->entitlements->forContext($context)[ModuleEntitlements::CUSTOMERS] ?? null;
            abort_unless($module['enabled'] ?? false, 403, 'Customer Management is unavailable in this business.');

            return $write($context, $module);
        });
    }

    private function detailsRedirect(Tenant $tenant, TenantCustomer $customer, string $message): RedirectResponse
    {
        return to_route('admin.business.customers.show', [$tenant, $customer])->with('success', $message);
    }

    private function search(Builder $query, string $search, bool $fullDetails): void
    {
        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $phonePattern = preg_match('/\A[+0-9(). \-]+\z/', $search) && preg_match('/[0-9]/', $search)
            ? '%'.preg_replace('/\D/', '', $search).'%'
            : $pattern;

        $query->where(function (Builder $query) use ($pattern, $phonePattern, $fullDetails): void {
            $query->whereRaw("name like ? escape '!'", [$pattern])
                ->orWhereRaw("code like ? escape '!'", [$pattern])
                ->orWhereRaw("email like ? escape '!'", [$pattern])
                ->orWhereRaw("mobile like ? escape '!'", [$phonePattern]);
            if ($fullDetails) {
                $query->orWhereRaw("gstin like ? escape '!'", [$pattern])
                    ->orWhereRaw("alternate_phone like ? escape '!'", [$phonePattern]);
            }
        });
    }
}
