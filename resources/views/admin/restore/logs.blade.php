@extends('layouts.admin')

@section('title', 'Restore Logs')
@section('page-title', 'Restore Logs')

@section('content')
    @php
        $statusClasses = [
            'pending' => 'text-bg-secondary',
            'processing' => 'text-bg-warning',
            'completed' => 'text-bg-success',
            'failed' => 'text-bg-danger',
        ];
    @endphp

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.restore.index') }}">&larr; Import / Restore</a>
            <h2 class="h5 mt-2 mb-1">Restore logs</h2>
            <p class="text-secondary mb-0">Search previews, imports, statuses, and tenant targets.</p>
        </div>
        @if(auth()->user()->hasPermission('restore.create'))
            <a class="btn btn-primary" href="{{ route('admin.restore.create') }}">Import content</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.restore.logs') }}">
                <div class="col-md-6 col-xl-4">
                    <input class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search file, message, mode, or status" aria-label="Search restore logs">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\RestoreLog::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\RestoreLog::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="restore_type">
                        <option value="">All types</option>
                        @foreach(\App\Models\RestoreLog::TYPES as $item)
                            <option value="{{ $item }}" @selected($restoreType === $item)>{{ \App\Models\RestoreLog::label($item) }}</option>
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
                @if($search !== '' || $status !== '' || $restoreType !== '' || $tenantId)
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.restore.logs') }}">Clear</a></div>
                @endif
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Type</th>
                        <th>Mode</th>
                        <th>Status</th>
                        <th>Tenant</th>
                        <th>Created by</th>
                        <th>Created</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none text-break" href="{{ route('admin.restore.logs.show', $log) }}">{{ $log->file_name ?: 'Import file' }}</a>
                                <div class="small text-secondary text-truncate" style="max-width: 18rem;">{{ $log->message }}</div>
                            </td>
                            <td>{{ $log->typeLabel() }}</td>
                            <td><span class="badge {{ $log->modeBadgeClass() }}">{{ $log->modeLabel() }}</span></td>
                            <td><span class="badge {{ $statusClasses[$log->status] ?? 'text-bg-secondary' }}">{{ $log->statusLabel() }}</span></td>
                            <td>{{ $log->targetTenant?->name ?: 'Default / Global' }}</td>
                            <td>{{ $log->creator?->name ?: 'System' }}</td>
                            <td class="text-nowrap">{{ $log->created_at->format('d M Y') }}<div class="small text-secondary">{{ $log->created_at->format('h:i A') }}</div></td>
                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.restore.logs.show', $log) }}">View</a></td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="8">No restore logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
            <div class="card-footer py-3">{{ $logs->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
