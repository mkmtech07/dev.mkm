@extends('layouts.admin')

@section('title', $business?->name ?? 'Business Dashboard')
@section('page-title', 'Business Dashboard')

@section('content')
    @if($business)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h2 class="h4 mb-0">{{ $business->name }}</h2>
                <span class="badge {{ $business->statusBadgeClass() }}">{{ $business->statusLabel() }}</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if($branchModuleEnabled && Gate::allows('manageBusinessBranches', $business))
                    <a class="btn btn-outline-primary" href="{{ route('admin.business.branches.index', $business) }}">Manage branches</a>
                    <a class="btn btn-outline-primary" href="{{ route('admin.business.branches.create', $business) }}">Create branch</a>
                @endif
                @can('manageBusinessSettings', $business)
                    <a class="btn btn-outline-primary" href="{{ route('admin.business.settings.edit', $business) }}">Business settings</a>
                @endcan
                @can('manageBusinessMembers', $business)
                    <a class="btn btn-primary" href="{{ route('admin.business.members.index', $business) }}">Manage members</a>
                @endcan
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card content-card">
                    <div class="card-body p-4">
                        <dl class="mb-0">
                            <dt class="text-secondary small">Your role</dt>
                            <dd class="fs-5 mb-3">{{ $membership->role->label() }}</dd>
                            <dt class="text-secondary small">Selected branch</dt>
                            <dd class="fs-5 mb-3">{{ $branch?->name ?? ($membership->hasBusinessWideAccess() ? 'All Branches' : 'No assigned active branch') }}</dd>
                            <dt class="text-secondary small">Total branches{{ $membership->hasBusinessWideAccess() ? '' : ' you can access' }}</dt>
                            <dd class="fs-5 mb-3">{{ $branchCount }}</dd>
                            <dt class="text-secondary small">Active branches</dt>
                            <dd class="fs-5 mb-3">{{ $activeBranchCount }}</dd>
                            <dt class="text-secondary small">Active assigned members</dt>
                            <dd class="fs-5 mb-3">{{ $assignedMemberCount }}</dd>
                            <dt class="text-secondary small">Active members</dt>
                            <dd class="fs-5 mb-0">{{ $business->active_members_count }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                @if($quotationSummary)
                    @include('admin.business.quotations.dashboard')
                @endif
                @if($posSummary)
                    @include('admin.business.pos.dashboard')
                @endif
                @if($inventorySummary)
                    @include('admin.business.inventory.summary')
                @endif
                @if($salesSummary !== null)
                    @include('admin.business.billing.dashboard')
                @endif
                @if($customerCounts !== null)
                    <div class="card content-card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center gap-2">
                            <h3 class="h5 mb-0">Customers</h3>
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.business.customers.index', $business) }}">View customers</a>
                        </div>
                        <div class="card-body p-4">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">Total customers</dt>
                                <dd class="col-sm-2">{{ $customerCounts['total'] }}</dd>
                                <dt class="col-sm-4">Active customers</dt>
                                <dd class="col-sm-2">{{ $customerCounts['active'] }}</dd>
                            </dl>
                        </div>
                    </div>
                @endif
                <div class="card content-card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center gap-2">
                        <h3 class="h5 mb-0">Branch information</h3>
                        @if($branch && $branchModuleEnabled)
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.business.branches.show', [$business, $branch]) }}">View branch</a>
                        @endif
                    </div>
                    <div class="card-body p-4">
                        @if($branch)
                            @if($branch->is_primary)<p><span class="badge text-bg-primary">Primary branch</span></p>@endif
                            @include('admin.business.branches.information')
                        @elseif($activeBranchCount > 0)
                            <p class="text-secondary mb-0">Select a branch in the header to see its details.</p>
                        @elseif(!$membership->hasBusinessWideAccess())
                            <p class="text-secondary mb-0">Ask a business owner or Business Admin to assign you to an active branch.</p>
                        @elseif($branchCount === 0)
                            <p class="text-secondary mb-0">No branches have been configured.</p>
                        @else
                            <p class="text-secondary mb-0">No active branches are available.</p>
                        @endif
                    </div>
                </div>
                <div class="card content-card">
                    <div class="card-header"><h3 class="h5 mb-0">Business information</h3></div>
                    <div class="card-body p-4">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Created</dt>
                            <dd class="col-sm-8">{{ $business->created_at?->toFormattedDateString() ?? '—' }}</dd>
                            <dt class="col-sm-4">Client name</dt>
                            <dd class="col-sm-8 text-break">{{ $business->client_name ?: '—' }}</dd>
                            <dt class="col-sm-4">Client email</dt>
                            <dd class="col-sm-8 text-break">{{ $business->client_email ?: '—' }}</dd>
                            <dt class="col-sm-4">Client phone</dt>
                            <dd class="col-sm-8 mb-0">{{ $business->client_phone ?: '—' }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    @else
        <div class="card content-card">
            <div class="card-body p-4">
                <h2 class="h5">No active business workspace</h2>
                <p class="text-secondary mb-0">Ask a business owner or platform administrator to check your access.</p>
            </div>
        </div>
    @endif
@endsection
