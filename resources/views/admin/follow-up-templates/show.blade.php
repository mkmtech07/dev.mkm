@extends('layouts.admin')

@section('title', $template->name)
@section('page-title', 'Follow-up Template Details')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.follow-up-templates.index') }}">&larr; Follow-up templates</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $template->name }}</h2>
                <span class="badge {{ $template->typeClass() }}">{{ \App\Models\FollowUpMessageTemplate::label($template->type) }}</span>
                <span class="badge {{ $template->statusBadgeClass() }}">{{ $template->status ? 'Active' : 'Inactive' }}</span>
            </div>
            <p class="text-secondary mt-1 mb-0"><code>{{ $template->slug }}</code></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('follow_up_templates.preview'))<a class="btn btn-outline-info" href="{{ route('admin.follow-up-templates.preview', $template) }}">Preview</a>@endif
            @if(auth()->user()->hasPermission('follow_up_templates.edit'))<a class="btn btn-primary" href="{{ route('admin.follow-up-templates.edit', $template) }}">Edit</a>@endif
            @if(auth()->user()->hasPermission('follow_up_templates.create'))<form method="POST" action="{{ route('admin.follow-up-templates.duplicate', $template) }}">@csrf<button class="btn btn-outline-secondary" type="submit">Duplicate</button></form>@endif
            @if(auth()->user()->hasPermission('follow_up_templates.edit'))<form method="POST" action="{{ route('admin.follow-up-templates.toggle-status', $template) }}">@csrf @method('PATCH')<button class="btn btn-outline-info" type="submit">{{ $template->status ? 'Disable' : 'Enable' }}</button></form>@endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Subject</h3></div>
                <div class="card-body p-4">{{ $template->subject ?: 'No subject configured.' }}</div>
            </div>
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Message</h3></div>
                <div class="card-body p-4">
                    <pre class="mb-0 text-break" style="white-space: pre-wrap;">{{ $template->message }}</pre>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Variables</h3></div>
                <div class="card-body p-4">
                    @forelse($template->variables ?? [] as $variable)
                        <code class="d-inline-block me-2 mb-2">{{ '{'.$variable.'}' }}</code>
                    @empty
                        <div class="text-secondary">No variables detected.</div>
                    @endforelse
                </div>
            </div>
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Audit</h3></div>
                <div class="card-body p-4">
                    <dl class="mb-0">
                        <dt class="small text-secondary fw-normal">Sort order</dt><dd class="mb-3">{{ $template->sort_order }}</dd>
                        <dt class="small text-secondary fw-normal">Created by</dt><dd class="mb-3">{{ $template->creator?->name ?: 'System' }}</dd>
                        <dt class="small text-secondary fw-normal">Updated by</dt><dd class="mb-0">{{ $template->updater?->name ?: 'System' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
