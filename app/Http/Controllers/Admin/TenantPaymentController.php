<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantPaymentRequest;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Models\TenantSubscription;
use App\Services\SubscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $payments = $this->applyFilters(TenantPayment::query()->with(['tenant:id,name,client_email', 'subscription:id,subscription_number']), $filters)
            ->latest('payment_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.subscriptions.payments.index', [
            'payments' => $payments,
            'tenants' => $this->tenants(),
            ...$filters,
        ]);
    }

    public function create(Request $request): View
    {
        $subscription = $request->integer('tenant_subscription_id')
            ? TenantSubscription::query()->find($request->integer('tenant_subscription_id'))
            : null;

        return view('admin.subscriptions.payments.create', $this->formData(new TenantPayment([
            'tenant_id' => $request->integer('tenant_id') ?: $subscription?->tenant_id,
            'tenant_subscription_id' => $subscription?->id,
            'payment_date' => today(),
            'payment_method' => 'cash',
            'payment_status' => 'completed',
            'amount' => $subscription?->due_amount ?? 0,
        ])));
    }

    public function store(TenantPaymentRequest $request, SubscriptionService $service): RedirectResponse
    {
        $payment = $service->createPayment($request->validated());

        return to_route('admin.tenant-payments.show', $payment)
            ->with('success', 'Payment recorded successfully.');
    }

    public function show(TenantPayment $tenantPayment): View
    {
        $tenantPayment->load(['tenant:id,name,client_email,client_phone', 'subscription.plan:id,name', 'receiver:id,name,email']);

        return view('admin.subscriptions.payments.show', compact('tenantPayment'));
    }

    public function edit(TenantPayment $tenantPayment): View
    {
        return view('admin.subscriptions.payments.edit', $this->formData($tenantPayment));
    }

    public function update(TenantPaymentRequest $request, TenantPayment $tenantPayment, SubscriptionService $service): RedirectResponse
    {
        $service->updatePayment($tenantPayment, $request->validated());

        return to_route('admin.tenant-payments.show', $tenantPayment)
            ->with('success', 'Payment updated and subscription totals recalculated successfully.');
    }

    public function destroy(TenantPayment $tenantPayment, SubscriptionService $service): RedirectResponse
    {
        $service->deletePayment($tenantPayment);

        return to_route('admin.tenant-payments.index')
            ->with('success', 'Payment deleted and subscription totals recalculated successfully.');
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'tenantId' => $request->integer('tenant_id'),
            'method' => in_array($request->query('method'), TenantPayment::PAYMENT_METHODS, true) ? $request->query('method') : '',
            'status' => in_array($request->query('status'), TenantPayment::PAYMENT_STATUSES, true) ? $request->query('status') : '',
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
                $query->where('payment_number', 'like', "%{$search}%")
                    ->orWhere('transaction_id', 'like', "%{$search}%")
                    ->orWhereHas('tenant', fn (Builder $query) => $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('client_email', 'like', "%{$search}%"));
            }))
            ->when($filters['tenantId'] > 0, fn (Builder $query) => $query->where('tenant_id', $filters['tenantId']))
            ->when($filters['method'] !== '', fn (Builder $query) => $query->where('payment_method', $filters['method']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('payment_status', $filters['status']))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('payment_date', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('payment_date', '<=', $filters['dateTo']));
    }

    /** @return array<string, mixed> */
    private function formData(TenantPayment $tenantPayment): array
    {
        return [
            'tenantPayment' => $tenantPayment,
            'tenants' => $this->tenants(),
            'subscriptions' => TenantSubscription::query()
                ->with(['tenant:id,name', 'plan:id,name'])
                ->orderByDesc('id')
                ->get(['id', 'tenant_id', 'subscription_plan_id', 'subscription_number', 'due_amount', 'status']),
        ];
    }

    private function tenants()
    {
        return Tenant::query()->orderBy('name')->get(['id', 'name', 'client_email']);
    }
}
