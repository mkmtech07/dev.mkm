@extends('layouts.admin')

@section('title', 'Demo Setup Log #'.$demoSetupLog->id)
@section('page-title', 'Demo Setup Log')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.demo-setup.logs') }}">&larr; Demo logs</a>
            <div class="d-flex align-items-center flex-wrap gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $demoSetupLog->demoTypeLabel() }} #{{ $demoSetupLog->id }}</h2>
                <span class="badge {{ $demoSetupLog->statusBadgeClass() }}">{{ $demoSetupLog->statusLabel() }}</span>
                <span class="badge {{ $demoSetupLog->modeBadgeClass() }}">{{ $demoSetupLog->modeLabel() }}</span>
            </div>
            <p class="text-secondary mt-1 mb-0">{{ $demoSetupLog->targetTenant?->name ?: 'Default / Global' }}</p>
        </div>
        @if(auth()->user()->hasPermission('demo_setup.run'))
            <a class="btn btn-primary" href="{{ route('admin.demo-setup.create') }}">Run another setup</a>
        @endif
    </div>

    @if($demoSetupLog->status === 'failed')
        <div class="alert alert-danger">{{ $demoSetupLog->message ?: 'Demo setup failed.' }}</div>
    @elseif($demoSetupLog->status === 'completed')
        <div class="alert alert-success">{{ $demoSetupLog->message ?: 'Demo setup completed.' }}</div>
    @else
        <div class="alert alert-warning">{{ $demoSetupLog->message ?: 'Demo setup is processing.' }}</div>
    @endif

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Details</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5 text-secondary fw-normal">Demo type</dt>
                        <dd class="col-7">{{ $demoSetupLog->demoTypeLabel() }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Tenant</dt>
                        <dd class="col-7">{{ $demoSetupLog->targetTenant?->name ?: 'Default / Global' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Mode</dt>
                        <dd class="col-7">{{ $demoSetupLog->modeLabel() }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Created by</dt>
                        <dd class="col-7">{{ $demoSetupLog->creator?->name ?: 'System' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Started</dt>
                        <dd class="col-7">{{ $demoSetupLog->started_at?->format('d M Y, h:i A') ?: 'Not started' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Completed</dt>
                        <dd class="col-7">{{ $demoSetupLog->completed_at?->format('d M Y, h:i A') ?: 'Not completed' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Selected modules</h3></div>
                <div class="card-body p-4">
                    @forelse((array) $demoSetupLog->selected_modules as $module)
                        <span class="badge text-bg-light border text-dark me-1 mb-1">{{ str($module)->replace('_', ' ')->title() }}</span>
                    @empty
                        <div class="text-secondary">No modules recorded.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Seeded counts</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Module</th>
                                <th>Table counts</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse((array) $demoSetupLog->seeded_counts as $module => $counts)
                                <tr>
                                    <td class="fw-semibold">{{ str($module)->replace('_', ' ')->title() }}</td>
                                    <td class="small">
                                        @forelse((array) $counts as $table => $count)
                                            <span class="d-inline-block me-3"><code>{{ $table }}</code>: {{ $count }}</span>
                                        @empty
                                            <span class="text-secondary">No records created.</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="2">No seeded counts recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Skipped modules</h3></div>
                <div class="card-body p-4">
                    @if($demoSetupLog->skipped_modules)
                        <ul class="mb-0">
                            @foreach((array) $demoSetupLog->skipped_modules as $key => $message)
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
