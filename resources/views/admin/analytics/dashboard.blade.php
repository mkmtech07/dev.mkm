@extends('layouts.admin')

@section('title', 'Analytics')
@section('page-title', 'Analytics')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Visitor analytics</h2>
            <p class="text-secondary mb-0">{{ $dateRange['from']->toFormattedDateString() }} to {{ $dateRange['to']->toFormattedDateString() }}</p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-primary" href="{{ route('admin.analytics.visitors', request()->query()) }}">Visitors</a>
            <a class="btn btn-outline-primary" href="{{ route('admin.analytics.page-views', request()->query()) }}">Page views</a>
        </div>
    </div>

    <div class="card content-card mb-4">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.analytics.dashboard') }}">
                @include('admin.analytics.partials.filter-fields')
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.analytics.dashboard') }}">Clear</a></div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach([
            ['Total visitors', $stats['total_visitors'], 'primary'],
            ['Unique visitors', $stats['unique_visitors'], 'success'],
            ['Page views', $stats['total_page_views'], 'info'],
            ['Today visitors', $stats['today_visitors'], 'warning'],
            ['Today page views', $stats['today_page_views'], 'secondary'],
            ['This week visitors', $stats['week_visitors'], 'primary'],
            ['This month visitors', $stats['month_visitors'], 'success'],
            ['Avg. pages / visitor', $stats['average_page_views'], 'info'],
            ['Leads', $stats['conversions']['leads'], 'danger'],
            ['Contact messages', $stats['conversions']['contact_messages'], 'warning'],
            ['Subscribers', $stats['conversions']['newsletter_subscribers'], 'success'],
            ['Lead conversion', $stats['conversion_rate'].'%', 'primary'],
        ] as [$label, $value, $color])
            <div class="col-6 col-lg-4 col-xxl-2">
                <div class="card content-card h-100 border-start border-4 border-{{ $color }}">
                    <div class="card-body">
                        <div class="small text-secondary mb-1">{{ $label }}</div>
                        <div class="h3 mb-0">{{ $value }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-6">
            <div class="card content-card h-100">
                <div class="card-header"><h2 class="h5 mb-1">Visitors by day</h2></div>
                <div class="card-body p-4">
                    @include('admin.analytics.partials.bar-list', ['items' => $stats['visitors_by_day']])
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card content-card h-100">
                <div class="card-header"><h2 class="h5 mb-1">Page views by day</h2></div>
                <div class="card-body p-4">
                    @include('admin.analytics.partials.bar-list', ['items' => $stats['page_views_by_day']])
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-6">
            <div class="card content-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h2 class="h5 mb-0">Top pages</h2>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.analytics.top-pages', request()->query()) }}">View report</a>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Page</th><th class="text-end">Views</th><th class="text-end">Unique</th></tr></thead>
                        <tbody>
                            @forelse($topPages as $page)
                                <tr>
                                    <td><div class="fw-semibold">{{ $page['page_title'] ?: $page['path'] }}</div><div class="small text-secondary">{{ $page['path'] }}</div></td>
                                    <td class="text-end">{{ $page['total_views'] }}</td>
                                    <td class="text-end">{{ $page['unique_visitors'] }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="3">No page views found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-3">
            <div class="card content-card h-100">
                <div class="card-header"><h2 class="h5 mb-1">Devices</h2></div>
                <div class="card-body p-4">@include('admin.analytics.partials.bar-list', ['items' => $devices])</div>
            </div>
        </div>
        <div class="col-xl-3">
            <div class="card content-card h-100">
                <div class="card-header"><h2 class="h5 mb-1">Browsers</h2></div>
                <div class="card-body p-4">@include('admin.analytics.partials.bar-list', ['items' => $browsers])</div>
            </div>
        </div>
    </div>
@endsection
