<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubscriptionPlanRequest;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionPlanController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '';

        $plans = SubscriptionPlan::query()
            ->withCount('tenantSubscriptions')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            }))
            ->when($status !== '', fn ($query) => $query->where('status', $status === 'active'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.subscriptions.plans.index', compact('plans', 'search', 'status'));
    }

    public function create(): View
    {
        return view('admin.subscriptions.plans.create', [
            'subscriptionPlan' => new SubscriptionPlan([
                'billing_cycle' => 'monthly',
                'status' => true,
                'sort_order' => 0,
            ]),
        ]);
    }

    public function store(SubscriptionPlanRequest $request): RedirectResponse
    {
        $plan = SubscriptionPlan::create($request->validated());

        return to_route('admin.subscription-plans.show', $plan)
            ->with('success', 'Subscription plan created successfully.');
    }

    public function show(SubscriptionPlan $subscriptionPlan): View
    {
        $subscriptionPlan->loadCount('tenantSubscriptions');
        $subscriptions = $subscriptionPlan->tenantSubscriptions()
            ->with('tenant:id,name,client_email')
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.subscriptions.plans.show', compact('subscriptionPlan', 'subscriptions'));
    }

    public function edit(SubscriptionPlan $subscriptionPlan): View
    {
        return view('admin.subscriptions.plans.edit', compact('subscriptionPlan'));
    }

    public function update(SubscriptionPlanRequest $request, SubscriptionPlan $subscriptionPlan): RedirectResponse
    {
        $subscriptionPlan->update($request->validated());

        return to_route('admin.subscription-plans.show', $subscriptionPlan)
            ->with('success', 'Subscription plan updated successfully.');
    }

    public function destroy(SubscriptionPlan $subscriptionPlan): RedirectResponse
    {
        $subscriptionPlan->delete();

        return to_route('admin.subscription-plans.index')
            ->with('success', 'Subscription plan deleted successfully.');
    }

    public function toggleStatus(SubscriptionPlan $subscriptionPlan): RedirectResponse
    {
        $subscriptionPlan->update(['status' => ! $subscriptionPlan->status]);

        return back()->with('success', 'Subscription plan status updated successfully.');
    }
}
