@extends('layouts.admin')

@section('title', 'Redirect Details')
@section('page-title', 'Redirect Details')

@section('content')
    @php
        $typeLabel = ucfirst(str_replace('_', ' ', $redirect->type));
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Redirect details</h2>
            <p class="text-secondary mb-0"><code>{{ $redirect->source_path }}</code> to <code>{{ $redirect->target_url }}</code></p>
        </div>
        <div class="d-flex gap-2">
            <form method="POST" action="{{ route('admin.redirects.test', $redirect) }}">
                @csrf
                <button class="btn btn-outline-secondary" type="submit">Test</button>
            </form>
            @if(auth()->user()->hasPermission('redirects.edit'))
                <a class="btn btn-primary" href="{{ route('admin.redirects.edit', $redirect) }}">Edit</a>
            @endif
            <a class="btn btn-light" href="{{ route('admin.redirects.index') }}">Back</a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card content-card h-100">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-3">Source path</dt>
                        <dd class="col-sm-9"><code>{{ $redirect->source_path }}</code></dd>
                        <dt class="col-sm-3">Target URL</dt>
                        <dd class="col-sm-9"><code class="text-break">{{ $redirect->target_url }}</code></dd>
                        <dt class="col-sm-3">Status code</dt>
                        <dd class="col-sm-9"><span class="badge {{ $redirect->status_code === 301 ? 'text-bg-success' : 'text-bg-info' }}">{{ $redirect->status_code }}</span></dd>
                        <dt class="col-sm-3">Type</dt>
                        <dd class="col-sm-9">{{ $typeLabel }}</dd>
                        <dt class="col-sm-3">Description</dt>
                        <dd class="col-sm-9">{{ $redirect->description ?: '-' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card content-card h-100">
                <div class="card-body">
                    <div class="mb-3">
                        <div class="small text-secondary">Status</div>
                        <span class="badge {{ $redirect->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $redirect->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                    <div class="mb-3">
                        <div class="small text-secondary">Hits</div>
                        <div class="h4 mb-0">{{ $redirect->hits_count }}</div>
                    </div>
                    <div class="mb-3">
                        <div class="small text-secondary">Last hit</div>
                        <div>{{ $redirect->last_hit_at?->format('d M Y h:i A') ?: '-' }}</div>
                    </div>
                    <div class="mb-3">
                        <div class="small text-secondary">Created by</div>
                        <div>{{ $redirect->creator?->name ?: 'System' }}</div>
                    </div>
                    <div>
                        <div class="small text-secondary">Updated by</div>
                        <div>{{ $redirect->updater?->name ?: '-' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
