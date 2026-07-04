@extends('layouts.admin')

@section('title', 'Legal Pages')
@section('page-title', 'Legal Pages')

@section('content')
    @php
        $generatedCount = $legalPages->filter(fn ($item) => $item['page'])->count();
        $statusClasses = [
            'published' => 'text-bg-success',
            'draft' => 'text-bg-secondary',
            'not_generated' => 'text-bg-light',
        ];
        $statusLabels = [
            'published' => 'Published',
            'draft' => 'Draft / Hidden',
            'not_generated' => 'Not generated',
        ];
        $filtersActive = $search !== '' || $status !== '';
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Legal Page Generator</h2>
            <p class="text-secondary mb-0">Generate editable policy pages as standard CMS pages.</p>
        </div>
        @if(auth()->user()->hasPermission('legal_pages.create'))
            <a class="btn btn-primary" href="{{ route('admin.legal-pages.create') }}">
                <i class="bi bi-file-earmark-plus me-1"></i> Generate legal page
            </a>
        @endif
    </div>

    <div class="alert alert-warning border-0" role="alert">
        Generated content is a general template and should be reviewed and customized for the business before publishing.
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card content-card h-100">
                <div class="card-body">
                    <div class="small text-secondary mb-1">Page types</div>
                    <div class="h3 mb-0">{{ count($pageTypes) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card content-card h-100">
                <div class="card-body">
                    <div class="small text-secondary mb-1">Generated</div>
                    <div class="h3 mb-0">{{ $generatedCount }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card content-card h-100">
                <div class="card-body">
                    <div class="small text-secondary mb-1">Published</div>
                    <div class="h3 mb-0">{{ $legalPages->where('status', 'published')->count() }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.legal-pages.index') }}">
                <div class="col-md-6 col-xl-4">
                    <label class="visually-hidden" for="search">Search legal pages</label>
                    <input
                        class="form-control"
                        id="search"
                        name="search"
                        type="search"
                        value="{{ $search }}"
                        placeholder="Search title, type, or slug"
                    >
                </div>
                <div class="col-md-4 col-xl-3">
                    <label class="visually-hidden" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <option value="published" @selected($status === 'published')>Published</option>
                        <option value="draft" @selected($status === 'draft')>Draft / Hidden</option>
                        <option value="not_generated" @selected($status === 'not_generated')>Not generated</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                </div>
                @if($filtersActive)
                    <div class="col-auto">
                        <a class="btn btn-light" href="{{ route('admin.legal-pages.index') }}">Clear</a>
                    </div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Legal page type</th>
                        <th>Page title</th>
                        <th>Slug</th>
                        <th>Status</th>
                        <th>Last updated</th>
                        <th>Linked CMS page</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($legalPages as $item)
                        @php($page = $item['page'])
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $item['label'] }}</div>
                                <div class="small text-secondary">{{ $item['type'] }}</div>
                            </td>
                            <td>{{ $page?->title ?: $item['expected_title'] }}</td>
                            <td>
                                <code>/{{ $page?->slug ?: $item['expected_slug'] }}</code>
                            </td>
                            <td>
                                <span class="badge {{ $statusClasses[$item['status']] ?? 'text-bg-light' }}">
                                    {{ $statusLabels[$item['status']] ?? ucfirst($item['status']) }}
                                </span>
                            </td>
                            <td class="text-nowrap">
                                {{ $page?->updated_at?->format('d M Y') ?: '-' }}
                                @if($page?->updated_at)
                                    <div class="small text-secondary">{{ $page->updated_at->format('h:i A') }}</div>
                                @endif
                            </td>
                            <td>
                                @if($page)
                                    <span class="badge text-bg-light">Page #{{ $page->id }}</span>
                                @else
                                    <span class="text-secondary">Not linked</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if(! $page)
                                    @if(auth()->user()->hasPermission('legal_pages.create'))
                                        <a class="btn btn-sm btn-primary" href="{{ route('admin.legal-pages.create', ['type' => $item['type']]) }}">Generate</a>
                                    @endif
                                @else
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.legal-pages.show', $page) }}">Preview</a>
                                    @if(auth()->user()->hasPermission('legal_pages.edit'))
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.legal-pages.edit', $page) }}">Edit</a>
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.legal-pages.regenerate', $page) }}">Regenerate</a>
                                        <form class="d-inline" method="POST" action="{{ route('admin.legal-pages.link-footer', $page) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Link footer</button>
                                        </form>
                                    @endif
                                    @if($page->status)
                                        <a class="btn btn-sm btn-outline-success" href="{{ $generator->publicUrl($page) }}" target="_blank" rel="noopener">View</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('legal_pages.publish'))
                                        <form class="d-inline" method="POST" action="{{ route('admin.legal-pages.toggle-status', $page) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-sm {{ $page->status ? 'btn-outline-warning' : 'btn-outline-success' }}" type="submit">
                                                {{ $page->status ? 'Unpublish' : 'Publish' }}
                                            </button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="7">
                                No legal page types match the selected filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
