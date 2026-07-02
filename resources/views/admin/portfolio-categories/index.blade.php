@extends('layouts.admin')

@section('title', 'Portfolio Categories')
@section('page-title', 'Portfolio Categories')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Case study categories</h2>
            <p class="text-secondary mb-0">Group public portfolio items by website or solution type.</p>
        </div>
        @if(auth()->user()->hasPermission('portfolio_categories.create'))
            <a class="btn btn-primary" href="{{ route('admin.portfolio-categories.create') }}">Add Category</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.portfolio-categories.index') }}">
                <div class="col-sm-8 col-lg-5">
                    <label class="visually-hidden" for="search">Search categories</label>
                    <input
                        class="form-control"
                        id="search"
                        name="search"
                        type="search"
                        value="{{ $search }}"
                        placeholder="Search name, slug, or description"
                    >
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-primary" type="submit">Search</button>
                </div>
                @if($search !== '')
                    <div class="col-auto">
                        <a class="btn btn-light" href="{{ route('admin.portfolio-categories.index') }}">Clear</a>
                    </div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Category</th>
                        <th scope="col">Items</th>
                        <th scope="col">Status</th>
                        <th scope="col">Order</th>
                        <th class="text-end" scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($categories as $category)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $category->name }}</div>
                                <div class="small text-secondary">/portfolio/category/{{ $category->slug }}</div>
                                @if($category->description)
                                    <div class="small text-secondary text-truncate" style="max-width: 32rem;">
                                        {{ $category->description }}
                                    </div>
                                @endif
                            </td>
                            <td>{{ number_format($category->portfolios_count) }}</td>
                            <td><span class="badge {{ $category->statusBadgeClass() }}">{{ $category->status ? 'Active' : 'Inactive' }}</span></td>
                            <td>{{ $category->sort_order }}</td>
                            <td class="text-end text-nowrap">
                                @if(auth()->user()->hasPermission('portfolio_categories.edit'))
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.portfolio-categories.edit', $category) }}">Edit</a>
                                @endif
                                @if(auth()->user()->hasPermission('portfolio_categories.delete'))
                                    <form
                                        class="d-inline"
                                        method="POST"
                                        action="{{ route('admin.portfolio-categories.destroy', $category) }}"
                                        onsubmit="return confirm('Delete this portfolio category? Existing portfolio items will keep their saved category reference until edited.')"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="5">
                                {{ $search !== '' ? 'No categories match your search.' : 'No portfolio categories have been created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($categories->hasPages())
            <div class="card-footer py-3">
                {{ $categories->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
