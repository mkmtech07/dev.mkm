@extends('layouts.admin')

@section('title', 'Restore Log')
@section('page-title', 'Restore Log')

@section('content')
    @php
        $statusClasses = [
            'pending' => 'text-bg-secondary',
            'processing' => 'text-bg-warning',
            'completed' => 'text-bg-success',
            'failed' => 'text-bg-danger',
        ];
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.restore.logs') }}">&larr; Restore logs</a>
            <div class="d-flex align-items-center flex-wrap gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $restoreLog->file_name ?: 'Restore log #'.$restoreLog->id }}</h2>
                <span class="badge {{ $statusClasses[$restoreLog->status] ?? 'text-bg-secondary' }}">{{ $restoreLog->statusLabel() }}</span>
                <span class="badge {{ $restoreLog->modeBadgeClass() }}">{{ $restoreLog->modeLabel() }}</span>
            </div>
            <p class="text-secondary mt-1 mb-0">{{ $restoreLog->typeLabel() }} #{{ $restoreLog->id }}</p>
        </div>
        @if(auth()->user()->hasPermission('restore.create'))
            <a class="btn btn-primary" href="{{ route('admin.restore.create') }}">New import</a>
        @endif
    </div>

    @if($restoreLog->status === 'failed')
        <div class="alert alert-danger">{{ $restoreLog->message ?: 'Restore failed.' }}</div>
    @elseif($restoreLog->status === 'completed')
        <div class="alert alert-success">{{ $restoreLog->message ?: 'Restore completed.' }}</div>
    @elseif($restoreLog->status === 'pending')
        <div class="alert alert-info">{{ $restoreLog->message ?: 'Preview generated and waiting for confirmation.' }}</div>
    @else
        <div class="alert alert-warning">{{ $restoreLog->message ?: 'Restore is processing.' }}</div>
    @endif

    <div class="row g-4">
        <div class="col-xl-5">
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Log details</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-5 text-secondary fw-normal">File name</dt>
                        <dd class="col-sm-7 text-break">{{ $restoreLog->file_name ?: 'Not recorded' }}</dd>
                        <dt class="col-sm-5 text-secondary fw-normal">Private path</dt>
                        <dd class="col-sm-7 text-break"><code>{{ $restoreLog->file_path ?: 'Not stored' }}</code></dd>
                        <dt class="col-sm-5 text-secondary fw-normal">Tenant</dt>
                        <dd class="col-sm-7">{{ $restoreLog->targetTenant?->name ?: 'Default / Global' }}</dd>
                        <dt class="col-sm-5 text-secondary fw-normal">Created by</dt>
                        <dd class="col-sm-7">{{ $restoreLog->creator?->name ?: 'System' }}</dd>
                        <dt class="col-sm-5 text-secondary fw-normal">Started</dt>
                        <dd class="col-sm-7">{{ $restoreLog->started_at?->format('d M Y, h:i A') ?: 'Not started' }}</dd>
                        <dt class="col-sm-5 text-secondary fw-normal">Completed</dt>
                        <dd class="col-sm-7">{{ $restoreLog->completed_at?->format('d M Y, h:i A') ?: 'Not completed' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-xl-7">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Selected modules</h3></div>
                <div class="card-body p-4">
                    @forelse((array) $restoreLog->selected_modules as $module)
                        <span class="badge text-bg-light border me-1 mb-1">{{ \App\Models\RestoreLog::label($module) }}</span>
                    @empty
                        <div class="text-secondary">No modules recorded.</div>
                    @endforelse
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Restored counts</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Module</th><th>Table counts</th></tr></thead>
                        <tbody>
                            @forelse((array) $restoreLog->restored_counts as $module => $counts)
                                <tr>
                                    <td class="fw-semibold">{{ \App\Models\RestoreLog::label($module) }}</td>
                                    <td class="small">
                                        @foreach((array) $counts as $table => $count)
                                            <span class="d-inline-block me-3"><code>{{ $table }}</code>: {{ $count }}</span>
                                        @endforeach
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="2">No restored counts recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Skipped modules and tables</h3></div>
                <div class="card-body p-4">
                    @if($restoreLog->skipped_modules)
                        <ul class="mb-0">
                            @foreach((array) $restoreLog->skipped_modules as $key => $message)
                                <li><code>{{ $key }}</code>: {{ is_array($message) ? json_encode($message) : $message }}</li>
                            @endforeach
                        </ul>
                    @else
                        <div class="text-secondary">No skipped modules recorded.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
