@extends('layouts.admin')

@section('title', 'Broken Link Details')
@section('page-title', 'Broken Link Details')

@section('content')
    @php($statusClasses = ['open' => 'text-bg-danger', 'ignored' => 'text-bg-secondary', 'fixed' => 'text-bg-success'])

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Broken link details</h2>
            <p class="text-secondary mb-0"><code>{{ $brokenLink->path }}</code></p>
        </div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('broken_links.edit'))
                <a class="btn btn-primary" href="{{ route('admin.broken-links.create-redirect', $brokenLink) }}">Create Redirect</a>
            @endif
            <a class="btn btn-light" href="{{ route('admin.broken-links.index') }}">Back</a>
        </div>
    </div>

    <div class="card content-card">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Path</dt>
                <dd class="col-sm-9"><code>{{ $brokenLink->path }}</code></dd>
                <dt class="col-sm-3">Full URL</dt>
                <dd class="col-sm-9"><code class="text-break">{{ $brokenLink->full_url ?: '-' }}</code></dd>
                <dt class="col-sm-3">Referrer</dt>
                <dd class="col-sm-9">{{ $brokenLink->referrer ?: '-' }}</dd>
                <dt class="col-sm-3">User agent</dt>
                <dd class="col-sm-9 text-break">{{ $brokenLink->user_agent ?: '-' }}</dd>
                <dt class="col-sm-3">Hits</dt>
                <dd class="col-sm-9"><span class="badge text-bg-dark">{{ $brokenLink->hits_count }}</span></dd>
                <dt class="col-sm-3">Status</dt>
                <dd class="col-sm-9"><span class="badge {{ $statusClasses[$brokenLink->status] ?? 'text-bg-light' }}">{{ ucfirst($brokenLink->status) }}</span></dd>
                <dt class="col-sm-3">Last seen</dt>
                <dd class="col-sm-9">{{ $brokenLink->last_seen_at?->format('d M Y h:i A') ?: '-' }}</dd>
                <dt class="col-sm-3">Fixed redirect</dt>
                <dd class="col-sm-9">
                    @if($brokenLink->fixedRedirect)
                        <a href="{{ route('admin.redirects.show', $brokenLink->fixedRedirect) }}"><code>{{ $brokenLink->fixedRedirect->source_path }}</code></a>
                        to <code>{{ $brokenLink->fixedRedirect->target_url }}</code>
                    @else
                        -
                    @endif
                </dd>
            </dl>
        </div>
    </div>
@endsection
