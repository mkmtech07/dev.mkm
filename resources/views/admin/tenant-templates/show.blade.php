@extends('layouts.admin')

@section('title', $tenantTemplate->name)
@section('page-title', 'Tenant Template')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">{{ $tenantTemplate->name }}</h2>
            <p class="text-secondary mb-0">{{ $tenantTemplate->slug }}</p>
        </div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('tenant_cloner.view'))
                <a class="btn btn-primary" href="{{ route('admin.tenant-cloner.create', ['tenant_template_id' => $tenantTemplate->id]) }}">Clone template</a>
            @endif
            @if(auth()->user()->hasPermission('tenant_templates.edit'))
                <a class="btn btn-outline-primary" href="{{ route('admin.tenant-templates.edit', $tenantTemplate) }}">Edit</a>
            @endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card content-card mb-4">
                @if($tenantTemplate->thumbnail)
                    <img class="card-img-top" src="{{ asset($tenantTemplate->thumbnail) }}" alt="{{ $tenantTemplate->name }}" style="max-height: 220px; object-fit: cover;">
                @endif
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5 text-secondary fw-normal">Status</dt>
                        <dd class="col-7"><span class="badge {{ $tenantTemplate->statusBadgeClass() }}">{{ $tenantTemplate->status ? 'Active' : 'Inactive' }}</span></dd>
                        <dt class="col-5 text-secondary fw-normal">Default</dt>
                        <dd class="col-7">{{ $tenantTemplate->is_default ? 'Yes' : 'No' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Category</dt>
                        <dd class="col-7">{{ $tenantTemplate->category ?: 'Uncategorized' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Sort order</dt>
                        <dd class="col-7">{{ $tenantTemplate->sort_order }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Source</dt>
                        <dd class="col-7">
                            @if($tenantTemplate->sourceTenant)
                                <a href="{{ route('admin.tenants.show', $tenantTemplate->sourceTenant) }}">{{ $tenantTemplate->sourceTenant->name }}</a>
                                <div class="small text-secondary">{{ $tenantTemplate->sourceTenant->slug }}</div>
                            @else
                                Missing source
                            @endif
                        </dd>
                    </dl>
                </div>
            </div>

            @if($tenantTemplate->description)
                <div class="card content-card">
                    <div class="card-header"><h2 class="h5 mb-1">Description</h2></div>
                    <div class="card-body p-4">{{ $tenantTemplate->description }}</div>
                </div>
            @endif
        </div>

        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h2 class="h5 mb-1">Source tenant summary</h2></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Module</th>
                                <th class="text-end" scope="col">Records</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($counts as $count)
                                <tr>
                                    <td>{{ $count['label'] }}</td>
                                    <td class="text-end">{{ $count['total'] }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="2">No cloneable source data found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h2 class="h5 mb-1">Recent clone logs</h2></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Target</th>
                                <th scope="col">Status</th>
                                <th scope="col">Completed</th>
                                <th class="text-end" scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentLogs as $log)
                                <tr>
                                    <td>{{ $log->targetTenant?->name ?: 'Deleted tenant' }}</td>
                                    <td><span class="badge {{ $log->statusBadgeClass() }}">{{ $log->statusLabel() }}</span></td>
                                    <td>{{ $log->completed_at?->diffForHumans() ?: 'In progress' }}</td>
                                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tenant-cloner.logs.show', $log) }}">View</a></td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="4">No clone logs yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
