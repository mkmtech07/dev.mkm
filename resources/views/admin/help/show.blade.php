@extends('layouts.admin')

@section('title', $doc['title'].' Help')
@section('page-title', $doc['title'])

@section('breadcrumb')
    <a href="{{ route('admin.help.index') }}">Help</a> / <span>{{ $doc['title'] }}</span>
@endsection

@push('styles')
<style>
    .help-icon {
        align-items: center;
        background: #e0f2fe;
        border-radius: 0.5rem;
        color: #0369a1;
        display: inline-flex;
        flex: 0 0 auto;
        font-size: 1.2rem;
        height: 2.75rem;
        justify-content: center;
        width: 2.75rem;
    }

    .help-step-number {
        align-items: center;
        background: #eff6ff;
        border-radius: 0.5rem;
        color: #1d4ed8;
        display: inline-flex;
        flex: 0 0 auto;
        font-weight: 700;
        height: 2rem;
        justify-content: center;
        width: 2rem;
    }

    @media print {
        body {
            background: #fff;
        }

        .admin-sidebar,
        .admin-header,
        .admin-footer,
        .print-hidden {
            display: none !important;
        }

        .admin-main {
            margin-left: 0 !important;
        }

        .admin-content {
            padding: 0 !important;
        }

        .content-card {
            border: 0 !important;
            box-shadow: none !important;
        }
    }
</style>
@endpush

@section('content')
    <div class="d-flex flex-wrap gap-2 mb-4 print-hidden">
        <a class="btn btn-light" href="{{ route('admin.help.index') }}">
            <i class="bi bi-arrow-left me-1"></i>Back to Help
        </a>
        <button class="btn btn-outline-secondary" type="button" data-help-print>
            <i class="bi bi-printer me-1"></i>Print
        </button>
        @foreach ($doc['related_links'] as $link)
            <a class="btn btn-outline-primary" href="{{ $link['url'] }}">
                <i class="bi bi-box-arrow-up-right me-1"></i>{{ $link['label'] }}
            </a>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-body p-4 p-lg-5">
                    <div class="d-flex align-items-start gap-3 mb-4">
                        <div class="help-icon"><i class="bi {{ $doc['icon'] }}"></i></div>
                        <div>
                            <h2 class="h4 mb-2">{{ $doc['title'] }}</h2>
                            <p class="text-secondary mb-0">{{ $doc['description'] }}</p>
                        </div>
                    </div>

                    @foreach ($doc['sections'] as $section)
                        <section id="section-{{ $loop->iteration }}" class="{{ $loop->first ? '' : 'border-top mt-4 pt-4' }}">
                            <h3 class="h5 mb-3">{{ $section['heading'] ?? 'Section' }}</h3>

                            @if (! empty($section['description']))
                                <p class="text-secondary">{{ $section['description'] }}</p>
                            @endif

                            @if (! empty($section['steps']))
                                <div class="d-grid gap-3">
                                    @foreach ($section['steps'] as $step)
                                        <div class="d-flex align-items-start gap-3">
                                            <span class="help-step-number">{{ $loop->iteration }}</span>
                                            <div>{{ $step }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @endforeach
                </div>
            </div>

            @if ($doc['warnings'] !== [] || $doc['tips'] !== [])
                <div class="row g-4 mb-4">
                    @if ($doc['warnings'] !== [])
                        <div class="col-lg-6">
                            <div class="card content-card h-100 border-start border-4 border-warning">
                                <div class="card-header">
                                    <h2 class="h5 mb-0">Warnings</h2>
                                </div>
                                <div class="card-body p-4">
                                    <ul class="mb-0 ps-3">
                                        @foreach ($doc['warnings'] as $warning)
                                            <li class="mb-2">{{ $warning }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if ($doc['tips'] !== [])
                        <div class="col-lg-6">
                            <div class="card content-card h-100 border-start border-4 border-info">
                                <div class="card-header">
                                    <h2 class="h5 mb-0">Tips</h2>
                                </div>
                                <div class="card-body p-4">
                                    <ul class="mb-0 ps-3">
                                        @foreach ($doc['tips'] as $tip)
                                            <li class="mb-2">{{ $tip }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div class="card content-card mb-4 print-hidden">
                <div class="card-header">
                    <h2 class="h5 mb-1">Related admin links</h2>
                    <p class="small text-secondary mb-0">Links are shown only when the route exists and your role can access it.</p>
                </div>
                <div class="card-body p-4">
                    @forelse ($doc['related_links'] as $link)
                        <a class="btn btn-outline-primary btn-sm me-2 mb-2" href="{{ $link['url'] }}">
                            <i class="bi bi-arrow-right-circle me-1"></i>{{ $link['label'] }}
                        </a>
                    @empty
                        <p class="text-secondary mb-0">No related admin links are available for this topic and role.</p>
                    @endforelse
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header">
                    <h2 class="h5 mb-0">Troubleshooting</h2>
                </div>
                <div class="card-body p-4">
                    <p class="text-secondary">
                        If a change does not appear, check the record status, slug, menu URL, uploaded media, role permission, and cache state first.
                    </p>
                    @if ($doc['slug'] !== 'troubleshooting')
                        <a class="btn btn-light print-hidden" href="{{ route('admin.help.show', 'troubleshooting') }}">
                            <i class="bi bi-tools me-1"></i>Open troubleshooting guide
                        </a>
                    @else
                        <p class="mb-0">Start with System Health, then use Cache Tools for safe cache clears when content or route changes do not show.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-xl-4 print-hidden">
            <div class="card content-card sticky-xl-top" style="top: 96px;">
                <div class="card-header">
                    <h2 class="h6 mb-0">On this page</h2>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($doc['sections'] as $section)
                        <a class="list-group-item list-group-item-action" href="#section-{{ $loop->iteration }}">
                            {{ $section['heading'] ?? 'Section' }}
                        </a>
                    @endforeach
                </div>
                <div class="card-header border-top">
                    <h2 class="h6 mb-0">All topics</h2>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($docs as $item)
                        <a class="list-group-item list-group-item-action d-flex align-items-center gap-2 {{ $item['slug'] === $doc['slug'] ? 'active' : '' }}" href="{{ $item['url'] }}">
                            <i class="bi {{ $item['icon'] }}"></i>
                            <span>{{ $item['title'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const button = document.querySelector('[data-help-print]');
    if (!button) {
        return;
    }

    button.addEventListener('click', () => window.print());
})();
</script>
@endpush
