@extends('layouts.admin')

@section('title', 'Page Views')
@section('page-title', 'Page Views')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Page views</h2>
            <p class="text-secondary mb-0">Review individual page view events without exposing visitor data publicly.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.analytics.dashboard', request()->query()) }}">Dashboard</a>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.analytics.page-views') }}">
                <div class="col-md-6 col-lg-4">
                    <label class="visually-hidden" for="search">Search page views</label>
                    <input class="form-control" id="search" name="search" type="search" value="{{ $search }}" placeholder="Search path, URL, title, referrer">
                </div>
                @include('admin.analytics.partials.filter-fields')
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.analytics.page-views') }}">Clear</a></div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Page</th>
                        <th>Visitor</th>
                        <th>Tenant</th>
                        <th>Device</th>
                        <th>Referrer</th>
                        <th>Viewed</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pageViews as $view)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $view->page_title ?: $view->path }}</div>
                                <div class="small text-secondary text-truncate" style="max-width: 20rem;">{{ $view->path }}</div>
                            </td>
                            <td>
                                <div class="small text-truncate" style="max-width: 14rem;">{{ $view->visitor_hash ?: 'Unknown' }}</div>
                                <div class="small text-secondary">Session {{ $view->session_id ? str($view->session_id)->limit(16) : 'none' }}</div>
                            </td>
                            <td>{{ $view->tenant?->name ?: 'All / Unknown' }}</td>
                            <td>
                                <span class="badge text-bg-light">{{ str($view->device ?: 'other')->title() }}</span>
                                <div class="small text-secondary">{{ $view->browser ?: 'Other' }}</div>
                            </td>
                            <td><div class="text-truncate" style="max-width: 16rem;">{{ $view->referrer ?: 'Direct' }}</div></td>
                            <td class="text-nowrap">{{ $view->viewed_at?->format('d M Y h:i A') ?: 'Unknown' }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="6">No page views found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($pageViews->hasPages())
            <div class="card-footer py-3">{{ $pageViews->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
