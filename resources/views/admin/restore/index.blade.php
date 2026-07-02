@extends('layouts.admin')

@section('title', 'Import / Restore')
@section('page-title', 'Import / Restore')

@section('content')
    @php
        $statusClasses = [
            'pending' => 'text-bg-secondary',
            'processing' => 'text-bg-warning',
            'completed' => 'text-bg-success',
            'failed' => 'text-bg-danger',
        ];
    @endphp

    <div class="alert alert-warning">
        <strong>Safe content restore only.</strong>
        This tool imports selected CMS content modules. It does not restore users, roles, permissions, private logs, leads, subscribers, analytics, payments, mail settings, or full database backups.
    </div>

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Content import manager</h2>
            <p class="text-secondary mb-0">Preview JSON or ZIP content exports, then append or replace selected safe modules.</p>
        </div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('restore.logs'))
                <a class="btn btn-outline-primary" href="{{ route('admin.restore.logs') }}">View restore logs</a>
            @endif
            @if(auth()->user()->hasPermission('restore.create'))
                <a class="btn btn-primary" href="{{ route('admin.restore.create') }}">Import content</a>
            @endif
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([['Total', $summary['total'], 'primary'], ['Pending', $summary['pending'], 'secondary'], ['Completed', $summary['completed'], 'success'], ['Failed', $summary['failed'], 'danger']] as [$label, $value, $color])
            <div class="col-6 col-lg-3">
                <div class="card content-card h-100 border-start border-4 border-{{ $color }}">
                    <div class="card-body">
                        <div class="small text-secondary mb-1">{{ $label }}</div>
                        <div class="h3 mb-0">{{ $value }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h3 class="h6 mb-0">Recent restore logs</h3>
                    @if(auth()->user()->hasPermission('restore.logs'))
                        <a class="btn btn-sm btn-light" href="{{ route('admin.restore.logs') }}">All logs</a>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>File</th>
                                <th>Mode</th>
                                <th>Status</th>
                                @if($tenantEnabled)<th>Tenant</th>@endif
                                <th>Created</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentLogs as $log)
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-break">{{ $log->file_name ?: 'Import file' }}</div>
                                        <div class="small text-secondary">{{ $log->typeLabel() }}</div>
                                    </td>
                                    <td><span class="badge {{ $log->modeBadgeClass() }}">{{ $log->modeLabel() }}</span></td>
                                    <td><span class="badge {{ $statusClasses[$log->status] ?? 'text-bg-secondary' }}">{{ $log->statusLabel() }}</span></td>
                                    @if($tenantEnabled)<td>{{ $log->targetTenant?->name ?: 'Default / Global' }}</td>@endif
                                    <td class="text-nowrap">{{ $log->created_at->format('d M Y') }}<div class="small text-secondary">{{ $log->created_at->format('h:i A') }}</div></td>
                                    <td class="text-end">
                                        @if(auth()->user()->hasPermission('restore.logs'))
                                            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.restore.logs.show', $log) }}">View</a>
                                        @else
                                            <span class="text-secondary">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="py-5 text-center text-secondary" colspan="{{ $tenantEnabled ? 6 : 5 }}">No restore logs yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card">
                <div class="card-header">
                    <h3 class="h6 mb-0">Importable modules</h3>
                </div>
                <div class="card-body p-4">
                    @if($modules === [])
                        <div class="text-secondary">No safe content modules are available. Run migrations first.</div>
                    @else
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($modules as $module)
                                <span class="badge text-bg-light border">{{ $module['label'] }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
