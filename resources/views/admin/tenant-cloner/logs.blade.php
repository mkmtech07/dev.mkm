@extends('layouts.admin')

@section('title', 'Clone Logs')
@section('page-title', 'Clone Logs')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Tenant clone logs</h2>
            <p class="text-secondary mb-0">Review template clone status, counts, and messages.</p>
        </div>
        @if(auth()->user()->hasPermission('tenant_cloner.view'))
            <a class="btn btn-primary" href="{{ route('admin.tenant-cloner.create') }}">New clone</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.tenant-cloner.logs') }}">
                <div class="col-md-6">
                    <label class="visually-hidden" for="search">Search logs</label>
                    <input class="form-control" id="search" name="search" type="search" value="{{ $search }}" placeholder="Search template, tenant, status message">
                </div>
                <div class="col-sm-4 col-md-2">
                    <label class="visually-hidden" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\TenantCloneLog::STATUSES as $option)
                            <option value="{{ $option }}" @selected($status === $option)>{{ str($option)->title() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                </div>
                @if($search !== '' || $status !== '')
                    <div class="col-auto">
                        <a class="btn btn-light" href="{{ route('admin.tenant-cloner.logs') }}">Clear</a>
                    </div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Log</th>
                        <th scope="col">Template</th>
                        <th scope="col">Tenants</th>
                        <th scope="col">Status</th>
                        <th scope="col">Completed</th>
                        <th class="text-end" scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td>#{{ $log->id }}</td>
                            <td>
                                <div>{{ $log->tenantTemplate?->name ?: 'Tenant to tenant' }}</div>
                                <div class="text-secondary small">{{ str($log->clone_type)->replace('_', ' ')->title() }}</div>
                            </td>
                            <td>
                                <div>{{ $log->sourceTenant?->name ?: 'Deleted source' }}</div>
                                <div class="text-secondary small">to {{ $log->targetTenant?->name ?: 'Deleted target' }}</div>
                            </td>
                            <td><span class="badge {{ $log->statusBadgeClass() }}">{{ $log->statusLabel() }}</span></td>
                            <td>{{ $log->completed_at?->toDayDateTimeString() ?: 'In progress' }}</td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tenant-cloner.logs.show', $log) }}">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="6">No clone logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="card-footer py-3">
                {{ $logs->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
