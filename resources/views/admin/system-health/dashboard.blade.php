@extends('layouts.admin')

@section('title', 'System Health')
@section('page-title', 'System Health')

@section('content')
    @php
        $statusClasses = [
            'success' => 'text-bg-success',
            'warning' => 'text-bg-warning',
            'danger' => 'text-bg-danger',
            'skipped' => 'text-bg-secondary',
        ];
        $borderClasses = [
            'success' => 'border-success',
            'warning' => 'border-warning',
            'danger' => 'border-danger',
            'skipped' => 'border-secondary',
        ];
        $overallLabels = [
            'success' => 'Ready',
            'warning' => 'Needs Attention',
            'danger' => 'Critical Issues',
        ];
        $overall = $report['overall_status'];
        $canRun = auth()->user()->hasPermission('system_health.run');
        $canFix = auth()->user()->hasPermission('system_health.fix');
    @endphp

    <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">System readiness dashboard</h2>
            <p class="text-secondary mb-0">Last checked {{ \Illuminate\Support\Carbon::parse($report['generated_at'])->format('d M Y, h:i A') }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($canRun)
                <form method="POST" action="{{ route('admin.system-health.run') }}">
                    @csrf
                    <button class="btn btn-primary" type="submit">Run Health Check</button>
                </form>
            @endif
            <a class="btn btn-light" href="{{ route('admin.system-health.dashboard') }}">Refresh</a>
            @if(auth()->user()->hasPermission('maintenance_tools.view'))
                <a class="btn btn-outline-secondary" href="{{ route('admin.maintenance-tools.index') }}">Cache Tools</a>
            @endif
            <button class="btn btn-outline-secondary" type="button" data-copy-health-report>Copy Report</button>
            <a class="btn btn-outline-primary" href="{{ route('admin.system-health.report') }}">Download Report JSON</a>
        </div>
    </div>

    <div class="card content-card border-start border-4 {{ $borderClasses[$overall] ?? 'border-secondary' }} mb-4">
        <div class="card-body p-4">
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <span class="badge {{ $statusClasses[$overall] ?? 'text-bg-secondary' }} mb-3">{{ $overallLabels[$overall] ?? ucfirst($overall) }}</span>
                    <h3 class="h4 fw-bold mb-2">Health score: {{ $report['score'] }}%</h3>
                    <div class="progress mb-3" style="height: 10px;">
                        <div class="progress-bar bg-{{ $overall === 'danger' ? 'danger' : ($overall === 'warning' ? 'warning' : 'success') }}" role="progressbar" style="width: {{ $report['score'] }}%;" aria-valuenow="{{ $report['score'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <p class="text-secondary mb-0">Passed, warning, failed, and skipped checks are grouped below for production and client-demo review.</p>
                </div>
                <div class="col-lg-4">
                    <div class="row g-2">
                        @foreach ([
                            ['Passed', 'success', $report['summary']['success']],
                            ['Warnings', 'warning', $report['summary']['warning']],
                            ['Failed', 'danger', $report['summary']['danger']],
                            ['Skipped', 'secondary', $report['summary']['skipped']],
                        ] as [$label, $color, $value])
                            <div class="col-6">
                                <div class="border rounded-2 p-3 h-100">
                                    <div class="small text-secondary">{{ $label }}</div>
                                    <div class="h4 mb-0 text-{{ $color }}">{{ $value }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($canFix)
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-0">Safe Quick Actions</h2>
            </div>
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-8">
                        @if(auth()->user()->hasPermission('maintenance_tools.view'))
                            <p class="small text-secondary mb-3">
                                For audited cache clears, storage checks, rebuild actions, and logs, open
                                <a href="{{ route('admin.maintenance-tools.index') }}">Cache / Performance Tools</a>.
                            </p>
                        @endif
                        <form class="row g-2 align-items-end" method="POST" action="{{ route('admin.system-health.cache.clear') }}">
                            @csrf
                            <div class="col-12">
                                <label class="form-label">Clear Laravel caches</label>
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach (['application' => 'Application', 'config' => 'Config', 'route' => 'Route', 'view' => 'View'] as $value => $label)
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="caches[]" value="{{ $value }}" id="cache_{{ $value }}" checked>
                                            <label class="form-check-label" for="cache_{{ $value }}">{{ $label }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="col-auto">
                                <button class="btn btn-outline-primary" type="submit">Clear Selected Caches</button>
                            </div>
                        </form>
                    </div>
                    <div class="col-lg-4 text-lg-end">
                        <form method="POST" action="{{ route('admin.system-health.storage.link') }}">
                            @csrf
                            <button class="btn btn-outline-success" type="submit">Create Storage Link</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="row g-4">
        @foreach($report['categories'] as $category)
            <div class="col-12">
                @include('admin.system-health.details', ['category' => $category, 'statusClasses' => $statusClasses])
            </div>
        @endforeach
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelector('[data-copy-health-report]')?.addEventListener('click', async (event) => {
            const report = @json($report, JSON_PRETTY_PRINT);
            const button = event.currentTarget;
            try {
                await navigator.clipboard.writeText(JSON.stringify(report, null, 2));
                const original = button.textContent;
                button.textContent = 'Copied';
                setTimeout(() => button.textContent = original, 1600);
            } catch (error) {
                button.textContent = 'Copy Failed';
                setTimeout(() => button.textContent = 'Copy Report', 1600);
            }
        });
    </script>
@endpush
