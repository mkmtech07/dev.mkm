@extends('layouts.admin')

@section('title', 'Referrers')
@section('page-title', 'Referrers')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Referrer report</h2>
            <p class="text-secondary mb-0">Direct, search, social, and external source performance.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.analytics.dashboard', request()->query()) }}">Dashboard</a>
    </div>

    <div class="card content-card mb-4">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.analytics.referrers') }}">
                @include('admin.analytics.partials.filter-fields')
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.analytics.referrers') }}">Clear</a></div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach($referrers['summary'] as $label => $count)
            <div class="col-6 col-lg-3">
                <div class="card content-card h-100">
                    <div class="card-body">
                        <div class="small text-secondary mb-1">{{ $label }}</div>
                        <div class="h3 mb-0">{{ $count }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card content-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Referrer</th><th>Source</th><th class="text-end">Views</th></tr></thead>
                <tbody>
                    @forelse($referrers['top'] as $referrer)
                        <tr>
                            <td><div class="text-truncate" style="max-width: 44rem;">{{ $referrer['referrer'] }}</div></td>
                            <td><span class="badge text-bg-light">{{ $referrer['source'] }}</span></td>
                            <td class="text-end">{{ $referrer['total'] }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="3">No referrer data found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
