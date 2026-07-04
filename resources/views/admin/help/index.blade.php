@extends('layouts.admin')

@section('title', 'Help / Documentation')
@section('page-title', 'Help / Documentation')

@section('breadcrumb')
    <span>Admin</span> / <span>Help</span>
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

    .help-topic-card {
        transition: border-color 0.15s ease, transform 0.15s ease;
    }

    .help-topic-card:hover {
        border-color: #bfdbfe;
        transform: translateY(-1px);
    }
</style>
@endpush

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <p class="text-secondary mb-0">
                Internal CMS documentation for setup, daily content updates, delivery checks, and safe maintenance.
            </p>
        </div>
        <span class="badge text-bg-light border align-self-start align-self-lg-center">
            {{ $docs->count() }} {{ Str::plural('topic', $docs->count()) }}
        </span>
    </div>

    <div class="card content-card mb-4">
        <div class="card-body p-4">
            <label class="form-label fw-semibold" for="help-search">Search documentation</label>
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input
                    class="form-control"
                    id="help-search"
                    type="search"
                    placeholder="Search title, description, or keyword"
                    autocomplete="off"
                    data-help-search
                >
            </div>
            <div class="small text-secondary mt-2">
                <span data-help-count>{{ $docs->count() }}</span> of {{ $docs->count() }} topics shown.
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-8">
            <div class="card content-card h-100">
                <div class="card-header">
                    <h2 class="h5 mb-1">{{ $quickStart['title'] ?? 'Quick start' }}</h2>
                    <p class="small text-secondary mb-0">A safe order for first setup and client handover.</p>
                </div>
                <div class="card-body p-4">
                    <ol class="list-group list-group-numbered list-group-flush">
                        @foreach (($quickStart['steps'] ?? []) as $step)
                            <li class="list-group-item px-0 d-flex align-items-start gap-2">
                                <span class="ms-2">{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card content-card h-100 border-start border-4 border-warning">
                <div class="card-header">
                    <h2 class="h5 mb-1">Important warnings</h2>
                    <p class="small text-secondary mb-0">Keep client data, routes, and backups protected.</p>
                </div>
                <div class="card-body p-4">
                    <ul class="mb-0 ps-3">
                        @foreach ($warnings as $warning)
                            <li class="mb-2">{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>

    @if ($quickLinks !== [])
        <div class="card content-card mb-4">
            <div class="card-header d-flex flex-column flex-md-row justify-content-between gap-2">
                <div>
                    <h2 class="h5 mb-1">Related admin actions</h2>
                    <p class="small text-secondary mb-0">Only links available in this installation and allowed for your role are shown.</p>
                </div>
            </div>
            <div class="card-body p-4">
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($quickLinks as $link)
                        <a class="btn btn-outline-primary btn-sm" href="{{ $link['url'] }}">
                            <i class="bi bi-arrow-right-circle me-1"></i>{{ $link['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @if ($popularDocs->isNotEmpty())
        <section class="mb-4" data-help-popular>
            <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
                <h2 class="h5 mb-0">Popular topics</h2>
                <span class="small text-secondary">Common handover questions</span>
            </div>
            <div class="row g-4">
                @foreach ($popularDocs as $doc)
                    <div class="col-md-6 col-xl-3">
                        <a class="card content-card help-topic-card h-100 text-decoration-none text-reset" href="{{ $doc['url'] }}">
                            <div class="card-body p-4">
                                <div class="help-icon mb-3"><i class="bi {{ $doc['icon'] }}"></i></div>
                                <h3 class="h6 mb-2">{{ $doc['title'] }}</h3>
                                <p class="small text-secondary mb-0">{{ $doc['description'] }}</p>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section>
        <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
            <h2 class="h5 mb-0">All documentation</h2>
            <span class="small text-secondary">Searchable by title, description, and keywords</span>
        </div>

        <div class="row g-4" data-help-grid>
            @foreach ($docs as $doc)
                @php($searchText = strtolower($doc['title'].' '.$doc['description'].' '.implode(' ', $doc['keywords']).' '.implode(' ', $doc['aliases'] ?? [])))
                <div class="col-md-6 col-xl-4" data-help-card data-help-text="{{ $searchText }}">
                    <a class="card content-card help-topic-card h-100 text-decoration-none text-reset" href="{{ $doc['url'] }}">
                        <div class="card-body p-4">
                            <div class="d-flex align-items-start gap-3 mb-3">
                                <div class="help-icon"><i class="bi {{ $doc['icon'] }}"></i></div>
                                <div class="min-w-0">
                                    <h3 class="h6 mb-1">{{ $doc['title'] }}</h3>
                                    <div class="small text-secondary">{{ count($doc['sections']) }} {{ Str::plural('section', count($doc['sections'])) }}</div>
                                </div>
                            </div>
                            <p class="text-secondary mb-3">{{ $doc['description'] }}</p>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach (array_slice($doc['keywords'], 0, 3) as $keyword)
                                    <span class="badge text-bg-light border">{{ $keyword }}</span>
                                @endforeach
                                @if ($doc['related_links'] !== [])
                                    <span class="badge text-bg-primary">{{ count($doc['related_links']) }} {{ Str::plural('link', count($doc['related_links'])) }}</span>
                                @endif
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach

            <div class="col-12 d-none" data-help-empty>
                <div class="card content-card">
                    <div class="card-body p-5 text-center">
                        <div class="help-icon mx-auto mb-3"><i class="bi bi-search"></i></div>
                        <h3 class="h5">No matching help topics</h3>
                        <p class="text-secondary mb-0">Try searching for a module name such as pages, leads, backup, cache, or SEO.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
<script>
(() => {
    const input = document.querySelector('[data-help-search]');
    if (!input) {
        return;
    }

    const cards = Array.from(document.querySelectorAll('[data-help-card]'));
    const count = document.querySelector('[data-help-count]');
    const empty = document.querySelector('[data-help-empty]');
    const popular = document.querySelector('[data-help-popular]');

    const filterCards = () => {
        const query = input.value.trim().toLowerCase();
        let visible = 0;

        cards.forEach((card) => {
            const matches = query === '' || (card.dataset.helpText || '').includes(query);
            card.classList.toggle('d-none', !matches);
            if (matches) {
                visible += 1;
            }
        });

        if (count) {
            count.textContent = String(visible);
        }
        if (empty) {
            empty.classList.toggle('d-none', visible !== 0);
        }
        if (popular) {
            popular.classList.toggle('d-none', query !== '');
        }
    };

    input.addEventListener('input', filterCards);
    filterCards();
})();
</script>
@endpush
