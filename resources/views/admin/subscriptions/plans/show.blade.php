@extends('layouts.admin')

@section('title', $subscriptionPlan->name)
@section('page-title', 'Plan Details')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div><a class="small text-decoration-none" href="{{ route('admin.subscription-plans.index') }}">&larr; Plans</a><div class="d-flex align-items-center gap-2 mt-2"><h2 class="h4 mb-0">{{ $subscriptionPlan->name }}</h2><span class="badge {{ $subscriptionPlan->statusBadgeClass() }}">{{ $subscriptionPlan->status ? 'Active' : 'Inactive' }}</span></div><p class="text-secondary mb-0">{{ \App\Models\SubscriptionPlan::label($subscriptionPlan->billing_cycle) }} plan - {{ $subscriptionPlan->tenant_subscriptions_count }} subscriptions</p></div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('module_manager.manage'))<a class="btn btn-outline-primary" href="{{ route('admin.subscription-plans.modules.edit', $subscriptionPlan) }}">Plan modules</a>@endif
            @if(auth()->user()->hasPermission('subscription_plans.edit'))<a class="btn btn-primary" href="{{ route('admin.subscription-plans.edit', $subscriptionPlan) }}">Edit</a>@endif
            @if(auth()->user()->hasPermission('tenant_subscriptions.create'))<a class="btn btn-outline-primary" href="{{ route('admin.tenant-subscriptions.create', ['subscription_plan_id' => $subscriptionPlan->id]) }}">Use plan</a>@endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-5">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Pricing and limits</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Price</dt><dd class="col-7">{{ number_format((float) $subscriptionPlan->price, 2) }}</dd>
                        <dt class="col-5">Cycle</dt><dd class="col-7">{{ \App\Models\SubscriptionPlan::label($subscriptionPlan->billing_cycle) }}</dd>
                        <dt class="col-5">Duration</dt><dd class="col-7">{{ $subscriptionPlan->duration_days ? $subscriptionPlan->duration_days.' days' : 'Cycle default' }}</dd>
                        <dt class="col-5">Max pages</dt><dd class="col-7">{{ $subscriptionPlan->max_pages ?? 'No limit' }}</dd>
                        <dt class="col-5">Storage</dt><dd class="col-7">{{ $subscriptionPlan->max_storage_mb ? $subscriptionPlan->max_storage_mb.' MB' : 'No limit' }}</dd>
                        <dt class="col-5">Max leads</dt><dd class="col-7">{{ $subscriptionPlan->max_leads ?? 'No limit' }}</dd>
                        <dt class="col-5">Sort order</dt><dd class="col-7 mb-0">{{ $subscriptionPlan->sort_order }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Features</h3></div>
                <div class="card-body p-4">
                    @if($subscriptionPlan->features)
                        <ul class="mb-0">@foreach($subscriptionPlan->features as $feature)<li>{{ $feature }}</li>@endforeach</ul>
                    @else
                        <p class="text-secondary mb-0">No features listed.</p>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Recent client subscriptions</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Client</th><th>Status</th><th>End date</th><th class="text-end">Due</th></tr></thead>
                        <tbody>
                            @forelse($subscriptions as $subscription)
                                <tr><td><a href="{{ route('admin.tenant-subscriptions.show', $subscription) }}">{{ $subscription->tenant?->name ?: 'Unknown tenant' }}</a><div class="small text-secondary">{{ $subscription->subscription_number }}</div></td><td><span class="badge {{ $subscription->statusBadgeClass() }}">{{ \App\Models\TenantSubscription::label($subscription->status) }}</span></td><td>{{ $subscription->end_date?->format('d M Y') ?: 'No expiry' }}</td><td class="text-end">{{ number_format((float) $subscription->due_amount, 2) }}</td></tr>
                            @empty
                                <tr><td class="py-5 text-center text-secondary" colspan="4">No client subscriptions use this plan yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
