<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantInvoiceRequest;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\TenantSubscription;
use App\Services\SubscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantInvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $invoices = $this->applyFilters(TenantInvoice::query()->with(['tenant:id,name,client_email', 'subscription:id,subscription_number']), $filters)
            ->latest('invoice_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.subscriptions.invoices.index', [
            'invoices' => $invoices,
            'tenants' => $this->tenants(),
            ...$filters,
        ]);
    }

    public function create(Request $request, SubscriptionService $service): View
    {
        $subscription = $request->integer('tenant_subscription_id')
            ? TenantSubscription::query()->find($request->integer('tenant_subscription_id'))
            : null;

        return view('admin.subscriptions.invoices.create', $this->formData(new TenantInvoice([
            'tenant_id' => $request->integer('tenant_id') ?: $subscription?->tenant_id,
            'tenant_subscription_id' => $subscription?->id,
            'invoice_number' => $service->generateInvoiceNumber(),
            'invoice_date' => today(),
            'due_date' => today()->addDays(7),
            'subtotal' => $subscription?->total_amount ?? 0,
            'discount' => 0,
            'tax' => 0,
            'total' => $subscription?->total_amount ?? 0,
            'paid_amount' => $subscription?->paid_amount ?? 0,
            'due_amount' => $subscription?->due_amount ?? 0,
            'status' => 'unpaid',
        ])));
    }

    public function store(TenantInvoiceRequest $request, SubscriptionService $service): RedirectResponse
    {
        $data = $request->validated();
        $data['invoice_number'] = $data['invoice_number'] ?: $service->generateInvoiceNumber();
        $invoice = TenantInvoice::create([
            ...$data,
            ...$service->invoiceTotals($data),
        ]);

        return to_route('admin.tenant-invoices.show', $invoice)
            ->with('success', 'Invoice created successfully.');
    }

    public function show(TenantInvoice $tenantInvoice): View
    {
        $tenantInvoice->load(['tenant:id,name,client_email,client_phone', 'subscription.plan:id,name']);

        return view('admin.subscriptions.invoices.show', compact('tenantInvoice'));
    }

    public function edit(TenantInvoice $tenantInvoice): View
    {
        return view('admin.subscriptions.invoices.edit', $this->formData($tenantInvoice));
    }

    public function update(TenantInvoiceRequest $request, TenantInvoice $tenantInvoice, SubscriptionService $service): RedirectResponse
    {
        $data = $request->validated();
        $data['invoice_number'] = $tenantInvoice->invoice_number;
        $tenantInvoice->update([
            ...$data,
            ...$service->invoiceTotals($data),
        ]);

        return to_route('admin.tenant-invoices.show', $tenantInvoice)
            ->with('success', 'Invoice updated successfully.');
    }

    public function destroy(TenantInvoice $tenantInvoice): RedirectResponse
    {
        $tenantInvoice->delete();

        return to_route('admin.tenant-invoices.index')
            ->with('success', 'Invoice deleted successfully.');
    }

    public function printView(TenantInvoice $tenantInvoice): View
    {
        $tenantInvoice->load(['tenant:id,name,client_email,client_phone,custom_domain,subdomain', 'subscription.plan:id,name']);

        return view('admin.subscriptions.invoices.print', compact('tenantInvoice'));
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'tenantId' => $request->integer('tenant_id'),
            'status' => in_array($request->query('status'), TenantInvoice::STATUSES, true) ? $request->query('status') : '',
            'dateFrom' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_from')) ? $request->query('date_from') : '',
            'dateTo' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_to')) ? $request->query('date_to') : '',
        ];
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('tenant', fn (Builder $query) => $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('client_email', 'like', "%{$search}%"));
            }))
            ->when($filters['tenantId'] > 0, fn (Builder $query) => $query->where('tenant_id', $filters['tenantId']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('invoice_date', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('invoice_date', '<=', $filters['dateTo']));
    }

    /** @return array<string, mixed> */
    private function formData(TenantInvoice $tenantInvoice): array
    {
        return [
            'tenantInvoice' => $tenantInvoice,
            'tenants' => $this->tenants(),
            'subscriptions' => TenantSubscription::query()
                ->with(['tenant:id,name', 'plan:id,name'])
                ->orderByDesc('id')
                ->get(['id', 'tenant_id', 'subscription_plan_id', 'subscription_number', 'total_amount', 'due_amount']),
        ];
    }

    private function tenants()
    {
        return Tenant::query()->orderBy('name')->get(['id', 'name', 'client_email']);
    }
}
