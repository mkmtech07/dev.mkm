@extends('layouts.admin')

@section('title', 'Demo Setup')
@section('page-title', 'Demo Setup')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Quick demo setup</h2>
            <p class="text-secondary mb-0">Generate sample public website content for client demos.</p>
        </div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('demo_setup.logs'))
                <a class="btn btn-outline-primary" href="{{ route('admin.demo-setup.logs') }}">Demo logs</a>
            @endif
            @if(auth()->user()->hasPermission('demo_setup.run'))
                <a class="btn btn-primary" href="{{ route('admin.demo-setup.create') }}">Run demo setup</a>
            @endif
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach($summary as $label => $count)
            <div class="col-sm-6 col-xl-3">
                <div class="card content-card h-100">
                    <div class="card-body">
                        <div class="text-secondary small text-uppercase">{{ str($label)->headline() }}</div>
                        <div class="display-6 fw-semibold">{{ $count }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-7">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h2 class="h5 mb-1">Demo types</h2>
                </div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        @foreach($demoTypes as $type)
                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="fw-semibold">{{ $type['label'] }}</div>
                                    <div class="small text-secondary mt-1">{{ $type['description'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h2 class="h5 mb-1">Seedable modules</h2>
                </div>
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap gap-2">
                        @forelse($modules as $module)
                            <span class="badge text-bg-light border text-dark">{{ $module['label'] }}</span>
                        @empty
                            <span class="text-secondary">No seedable modules are currently available.</span>
                        @endforelse
                    </div>
                    @if($tenantEnabled)
                        <div class="alert alert-info small mt-4 mb-0">Tenant support is enabled. Demo content is written to the selected target tenant.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card content-card mt-4">
        <div class="card-header d-flex justify-content-between align-items-center gap-2">
            <h2 class="h5 mb-0">Recent demo logs</h2>
            @if(auth()->user()->hasPermission('demo_setup.logs'))
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.demo-setup.logs') }}">View all</a>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Demo</th>
                        <th>Mode</th>
                        <th>Status</th>
                        <th>Tenant</th>
                        <th>Created</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentLogs as $log)
                        <tr>
                            <td>{{ $log->demoTypeLabel() }}</td>
                            <td><span class="badge {{ $log->modeBadgeClass() }}">{{ $log->modeLabel() }}</span></td>
                            <td><span class="badge {{ $log->statusBadgeClass() }}">{{ $log->statusLabel() }}</span></td>
                            <td>{{ $log->targetTenant?->name ?: 'Default / Global' }}</td>
                            <td>{{ $log->created_at->format('d M Y') }}</td>
                            <td class="text-end">
                                @if(auth()->user()->hasPermission('demo_setup.logs'))
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.demo-setup.logs.show', $log) }}">View</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="6">No demo setup logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
