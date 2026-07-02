@extends('layouts.admin')

@section('title', 'Portfolios')
@section('page-title', 'Portfolios')

@section('content')
    @php($filtersActive = $search !== '' || $categoryId > 0 || $status !== '' || $featured !== '' || $projectType !== '')

    <form id="portfolio-sort-form" method="POST" action="{{ route('admin.portfolios.sort') }}">
        @csrf
    </form>

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Portfolio case studies</h2>
            <p class="text-secondary mb-0">Publish completed website and software work on the public portfolio pages.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('portfolios.edit'))
                <button class="btn btn-outline-primary" form="portfolio-sort-form" type="submit">Save Order</button>
            @endif
            @if(auth()->user()->hasPermission('portfolio_categories.view'))
                <a class="btn btn-light" href="{{ route('admin.portfolio-categories.index') }}">Categories</a>
            @endif
            @if(auth()->user()->hasPermission('portfolios.create'))
                <a class="btn btn-primary" href="{{ route('admin.portfolios.create') }}">Add Portfolio</a>
            @endif
        </div>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.portfolios.index') }}">
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <label class="visually-hidden" for="search">Search portfolios</label>
                    <input
                        class="form-control"
                        id="search"
                        name="search"
                        type="search"
                        value="{{ $search }}"
                        placeholder="Search title, client, or type"
                    >
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <label class="visually-hidden" for="category">Filter by category</label>
                    <select class="form-select" id="category" name="category">
                        <option value="">All categories</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <label class="visually-hidden" for="project_type">Filter by project type</label>
                    <select class="form-select" id="project_type" name="project_type">
                        <option value="">All project types</option>
                        @foreach(\App\Models\Portfolio::PROJECT_TYPES as $type)
                            <option value="{{ $type }}" @selected($projectType === $type)>{{ \App\Models\Portfolio::label($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <label class="visually-hidden" for="status">Filter by status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\Portfolio::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\Portfolio::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <label class="visually-hidden" for="featured">Filter by featured</label>
                    <select class="form-select" id="featured" name="featured">
                        <option value="">All items</option>
                        <option value="yes" @selected($featured === 'yes')>Featured</option>
                        <option value="no" @selected($featured === 'no')>Standard</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                </div>
                @if($filtersActive)
                    <div class="col-auto">
                        <a class="btn btn-light" href="{{ route('admin.portfolios.index') }}">Clear</a>
                    </div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Case Study</th>
                        <th scope="col">Client / Type</th>
                        <th scope="col">Category</th>
                        <th scope="col">Order</th>
                        <th scope="col">Status</th>
                        <th scope="col">Featured</th>
                        <th class="text-end" scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($portfolios as $portfolio)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    @if($portfolio->thumbnail)
                                        <img
                                            class="rounded object-fit-cover"
                                            src="{{ asset($portfolio->thumbnail) }}"
                                            alt=""
                                            width="84"
                                            height="60"
                                        >
                                    @else
                                        <div class="d-grid rounded bg-light text-primary fw-semibold" style="width: 84px; height: 60px; place-items: center;">CS</div>
                                    @endif
                                    <div>
                                        <a class="fw-semibold text-decoration-none" href="{{ route('admin.portfolios.show', $portfolio) }}">{{ $portfolio->title }}</a>
                                        <div class="small text-secondary">/portfolio/{{ $portfolio->slug }}</div>
                                        @if($portfolio->short_description)
                                            <div class="small text-secondary text-truncate" style="max-width: 26rem;">
                                                {{ $portfolio->short_description }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div>{{ $portfolio->client_name ?: 'No client shown' }}</div>
                                <div class="small text-secondary">{{ $portfolio->projectTypeLabel() }}</div>
                                @if($portfolio->clientProject)
                                    <div class="small text-secondary">Project: {{ $portfolio->clientProject->project_no ?: $portfolio->clientProject->project_title }}</div>
                                @endif
                            </td>
                            <td>{{ $portfolio->category?->name ?: 'Uncategorized' }}</td>
                            <td style="width: 7rem;">
                                <input
                                    class="form-control form-control-sm"
                                    form="portfolio-sort-form"
                                    name="sort_order[{{ $portfolio->id }}]"
                                    type="number"
                                    value="{{ $portfolio->sort_order }}"
                                >
                            </td>
                            <td>
                                @if(auth()->user()->hasPermission('portfolios.status'))
                                    <form method="POST" action="{{ route('admin.portfolios.toggle-status', $portfolio) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="btn btn-sm {{ $portfolio->status === 'published' ? 'btn-success' : 'btn-outline-secondary' }}" type="submit">
                                            {{ \App\Models\Portfolio::label($portfolio->status) }}
                                        </button>
                                    </form>
                                @else
                                    <span class="badge {{ $portfolio->statusBadgeClass() }}">{{ \App\Models\Portfolio::label($portfolio->status) }}</span>
                                @endif
                            </td>
                            <td>
                                @if(auth()->user()->hasPermission('portfolios.status'))
                                    <form method="POST" action="{{ route('admin.portfolios.toggle-featured', $portfolio) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="btn btn-sm {{ $portfolio->is_featured ? 'btn-warning' : 'btn-outline-secondary' }}" type="submit">
                                            {{ $portfolio->is_featured ? 'Featured' : 'Standard' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="badge {{ $portfolio->is_featured ? 'text-bg-warning' : 'text-bg-light' }}">{{ $portfolio->is_featured ? 'Featured' : 'Standard' }}</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.portfolios.show', $portfolio) }}">View</a>
                                    @if(auth()->user()->hasPermission('portfolios.edit'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.portfolios.edit', $portfolio) }}">Edit</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('portfolios.create'))
                                        <form method="POST" action="{{ route('admin.portfolios.duplicate', $portfolio) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary" type="submit">Duplicate</button>
                                        </form>
                                    @endif
                                    @if(auth()->user()->hasPermission('portfolios.delete'))
                                        <form method="POST" action="{{ route('admin.portfolios.destroy', $portfolio) }}" onsubmit="return confirm('Delete this portfolio item?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="7">
                                {{ $filtersActive ? 'No portfolio items match the selected filters.' : 'No portfolio case studies have been created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($portfolios->hasPages())
            <div class="card-footer py-3">
                {{ $portfolios->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
