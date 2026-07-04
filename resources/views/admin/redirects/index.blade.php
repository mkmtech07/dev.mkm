@extends('layouts.admin')

@section('title', 'Redirects')
@section('page-title', 'Redirects')

@section('content')
    @php
        $filtersActive = $search !== '' || $statusCode > 0 || $type !== '' || $active !== '';
        $typeLabels = [
            'manual' => 'Manual',
            'page_slug_change' => 'Page slug',
            'blog_slug_change' => 'Blog slug',
            'service_slug_change' => 'Service slug',
            'broken_link_fix' => 'Broken link',
            'system' => 'System',
        ];
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Redirect Manager</h2>
            <p class="text-secondary mb-0">Manage SEO-safe URL redirects and preserve old public links.</p>
        </div>
        @if(auth()->user()->hasPermission('redirects.create'))
            <a class="btn btn-primary" href="{{ route('admin.redirects.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Create redirect
            </a>
        @endif
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Active</div><div class="h3 mb-0">{{ $summary['active'] }}</div></div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Inactive</div><div class="h3 mb-0">{{ $summary['inactive'] }}</div></div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Total hits</div><div class="h3 mb-0">{{ $summary['hits'] }}</div></div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Broken link fixes</div><div class="h3 mb-0">{{ $summary['broken_fixes'] }}</div></div></div>
        </div>
    </div>

    <div class="alert alert-warning border-0" role="alert">
        301 redirects are permanent and may be cached by browsers/search engines. Use 302 for temporary redirects.
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.redirects.index') }}">
                <div class="col-md-6 col-xl-4">
                    <input class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search source, target, description">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="status_code">
                        <option value="">All codes</option>
                        <option value="301" @selected($statusCode === 301)>301</option>
                        <option value="302" @selected($statusCode === 302)>302</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="type">
                        <option value="">All types</option>
                        @foreach(\App\Models\Redirect::TYPES as $item)
                            <option value="{{ $item }}" @selected($type === $item)>{{ $typeLabels[$item] ?? ucfirst(str_replace('_', ' ', $item)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="active">
                        <option value="">All statuses</option>
                        <option value="active" @selected($active === 'active')>Active</option>
                        <option value="inactive" @selected($active === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.redirects.index') }}">Clear</a></div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Source</th>
                        <th>Target</th>
                        <th>Code</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Hits</th>
                        <th>Last hit</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($redirects as $redirect)
                        <tr>
                            <td><code>{{ $redirect->source_path }}</code></td>
                            <td><code class="text-break">{{ $redirect->target_url }}</code></td>
                            <td><span class="badge {{ $redirect->status_code === 301 ? 'text-bg-success' : 'text-bg-info' }}">{{ $redirect->status_code }}</span></td>
                            <td><span class="badge text-bg-light">{{ $typeLabels[$redirect->type] ?? ucfirst(str_replace('_', ' ', $redirect->type)) }}</span></td>
                            <td><span class="badge {{ $redirect->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $redirect->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td><span class="badge text-bg-dark">{{ $redirect->hits_count }}</span></td>
                            <td class="text-nowrap">
                                {{ $redirect->last_hit_at?->format('d M Y') ?: '-' }}
                                @if($redirect->last_hit_at)<div class="small text-secondary">{{ $redirect->last_hit_at->format('h:i A') }}</div>@endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.redirects.show', $redirect) }}">View</a>
                                @if(auth()->user()->hasPermission('redirects.edit'))
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.redirects.edit', $redirect) }}">Edit</a>
                                @endif
                                <form class="d-inline" method="POST" action="{{ route('admin.redirects.test', $redirect) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-secondary" type="submit">Test</button>
                                </form>
                                @if(auth()->user()->hasPermission('redirects.status'))
                                    <form class="d-inline" method="POST" action="{{ route('admin.redirects.toggle-status', $redirect) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="btn btn-sm {{ $redirect->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}" type="submit">
                                            {{ $redirect->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                    </form>
                                @endif
                                @if(auth()->user()->hasPermission('redirects.delete'))
                                    <form class="d-inline" method="POST" action="{{ route('admin.redirects.destroy', $redirect) }}" onsubmit="return confirm('Delete this redirect?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="8">
                                {{ $filtersActive ? 'No redirects match the selected filters.' : 'No redirects have been created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($redirects->hasPages())
            <div class="card-footer py-3">{{ $redirects->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
