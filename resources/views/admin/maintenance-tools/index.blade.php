@extends('layouts.admin')

@section('title', 'Cache / Performance Tools')
@section('page-title', 'Cache / Performance Tools')

@section('content')
    @php
        $canRun = auth()->user()->hasPermission('maintenance_tools.run');
        $canLogs = auth()->user()->hasPermission('maintenance_tools.logs');
        $statusClass = fn (bool $ok) => $ok ? 'text-bg-success' : 'text-bg-warning';
        $statusLabel = fn (bool $ok) => $ok ? 'OK' : 'Needs review';
        $overview = [
            ['Environment', $performanceInfo['app_env'], 'text-bg-light'],
            ['Debug Mode', $performanceInfo['debug_enabled'] ? 'Enabled' : 'Disabled', $performanceInfo['debug_enabled'] ? 'text-bg-warning' : 'text-bg-success'],
            ['Cache Driver', $performanceInfo['cache_driver'], 'text-bg-light'],
            ['Queue Driver', $performanceInfo['queue_driver'], 'text-bg-light'],
            ['Session Driver', $performanceInfo['session_driver'], 'text-bg-light'],
            ['PHP', $performanceInfo['php_version'], 'text-bg-light'],
            ['Laravel', $performanceInfo['laravel_version'], 'text-bg-light'],
            ['Opcache', $performanceInfo['opcache_enabled'] ? 'Enabled' : 'Disabled', $performanceInfo['opcache_enabled'] ? 'text-bg-success' : 'text-bg-secondary'],
        ];
        $cacheActions = [
            ['Application Cache', 'cache:clear', route('admin.maintenance-tools.clear-cache'), 'Clear application cache now?'],
            ['Config Cache', 'config:clear', route('admin.maintenance-tools.clear-config'), 'Clear config cache now?'],
            ['Route Cache', 'route:clear', route('admin.maintenance-tools.clear-route'), 'Clear route cache now?'],
            ['View Cache', 'view:clear', route('admin.maintenance-tools.clear-view'), 'Clear compiled views now?'],
            ['Optimize Clear', 'optimize:clear', route('admin.maintenance-tools.optimize-clear'), 'Clear all optimized Laravel cache files now?'],
            ['Compiled Files', 'clear-compiled', route('admin.maintenance-tools.clear-compiled'), 'Clear compiled class files now?'],
        ];
        $rebuildActions = [
            ['Config Cache', 'config:cache', route('admin.maintenance-tools.config-cache'), 'Rebuild config cache? Verify configuration files are stable before continuing.'],
            ['Route Cache', 'route:cache', route('admin.maintenance-tools.route-cache'), 'Rebuild route cache? Routes using closures can make this fail.'],
            ['View Cache', 'view:cache', route('admin.maintenance-tools.view-cache'), 'Rebuild view cache now?'],
        ];
    @endphp

    <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Safe cache and performance console</h2>
            <p class="text-secondary mb-0">Whitelisted maintenance actions with audit logs and basic runtime status.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light" href="{{ route('admin.system-health.dashboard') }}">System Health</a>
            @if($canLogs)
                <a class="btn btn-outline-primary" href="{{ route('admin.maintenance-tools.logs') }}">Maintenance Logs</a>
            @endif
            <a class="btn btn-outline-secondary" href="{{ route('admin.maintenance-tools.index') }}">Refresh</a>
        </div>
    </div>

    @if(! $installed)
        <div class="alert alert-danger">Maintenance tools are available only after installation is complete.</div>
    @elseif(! $installerLocked)
        <div class="alert alert-warning">Installer lock was not detected. Confirm the installer is locked before using production maintenance tools.</div>
    @endif

    @if($performanceInfo['debug_enabled'])
        <div class="alert alert-warning">Debug mode is enabled. Disable debug mode before production delivery.</div>
    @endif

    @if(session('maintenance_output'))
        <div class="card content-card mb-4">
            <div class="card-header">
                <h3 class="h6 mb-0">Last command output</h3>
            </div>
            <div class="card-body">
                <pre class="mb-0 small text-break">{{ session('maintenance_output') }}</pre>
            </div>
        </div>
    @endif

    <div class="row g-4 mb-4">
        @foreach($overview as [$label, $value, $badgeClass])
            <div class="col-sm-6 col-xl-3">
                <div class="card content-card h-100">
                    <div class="card-body">
                        <div class="small text-secondary">{{ $label }}</div>
                        <span class="badge {{ $badgeClass }} mt-2">{{ $value }}</span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="h6 mb-0">Cache Status</h3>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-column gap-3">
                        @foreach([
                            ['Config cached', (bool) $cacheStatus['config_cached']],
                            ['Routes cached', (bool) $cacheStatus['routes_cached']],
                            ['Bootstrap cache writable', (bool) $cacheStatus['bootstrap_cache_writable']],
                        ] as [$label, $ok])
                            <div class="d-flex justify-content-between gap-3 border-bottom pb-2">
                                <span>{{ $label }}</span>
                                <span class="badge {{ $statusClass($ok) }}">{{ $statusLabel($ok) }}</span>
                            </div>
                        @endforeach
                        <div class="d-flex justify-content-between gap-3">
                            <span>Compiled views</span>
                            <span class="badge text-bg-light">{{ number_format((int) $cacheStatus['compiled_views']) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="h6 mb-0">Storage Status</h3>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-column gap-3">
                        @foreach([
                            ['Storage writable', (bool) $storageStatus['storage_writable']],
                            ['storage/app/public exists', (bool) $storageStatus['storage_app_public_exists']],
                            ['storage/app/public writable', (bool) $storageStatus['storage_app_public_writable']],
                            ['public/storage available', (bool) $storageStatus['public_storage_exists']],
                            ['public/storage is symlink', (bool) $storageStatus['public_storage_is_link']],
                        ] as [$label, $ok])
                            <div class="d-flex justify-content-between gap-3 border-bottom pb-2">
                                <span>{{ $label }}</span>
                                <span class="badge {{ $statusClass($ok) }}">{{ $statusLabel($ok) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-8">
            <div class="card content-card h-100">
                <div class="card-header d-flex align-items-center justify-content-between gap-3">
                    <h3 class="h6 mb-0">Clear Cache</h3>
                    <span class="badge text-bg-light">Whitelisted</span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        @foreach($cacheActions as [$label, $command, $route, $confirm])
                            <div class="col-md-6 col-xl-4">
                                <form method="POST" action="{{ $route }}" data-maintenance-form data-confirm="{{ $confirm }}">
                                    @csrf
                                    <button class="btn btn-outline-primary w-100 d-flex align-items-center justify-content-between gap-2" type="submit" @disabled(! $canRun || ! $installed)>
                                        <span>{{ $label }}</span>
                                        <code class="small">{{ $command }}</code>
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="h6 mb-0">Storage Link</h3>
                </div>
                <div class="card-body d-flex flex-column gap-3">
                    <p class="text-secondary small mb-0">Check or create the public storage link used for uploaded media.</p>
                    <form method="POST" action="{{ route('admin.maintenance-tools.check-storage') }}" data-maintenance-form>
                        @csrf
                        <button class="btn btn-outline-secondary w-100" type="submit" @disabled(! $canRun || ! $installed)>Check Storage Link</button>
                    </form>
                    <form method="POST" action="{{ route('admin.maintenance-tools.storage-link') }}" data-maintenance-form data-confirm="Create public/storage link if it is missing?">
                        @csrf
                        <button class="btn btn-outline-success w-100" type="submit" @disabled(! $canRun || ! $installed)>Create Storage Link</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-8">
            <div class="card content-card h-100 border-start border-4 border-warning">
                <div class="card-header">
                    <h3 class="h6 mb-0">Rebuild Performance Caches</h3>
                </div>
                <div class="card-body">
                    <p class="text-secondary small">Use rebuild actions after confirming routes, views, and configuration are stable. Failures are logged and notify admins.</p>
                    <div class="row g-3">
                        @foreach($rebuildActions as [$label, $command, $route, $confirm])
                            <div class="col-md-4">
                                <form method="POST" action="{{ $route }}" data-maintenance-form data-confirm="{{ $confirm }}">
                                    @csrf
                                    <button class="btn btn-warning w-100 d-flex align-items-center justify-content-between gap-2" type="submit" @disabled(! $canRun || ! $installed)>
                                        <span>{{ $label }}</span>
                                        <code class="small text-body">{{ $command }}</code>
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="h6 mb-0">Latest Action</h3>
                </div>
                <div class="card-body">
                    @if($latestLog)
                        <div class="d-flex justify-content-between gap-3 mb-2">
                            <span class="fw-semibold">{{ \App\Models\MaintenanceLog::label($latestLog->action) }}</span>
                            <span class="badge {{ $latestLog->statusBadgeClass() }}">{{ \App\Models\MaintenanceLog::label($latestLog->status) }}</span>
                        </div>
                        <div class="small text-secondary">{{ $latestLog->message }}</div>
                        <div class="small text-secondary mt-2">{{ $latestLog->created_at?->format('d M Y, h:i A') }} by {{ $latestLog->executor?->name ?: 'System' }}</div>
                    @else
                        <div class="empty-state">No maintenance actions have been logged yet.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="h6 mb-0">Allowed Commands</h3>
                </div>
                <div class="card-body">
                    @foreach($allowedCommands as $command)
                        <code class="badge text-bg-light border me-1 mb-2">{{ $command }}</code>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="h6 mb-0">Blocked Examples</h3>
                </div>
                <div class="card-body">
                    @foreach($blockedCommandExamples as $command)
                        <code class="badge text-bg-secondary me-1 mb-2">{{ $command }}</code>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-maintenance-form]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                const message = form.getAttribute('data-confirm');
                if (message && ! window.confirm(message)) {
                    event.preventDefault();
                    return;
                }

                const button = form.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = true;
                    button.dataset.originalText = button.textContent;
                    button.textContent = 'Working...';
                }
            });
        });
    </script>
@endpush
