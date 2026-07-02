@extends('layouts.admin')

@section('title', 'Demo Setup Logs')
@section('page-title', 'Demo Setup Logs')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.demo-setup.index') }}">&larr; Demo setup</a>
            <h2 class="h5 mt-2 mb-1">Demo setup logs</h2>
            <p class="text-secondary mb-0">Review setup results, skipped modules, and failure messages.</p>
        </div>
        @if(auth()->user()->hasPermission('demo_setup.run'))
            <a class="btn btn-primary" href="{{ route('admin.demo-setup.create') }}">Run demo setup</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.demo-setup.logs') }}">
                <div class="col-md-5 col-xl-4">
                    <input class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search demo, status, mode, or message" aria-label="Search demo logs">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="demo_type">
                        <option value="">All demo types</option>
                        @foreach($demoTypes as $key => $type)
                            <option value="{{ $key }}" @selected($demoType === $key)>{{ $type['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\DemoSetupLog::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ str($item)->title() }}</option>
                        @endforeach
                    </select>
                </div>
                @if($tenants->isNotEmpty())
                    <div class="col-md-4 col-xl-2">
                        <select class="form-select" name="tenant_id">
                            <option value="">All tenants</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((string) $tenantId === (string) $tenant->id)>{{ $tenant->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
                @if($search !== '' || $demoType !== '' || $status !== '' || $tenantId)
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.demo-setup.logs') }}">Clear</a></div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Demo</th>
                        <th>Mode</th>
                        <th>Status</th>
                        <th>Tenant</th>
                        <th>Created by</th>
                        <th>Started</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.demo-setup.logs.show', $log) }}">{{ $log->demoTypeLabel() }}</a>
                                <div class="small text-secondary text-truncate" style="max-width: 22rem;">{{ $log->message }}</div>
                            </td>
                            <td><span class="badge {{ $log->modeBadgeClass() }}">{{ $log->modeLabel() }}</span></td>
                            <td><span class="badge {{ $log->statusBadgeClass() }}">{{ $log->statusLabel() }}</span></td>
                            <td>{{ $log->targetTenant?->name ?: 'Default / Global' }}</td>
                            <td>{{ $log->creator?->name ?: 'System' }}</td>
                            <td class="text-nowrap">{{ $log->started_at?->format('d M Y') ?: 'Not started' }}<div class="small text-secondary">{{ $log->started_at?->format('h:i A') }}</div></td>
                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.demo-setup.logs.show', $log) }}">View</a></td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="7">No demo setup logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="card-footer py-3">{{ $logs->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
