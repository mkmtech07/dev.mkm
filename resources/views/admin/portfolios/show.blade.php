@extends('layouts.admin')

@section('title', $portfolio->title)
@section('page-title', 'Portfolio Detail')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">{{ $portfolio->title }}</h2>
            <p class="text-secondary mb-0">/portfolio/{{ $portfolio->slug }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light" href="{{ route('admin.portfolios.index') }}">Back</a>
            @if($portfolio->status === 'published')
                <a class="btn btn-outline-primary" href="{{ $portfolio->publicUrl() }}" target="_blank" rel="noopener">View Public Page</a>
            @endif
            @if(auth()->user()->hasPermission('portfolios.create'))
                <form method="POST" action="{{ route('admin.portfolios.duplicate', $portfolio) }}">
                    @csrf
                    <button class="btn btn-outline-primary" type="submit">Duplicate</button>
                </form>
            @endif
            @if(auth()->user()->hasPermission('portfolios.edit'))
                <a class="btn btn-primary" href="{{ route('admin.portfolios.edit', $portfolio) }}">Edit</a>
            @endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4 overflow-hidden">
                @if($portfolio->thumbnail)
                    <img class="card-img-top object-fit-cover" src="{{ asset($portfolio->thumbnail) }}" alt="{{ $portfolio->title }}" style="max-height: 420px;">
                @endif
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="badge {{ $portfolio->statusBadgeClass() }}">{{ \App\Models\Portfolio::label($portfolio->status) }}</span>
                        @if($portfolio->is_featured)
                            <span class="badge text-bg-warning">Featured</span>
                        @endif
                        @if($portfolio->category)
                            <span class="badge text-bg-light">{{ $portfolio->category->name }}</span>
                        @endif
                        <span class="badge text-bg-light">{{ $portfolio->projectTypeLabel() }}</span>
                    </div>

                    @if($portfolio->short_description)
                        <p class="lead">{{ $portfolio->short_description }}</p>
                    @endif

                    @foreach([
                        'Description' => $portfolio->description,
                        'Client Problem' => $portfolio->problem,
                        'Solution Delivered' => $portfolio->solution,
                        'Result Summary' => $portfolio->result_summary,
                    ] as $heading => $body)
                        @if($body)
                            <section class="mt-4">
                                <h3 class="h6 text-uppercase text-secondary">{{ $heading }}</h3>
                                <div class="text-body">{!! nl2br(e($body)) !!}</div>
                            </section>
                        @endif
                    @endforeach
                </div>
            </div>

            <div class="row g-4 mb-4">
                @foreach([
                    'Key Features' => $portfolio->features ?? [],
                    'Technologies' => $portfolio->technologies ?? [],
                    'Services Delivered' => $portfolio->services_delivered ?? [],
                ] as $heading => $items)
                    <div class="col-md-4">
                        <div class="card content-card h-100">
                            <div class="card-header">
                                <h3 class="h6 mb-0">{{ $heading }}</h3>
                            </div>
                            <div class="card-body p-4">
                                @if($items !== [])
                                    <ul class="mb-0 ps-3">
                                        @foreach($items as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-secondary small">No items added.</span>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if(($portfolio->images ?? []) !== [])
                <div class="card content-card">
                    <div class="card-header">
                        <h3 class="h5 mb-1">Screenshots</h3>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3">
                            @foreach($portfolio->images as $image)
                                <div class="col-sm-6">
                                    <a href="{{ asset($image) }}" target="_blank" rel="noopener">
                                        <img class="img-fluid rounded border" src="{{ asset($image) }}" alt="Portfolio screenshot">
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header">
                    <h3 class="h5 mb-1">Project Snapshot</h3>
                </div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Client</dt>
                        <dd class="col-7">{{ $portfolio->client_name ?: 'Not shown' }}</dd>
                        <dt class="col-5">Business</dt>
                        <dd class="col-7">{{ $portfolio->business_name ?: 'Not set' }}</dd>
                        <dt class="col-5">Industry</dt>
                        <dd class="col-7">{{ $portfolio->business_type ?: 'Not set' }}</dd>
                        <dt class="col-5">Duration</dt>
                        <dd class="col-7">{{ $portfolio->project_duration ?: 'Not set' }}</dd>
                        <dt class="col-5">Budget</dt>
                        <dd class="col-7">{{ $portfolio->project_budget_label ?: 'Not shown' }}</dd>
                        <dt class="col-5">Completed</dt>
                        <dd class="col-7">{{ $portfolio->completion_date?->format('d M Y') ?: 'Not set' }}</dd>
                        <dt class="col-5">Order</dt>
                        <dd class="col-7">{{ $portfolio->sort_order }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header">
                    <h3 class="h5 mb-1">Links</h3>
                </div>
                <div class="card-body p-4">
                    <div class="d-grid gap-2">
                        @foreach([
                            'Public URL' => $portfolio->status === 'published' ? $portfolio->publicUrl() : null,
                            'Demo URL' => $portfolio->demo_url,
                            'Live URL' => $portfolio->live_url,
                            'External Case Study' => $portfolio->case_study_url,
                        ] as $label => $url)
                            @if($url)
                                <a class="btn btn-outline-primary" href="{{ $url }}" target="_blank" rel="noopener">{{ $label }}</a>
                            @endif
                        @endforeach
                        @if($portfolio->clientProject)
                            <a class="btn btn-light" href="{{ route('admin.client-projects.show', $portfolio->clientProject) }}">
                                Project Tracker: {{ $portfolio->clientProject->project_no ?: $portfolio->clientProject->project_title }}
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            @if($portfolio->testimonial_text)
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h3 class="h5 mb-1">Testimonial</h3>
                    </div>
                    <div class="card-body p-4">
                        <blockquote class="mb-2">"{{ $portfolio->testimonial_text }}"</blockquote>
                        @if($portfolio->testimonial_author)
                            <div class="small text-secondary">{{ $portfolio->testimonial_author }}</div>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card content-card">
                <div class="card-header">
                    <h3 class="h5 mb-1">Audit</h3>
                </div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Created by</dt>
                        <dd class="col-7">{{ $portfolio->creator?->name ?: 'System' }}</dd>
                        <dt class="col-5">Updated by</dt>
                        <dd class="col-7">{{ $portfolio->updater?->name ?: 'System' }}</dd>
                        <dt class="col-5">Created</dt>
                        <dd class="col-7">{{ $portfolio->created_at?->format('d M Y h:i A') }}</dd>
                        <dt class="col-5">Updated</dt>
                        <dd class="col-7">{{ $portfolio->updated_at?->format('d M Y h:i A') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
