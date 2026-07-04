@extends('layouts.admin')

@section('title', 'Broken Links')
@section('page-title', 'Broken Links')

@section('content')
    @php
        $filtersActive = $search !== '' || $status !== '' || $dateFrom !== '' || $dateTo !== '';
        $statusClasses = ['open' => 'text-bg-danger', 'ignored' => 'text-bg-secondary', 'fixed' => 'text-bg-success'];
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Broken Link Manager</h2>
            <p class="text-secondary mb-0">Review public 404 paths and turn useful old URLs into redirects.</p>
        </div>
        @if(auth()->user()->hasPermission('broken_links.delete'))
            <form method="POST" action="{{ route('admin.broken-links.clear-ignored') }}" onsubmit="return confirm('Clear ignored broken link logs?')">
                @csrf
                @method('DELETE')
                <button class="btn btn-outline-danger" type="submit">Clear ignored</button>
            </form>
        @endif
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Open</div><div class="h3 mb-0">{{ $summary['open'] }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Ignored</div><div class="h3 mb-0">{{ $summary['ignored'] }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Fixed</div><div class="h3 mb-0">{{ $summary['fixed'] }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card content-card h-100"><div class="card-body"><div class="small text-secondary mb-1">Total 404 hits</div><div class="h3 mb-0">{{ $summary['hits'] }}</div></div></div></div>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.broken-links.index') }}">
                <div class="col-md-6 col-xl-4">
                    <input class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search path, referrer, URL">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\BrokenLink::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ ucfirst($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2"><input class="form-control" name="date_from" type="date" value="{{ $dateFrom }}"></div>
                <div class="col-6 col-md-3 col-xl-2"><input class="form-control" name="date_to" type="date" value="{{ $dateTo }}"></div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.broken-links.index') }}">Clear</a></div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Broken path</th>
                        <th>Hits</th>
                        <th>Referrer</th>
                        <th>Last seen</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($brokenLinks as $brokenLink)
                        <tr>
                            <td>
                                <code>{{ $brokenLink->path }}</code>
                                @if($brokenLink->fixedRedirect)
                                    <div class="small text-secondary">Redirect: <code>{{ $brokenLink->fixedRedirect->target_url }}</code></div>
                                @endif
                            </td>
                            <td><span class="badge text-bg-dark">{{ $brokenLink->hits_count }}</span></td>
                            <td class="text-break" style="max-width:18rem">{{ $brokenLink->referrer ?: '-' }}</td>
                            <td class="text-nowrap">
                                {{ $brokenLink->last_seen_at?->format('d M Y') ?: '-' }}
                                @if($brokenLink->last_seen_at)<div class="small text-secondary">{{ $brokenLink->last_seen_at->format('h:i A') }}</div>@endif
                            </td>
                            <td><span class="badge {{ $statusClasses[$brokenLink->status] ?? 'text-bg-light' }}">{{ ucfirst($brokenLink->status) }}</span></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.broken-links.show', $brokenLink) }}">View</a>
                                @if(auth()->user()->hasPermission('broken_links.edit'))
                                    <a class="btn btn-sm btn-primary" href="{{ route('admin.broken-links.create-redirect', $brokenLink) }}">Create Redirect</a>
                                    @if($brokenLink->status !== 'ignored')
                                        <form class="d-inline" method="POST" action="{{ route('admin.broken-links.ignore', $brokenLink) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-sm btn-outline-warning" type="submit">Ignore</button>
                                        </form>
                                    @endif
                                    @if($brokenLink->status !== 'fixed')
                                        <form class="d-inline" method="POST" action="{{ route('admin.broken-links.mark-fixed', $brokenLink) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-sm btn-outline-success" type="submit">Mark fixed</button>
                                        </form>
                                    @endif
                                @endif
                                @if(auth()->user()->hasPermission('broken_links.delete'))
                                    <form class="d-inline" method="POST" action="{{ route('admin.broken-links.destroy', $brokenLink) }}" onsubmit="return confirm('Delete this broken link log?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="6">
                                {{ $filtersActive ? 'No broken links match the selected filters.' : 'No public broken links have been logged yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($brokenLinks->hasPages())
            <div class="card-footer py-3">{{ $brokenLinks->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
