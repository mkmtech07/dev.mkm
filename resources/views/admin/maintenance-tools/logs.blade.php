@extends('layouts.admin')

@section('title', 'Maintenance Logs')
@section('page-title', 'Maintenance Logs')

@section('content')
    @php
        $statusClasses = [
            'success' => 'text-bg-success',
            'failed' => 'text-bg-danger',
        ];
    @endphp

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.maintenance-tools.index') }}">&larr; Cache / Performance Tools</a>
            <h2 class="h5 mt-2 mb-1">Maintenance logs</h2>
            <p class="text-secondary mb-0">Audited cache, storage, and rebuild actions.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.maintenance-tools.index') }}">Open Tools</a>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.maintenance-tools.logs') }}">
                <div class="col-md-6 col-xl-5">
                    <input class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search action, command, message, or user" aria-label="Search maintenance logs">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\MaintenanceLog::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\MaintenanceLog::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
                @if($search !== '' || $status !== '')
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.maintenance-tools.logs') }}">Clear</a></div>
                @endif
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Action</th>
                        <th>Command</th>
                        <th>Status</th>
                        <th>Executor</th>
                        <th>IP</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="min-w-0">
                                <div class="fw-semibold">{{ \App\Models\MaintenanceLog::label($log->action) }}</div>
                                <div class="small text-secondary text-break">{{ $log->message ?: 'No message recorded.' }}</div>
                                @if($log->output)
                                    <details class="small mt-2">
                                        <summary>Output</summary>
                                        <pre class="mt-2 mb-0 text-break">{{ $log->output }}</pre>
                                    </details>
                                @endif
                            </td>
                            <td><code>{{ $log->command ?: 'status check' }}</code></td>
                            <td><span class="badge {{ $statusClasses[$log->status] ?? 'text-bg-secondary' }}">{{ \App\Models\MaintenanceLog::label($log->status) }}</span></td>
                            <td>{{ $log->executor?->name ?: 'System' }}</td>
                            <td>{{ $log->ip_address ?: '-' }}</td>
                            <td class="text-nowrap">
                                {{ $log->created_at?->format('d M Y') }}
                                <div class="small text-secondary">{{ $log->created_at?->format('h:i A') }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="6">No maintenance logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
            <div class="card-footer py-3">{{ $logs->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
