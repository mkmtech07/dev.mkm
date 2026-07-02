@extends('layouts.admin')

@section('title', 'Clone Log #'.$tenantCloneLog->id)
@section('page-title', 'Clone Log')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Clone log #{{ $tenantCloneLog->id }}</h2>
            <p class="text-secondary mb-0">{{ $tenantCloneLog->started_at?->toDayDateTimeString() }}</p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-light" href="{{ route('admin.tenant-cloner.logs') }}">Back to logs</a>
            @if(auth()->user()->hasPermission('tenant_cloner.view'))
                <a class="btn btn-primary" href="{{ route('admin.tenant-cloner.create') }}">New clone</a>
            @endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header">
                    <h2 class="h5 mb-1">Details</h2>
                </div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5 text-secondary fw-normal">Status</dt>
                        <dd class="col-7"><span class="badge {{ $tenantCloneLog->statusBadgeClass() }}">{{ $tenantCloneLog->statusLabel() }}</span></dd>
                        <dt class="col-5 text-secondary fw-normal">Template</dt>
                        <dd class="col-7">{{ $tenantCloneLog->tenantTemplate?->name ?: 'Tenant to tenant' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Source</dt>
                        <dd class="col-7">{{ $tenantCloneLog->sourceTenant?->name ?: 'Deleted source' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Target</dt>
                        <dd class="col-7">{{ $tenantCloneLog->targetTenant?->name ?: 'Deleted target' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Started</dt>
                        <dd class="col-7">{{ $tenantCloneLog->started_at?->toDayDateTimeString() ?: 'Not started' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Completed</dt>
                        <dd class="col-7">{{ $tenantCloneLog->completed_at?->toDayDateTimeString() ?: 'In progress' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header">
                    <h2 class="h5 mb-1">Selected modules</h2>
                </div>
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap gap-2">
                        @forelse($tenantCloneLog->selected_modules ?? [] as $module)
                            <span class="badge text-bg-light border text-dark">{{ str($module)->replace('_', ' ')->title() }}</span>
                        @empty
                            <span class="text-secondary">No modules recorded.</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header">
                    <h2 class="h5 mb-1">Message</h2>
                </div>
                <div class="card-body p-4">
                    {{ $tenantCloneLog->message ?: 'No message recorded.' }}
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header">
                    <h2 class="h5 mb-1">Cloned counts</h2>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Module</th>
                                <th scope="col">Table</th>
                                <th class="text-end" scope="col">Records</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tenantCloneLog->cloned_counts ?? [] as $module => $tables)
                                @foreach($tables as $table => $count)
                                    <tr>
                                        <td>{{ str($module)->replace('_', ' ')->title() }}</td>
                                        <td><code>{{ $table }}</code></td>
                                        <td class="text-end">{{ $count }}</td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="3">No cloned counts recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
