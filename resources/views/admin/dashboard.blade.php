@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@section('content')
    @php
        $cards = $dashboard['cards'] ?? [];
        $quickActions = $dashboard['quickActions'] ?? [];
        $recentSections = $dashboard['recentSections'] ?? [];
        $detectedModules = $dashboard['detectedModules'] ?? [];
        $skippedModules = $dashboard['skippedModules'] ?? [];
    @endphp

    <div class="row g-4">
        <div class="col-12">
            <div class="card content-card dashboard-hero">
                <div class="card-body p-4">
                    <div class="row align-items-center g-4">
                        <div class="col-lg-7">
                            <span class="badge text-bg-primary mb-3">CMS Admin</span>
                            <h2 class="fw-bold mb-2">Welcome back, {{ auth()->user()->name }}.</h2>
                            <p class="text-secondary mb-0">
                                {{ $dashboard['scopeLabel'] ?? 'CMS overview' }} refreshed {{ ($dashboard['generatedAt'] ?? now())->diffForHumans() }}.
                            </p>
                        </div>
                        <div class="col-lg-5">
                            <div class="quick-action-grid">
                                @foreach($quickActions as $action)
                                    <a class="btn btn-outline-{{ $action['tone'] }} d-flex align-items-center gap-2"
                                       href="{{ $action['url'] }}"
                                       @if($action['label'] === 'Visit Website') target="_blank" rel="noopener" @endif>
                                        <i class="bi {{ $action['icon'] }}"></i>
                                        <span>{{ $action['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @forelse($cards as $card)
            <div class="col-sm-6 col-xl-3">
                <div class="card content-card dashboard-stat-card">
                    <div class="card-body">
                        <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                            <div class="stat-icon bg-{{ $card['tone'] }}-subtle text-{{ $card['tone'] }}">
                                <i class="bi {{ $card['icon'] }}"></i>
                            </div>
                            @if($card['url'])
                                <a class="btn btn-sm btn-light" href="{{ $card['url'] }}" aria-label="Open {{ $card['label'] }}">
                                    <i class="bi bi-arrow-up-right"></i>
                                </a>
                            @endif
                        </div>
                        <div class="text-secondary small">{{ $card['label'] }}</div>
                        <div class="dashboard-stat-value my-2">{{ $card['value'] }}</div>
                        <div class="small text-secondary">{{ $card['helper'] }}</div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="empty-state">
                    <i class="bi bi-grid"></i>
                    <span>No dashboard cards are available for your permissions.</span>
                </div>
            </div>
        @endforelse

        <div class="col-12">
            <div class="row g-4">
                @forelse($recentSections as $section)
                    <div class="col-xl-6">
                        <div class="card content-card h-100">
                            <div class="card-header d-flex align-items-center justify-content-between gap-3">
                                <h3 class="dashboard-section-title">
                                    <i class="bi {{ $section['icon'] }} me-2 text-primary"></i>{{ $section['title'] }}
                                </h3>
                                @if($section['route'])
                                    <a class="btn btn-sm btn-light" href="{{ $section['route'] }}">
                                        <i class="bi bi-arrow-up-right"></i>
                                    </a>
                                @endif
                            </div>
                            <div class="card-body p-0">
                                @if($section['items'])
                                    <div class="table-responsive">
                                        <table class="table align-middle mb-0">
                                            <tbody>
                                                @foreach($section['items'] as $item)
                                                    <tr>
                                                        <td class="min-w-0">
                                                            @if($item['url'])
                                                                <a class="fw-semibold text-decoration-none text-body" href="{{ $item['url'] }}">
                                                                    {{ $item['title'] }}
                                                                </a>
                                                            @else
                                                                <span class="fw-semibold">{{ $item['title'] }}</span>
                                                            @endif
                                                            <div class="small text-secondary text-truncate">{{ $item['meta'] }}</div>
                                                        </td>
                                                        <td class="text-end">
                                                            <span class="badge {{ $item['badgeClass'] }}">{{ $item['badge'] }}</span>
                                                            @if($item['time'])
                                                                <div class="small text-secondary mt-1">{{ $item['time'] }}</div>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <div class="empty-state m-3">{{ $section['empty'] }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12">
                        <div class="empty-state">
                            <i class="bi bi-inboxes"></i>
                            <span>No recent dashboard widgets are available.</span>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="dashboard-section-title">Detected Modules</h3>
                </div>
                <div class="card-body">
                    @forelse($detectedModules as $module)
                        <span class="badge text-bg-light border me-2 mb-2">{{ $module }}</span>
                    @empty
                        <div class="empty-state">No optional modules were detected for your dashboard permissions.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h3 class="dashboard-section-title">Skipped Optional Modules</h3>
                </div>
                <div class="card-body">
                    @forelse($skippedModules as $module)
                        <span class="badge text-bg-secondary me-2 mb-2">{{ $module }}</span>
                    @empty
                        <span class="badge text-bg-success">All available modules loaded</span>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
