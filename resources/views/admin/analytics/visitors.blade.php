@extends('layouts.admin')

@section('title', 'Visitor Sessions')
@section('page-title', 'Visitor Sessions')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Visitor sessions</h2>
            <p class="text-secondary mb-0">Browse visitors by session, device, browser, tenant, and activity window.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.analytics.dashboard', request()->query()) }}">Dashboard</a>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.analytics.visitors') }}">
                <div class="col-md-6 col-lg-3">
                    <label class="visually-hidden" for="search">Search visitors</label>
                    <input class="form-control" id="search" name="search" type="search" value="{{ $search }}" placeholder="Search session, hash, IP, referrer">
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="visually-hidden" for="device">Device</label>
                    <select class="form-select" id="device" name="device">
                        <option value="">All devices</option>
                        @foreach($deviceOptions as $option)
                            <option value="{{ $option }}" @selected($device === $option)>{{ str($option)->title() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="visually-hidden" for="browser">Browser</label>
                    <select class="form-select" id="browser" name="browser">
                        <option value="">All browsers</option>
                        @foreach($browserOptions as $option)
                            <option value="{{ $option }}" @selected($browser === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                @include('admin.analytics.partials.filter-fields')
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.analytics.visitors') }}">Clear</a></div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Visitor</th>
                        <th>Tenant</th>
                        <th>Device</th>
                        <th>Pages</th>
                        <th>Landing / Last page</th>
                        <th>Activity</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($visitorSessions as $session)
                        <tr>
                            <td>
                                <div class="fw-semibold text-truncate" style="max-width: 16rem;">{{ $session->visitor_hash ?: 'Unknown visitor' }}</div>
                                <div class="small text-secondary">Session {{ $session->session_id ? str($session->session_id)->limit(18) : 'none' }}</div>
                                <div class="small"><code>{{ $session->ip_address ?: 'masked' }}</code></div>
                            </td>
                            <td>{{ $session->tenant?->name ?: 'All / Unknown' }}</td>
                            <td>
                                <span class="badge text-bg-light">{{ str($session->device ?: 'other')->title() }}</span>
                                <div class="small text-secondary">{{ $session->browser ?: 'Other' }} / {{ $session->os ?: 'Other' }}</div>
                            </td>
                            <td>{{ $session->page_views_count ?: $session->page_views }}</td>
                            <td>
                                <div class="small text-secondary">Landing</div>
                                <div class="text-truncate" style="max-width: 18rem;">{{ $session->landing_page ?: 'Unknown' }}</div>
                                <div class="small text-secondary mt-1">Last</div>
                                <div class="text-truncate" style="max-width: 18rem;">{{ $session->last_page ?: 'Unknown' }}</div>
                            </td>
                            <td class="text-nowrap">
                                {{ $session->started_at?->format('d M Y h:i A') ?: 'Unknown' }}
                                <div class="small text-secondary">{{ $session->last_activity_at?->diffForHumans() ?: 'No activity' }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="6">No visitor sessions found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($visitorSessions->hasPages())
            <div class="card-footer py-3">{{ $visitorSessions->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
