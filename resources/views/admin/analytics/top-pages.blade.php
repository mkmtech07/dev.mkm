@extends('layouts.admin')

@section('title', 'Top Pages')
@section('page-title', 'Top Pages')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Top pages report</h2>
            <p class="text-secondary mb-0">Most visited pages by total views and unique visitors.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.analytics.dashboard', request()->query()) }}">Dashboard</a>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.analytics.top-pages') }}">
                @include('admin.analytics.partials.filter-fields')
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.analytics.top-pages') }}">Clear</a></div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Page</th><th class="text-end">Total views</th><th class="text-end">Unique visitors</th><th>Last viewed</th></tr></thead>
                <tbody>
                    @forelse($topPages as $page)
                        <tr>
                            <td><div class="fw-semibold">{{ $page['page_title'] ?: $page['path'] }}</div><div class="small text-secondary">{{ $page['path'] }}</div></td>
                            <td class="text-end">{{ $page['total_views'] }}</td>
                            <td class="text-end">{{ $page['unique_visitors'] }}</td>
                            <td>{{ $page['last_viewed_at']?->format('d M Y h:i A') ?: 'Unknown' }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="4">No top pages found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
