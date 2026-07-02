@extends('layouts.admin')

@section('title', 'Subscription Plans')
@section('page-title', 'Subscription Plans')

@section('content')
    @php($filtersActive = $search !== '' || $status !== '')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div><h2 class="h5 mb-1">Plans</h2><p class="text-secondary mb-0">Create reusable client subscription plans and limits.</p></div>
        @if(auth()->user()->hasPermission('subscription_plans.create'))
            <a class="btn btn-primary" href="{{ route('admin.subscription-plans.create') }}">Add plan</a>
        @endif
    </div>

    <div class="alert alert-warning">This module tracks manual/offline payments only. Online gateway can be added later.</div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.subscription-plans.index') }}">
                <div class="col-md-6"><input class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search name, slug, or description"></div>
                <div class="col-md-3"><select class="form-select" name="status"><option value="">All statuses</option><option value="active" @selected($status === 'active')>Active</option><option value="inactive" @selected($status === 'inactive')>Inactive</option></select></div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)<div class="col-auto"><a class="btn btn-light" href="{{ route('admin.subscription-plans.index') }}">Clear</a></div>@endif
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Plan</th><th>Cycle</th><th>Limits</th><th>Status</th><th class="text-end">Price</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    @forelse($plans as $plan)
                        <tr>
                            <td><a class="fw-semibold text-decoration-none" href="{{ route('admin.subscription-plans.show', $plan) }}">{{ $plan->name }}</a><div class="small text-secondary">{{ $plan->slug }} - {{ $plan->tenant_subscriptions_count }} subscriptions</div></td>
                            <td>{{ \App\Models\SubscriptionPlan::label($plan->billing_cycle) }}@if($plan->duration_days)<div class="small text-secondary">{{ $plan->duration_days }} days</div>@endif</td>
                            <td><div class="small text-secondary">Pages: {{ $plan->max_pages ?? 'No limit' }}</div><div class="small text-secondary">Storage: {{ $plan->max_storage_mb ? $plan->max_storage_mb.' MB' : 'No limit' }}</div><div class="small text-secondary">Leads: {{ $plan->max_leads ?? 'No limit' }}</div></td>
                            <td><span class="badge {{ $plan->statusBadgeClass() }}">{{ $plan->status ? 'Active' : 'Inactive' }}</span><div class="small text-secondary">Sort {{ $plan->sort_order }}</div></td>
                            <td class="text-end">{{ number_format((float) $plan->price, 2) }}</td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.subscription-plans.show', $plan) }}">View</a>
                                @if(auth()->user()->hasPermission('subscription_plans.edit'))
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.subscription-plans.edit', $plan) }}">Edit</a>
                                    <form class="d-inline" method="POST" action="{{ route('admin.subscription-plans.toggle-status', $plan) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $plan->status ? 'Disable' : 'Enable' }}</button></form>
                                @endif
                                @if(auth()->user()->hasPermission('subscription_plans.delete'))
                                    <form class="d-inline" method="POST" action="{{ route('admin.subscription-plans.destroy', $plan) }}" onsubmit="return confirm('Delete this plan? Existing subscriptions keep their plan reference if possible.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="6">{{ $filtersActive ? 'No plans match the filters.' : 'No subscription plans created yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($plans->hasPages())<div class="card-footer py-3">{{ $plans->onEachSide(1)->links('pagination::bootstrap-5') }}</div>@endif
    </div>
@endsection
