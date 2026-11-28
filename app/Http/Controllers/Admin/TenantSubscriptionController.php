<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantSubscriptionRequest;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\SubscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TenantSubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $subscriptions = $this->applyFilters(TenantSubscription::query()->with(['tenant:id,name,client_email', 'plan:id,name']), $filters)
            ->latest('end_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.subscriptions.tenant-subscriptions.index', [
            'subscriptions' => $subscriptions,
            'tenants' => $this->tenants(),
            ...$filters,
        ]);
    }

    public function create(Request $request): View
    {
        $tenantId = $request->integer('tenant_id') ?: null;
        $plan = $request->integer('subscription_plan_id')
            ? SubscriptionPlan::query()->find($request->integer('subscription_plan_id'))
            : null;

        return view('admin.subscriptions.tenant-subscriptions.create', $this->formData(new TenantSubscription([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan?->id,
            'start_date' => today(),
            'amount' => $plan?->price ?? 0,
            'discount' => 0,
            'tax' => 0,
            'total_amount' => $plan?->price ?? 0,
            'paid_amount' => 0,
            'due_amount' => $plan?->price ?? 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'auto_renew' => false,
        ])));
    }

    public function store(TenantSubscriptionRequest $request, SubscriptionService $service): RedirectResponse
    {
        $data = $service->prepareAccessPeriod($request->validated());
        $totals = $service->calculateTotals($data['amount'], $data['discount'] ?? 0, $data['tax'] ?? 0, $data['paid_amount'] ?? 0);
        $subscription = TenantSubscription::create([
            ...$data,
            ...$totals,
            'subscription_number' => $service->generateSubscriptionNumber(),
            'created_by' => Auth::id(),
        ]);
        $service->updateSubscriptionPaymentStatus($subscription);

        return to_route('admin.tenant-subscriptions.show', $subscription)
            ->with('success', 'Client subscription created successfully.');
    }

    public function show(TenantSubscription $tenantSubscription): View
    {
        $tenantSubscription->load([
            'tenant:id,name,client_email,client_phone,status,is_demo,demo_expires_at',
            'plan:id,name,billing_cycle,price',
            'payments' => fn ($query) => $query->latest('payment_date')->latest('id')->limit(10),
            'invoices' => fn ($query) => $query->latest('invoice_date')->latest('id')->limit(10),
        ]);

        return view('admin.subscriptions.tenant-subscriptions.show', [
            'tenantSubscription' => $tenantSubscription,
            'plans' => SubscriptionPlan::query()->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'price', 'billing_cycle']),
        ]);
    }

    public function edit(TenantSubscription $tenantSubscription): View
    {
        return view('admin.subscriptions.tenant-subscriptions.edit', $this->formData($tenantSubscription));
    }

    public function update(TenantSubscriptionRequest $request, TenantSubscription $tenantSubscription, SubscriptionService $service): RedirectResponse
    {
        $data = $service->prepareAccessPeriod($request->validated(), $tenantSubscription);
        $totals = $service->calculateTotals($data['amount'], $data['discount'] ?? 0, $data['tax'] ?? 0, $data['paid_amount'] ?? 0);
        $tenantSubscription->update([...$data, ...$totals]);
        $service->updateSubscriptionPaymentStatus($tenantSubscription);

        return to_route('admin.tenant-subscriptions.show', $tenantSubscription)
            ->with('success', 'Client subscription updated successfully.');
    }

    public function destroy(TenantSubscription $tenantSubscription): RedirectResponse
    {
        $tenantSubscription->delete();

        return to_route('admin.tenant-subscriptions.index')
            ->with('success', 'Client subscription deleted successfully.');
    }

    public function renew(Request $request, TenantSubscription $tenantSubscription, SubscriptionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'subscription_plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'start_date' => ['nullable', 'date'],
        ]);

        $plan = isset($validated['subscription_plan_id'])
            ? SubscriptionPlan::query()->find($validated['subscription_plan_id'])
            : $tenantSubscription->plan;
        $renewed = $service->renewSubscription($tenantSubscription, $plan, $validated['start_date'] ?? null);

        return to_route('admin.tenant-subscriptions.show', $renewed)
            ->with('success', 'Subscription renewed successfully.');
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'tenantId' => $request->integer('tenant_id'),
            'status' => in_array($request->query('status'), TenantSubscription::STATUSES, true) ? $request->query('status') : '',
            'paymentStatus' => in_array($request->query('payment_status'), TenantSubscription::PAYMENT_STATUSES, true) ? $request->query('payment_status') : '',
            'dateFrom' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_from')) ? $request->query('date_from') : '',
            'dateTo' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_to')) ? $request->query('date_to') : '',
            'expiring' => $request->query('expiring') === '7' ? '7' : '',
        ];
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('subscription_number', 'like', "%{$search}%")
                    ->orWhereHas('tenant', fn (Builder $query) => $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('client_email', 'like', "%{$search}%"))
                    ->orWhereHas('plan', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"));
            }))
            ->when($filters['tenantId'] > 0, fn (Builder $query) => $query->where('tenant_id', $filters['tenantId']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['paymentStatus'] !== '', fn (Builder $query) => $query->where('payment_status', $filters['paymentStatus']))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('start_date', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('end_date', '<=', $filters['dateTo']))
            ->when($filters['expiring'] === '7', fn (Builder $query) => $query->expiringWithin(7));
    }

    /** @return array<string, mixed> */
    private function formData(TenantSubscription $tenantSubscription): array
    {
        return [
            'tenantSubscription' => $tenantSubscription,
            'tenants' => $this->tenants(),
            'plans' => SubscriptionPlan::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'price', 'billing_cycle', 'duration_days']),
        ];
    }

    private function tenants()
    {
        return Tenant::query()->orderBy('name')->get(['id', 'name', 'client_email']);
    }
}
