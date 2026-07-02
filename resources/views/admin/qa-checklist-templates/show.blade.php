@extends('layouts.admin')

@section('title', $template->name)
@section('page-title', 'QA Template Detail')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.qa-checklist-templates.index') }}">&larr; QA templates</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $template->name }}</h2>
                <span class="badge {{ $template->statusBadgeClass() }}">{{ $template->status ? 'Active' : 'Inactive' }}</span>
            </div>
            <p class="text-secondary mb-0 mt-1">{{ $template->project_type ? \App\Models\QaChecklistTemplate::label($template->project_type) : 'General template' }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light" href="{{ route('admin.qa-checklist-templates.index') }}">Back</a>
            @if(auth()->user()->hasPermission('qa_runs.create'))
                <a class="btn btn-outline-primary" href="{{ route('admin.qa-checklist-runs.create', ['qa_checklist_template_id' => $template->id]) }}">Create QA Run</a>
            @endif
            @if(auth()->user()->hasPermission('qa_templates.create'))
                <form method="POST" action="{{ route('admin.qa-checklist-templates.duplicate', $template) }}">
                    @csrf
                    <button class="btn btn-outline-primary" type="submit">Duplicate</button>
                </form>
            @endif
            @if(auth()->user()->hasPermission('qa_templates.edit'))
                <a class="btn btn-primary" href="{{ route('admin.qa-checklist-templates.edit', $template) }}">Edit</a>
            @endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            @foreach($groupedItems as $category => $items)
                <div class="card content-card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 class="h6 mb-0">{{ $category }}</h3>
                        <span class="badge text-bg-light">{{ $items->count() }} items</span>
                    </div>
                    <div class="card-body p-4">
                        <div class="vstack gap-3">
                            @foreach($items as $item)
                                <div class="border rounded p-3">
                                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                                        <div>
                                            <div class="fw-semibold">{{ $item->title }}</div>
                                            @if($item->description)
                                                <div class="small text-secondary mt-1">{{ $item->description }}</div>
                                            @endif
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <span class="badge {{ $item->priorityBadgeClass() }}">{{ \App\Models\QaChecklistTemplateItem::label($item->priority) }}</span>
                                            @if($item->is_required)<span class="badge text-bg-light">Required</span>@endif
                                            <span class="badge text-bg-light">#{{ $item->sort_order }}</span>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h5 mb-1">Template Summary</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Slug</dt><dd class="col-7">{{ $template->slug }}</dd>
                        <dt class="col-5">Items</dt><dd class="col-7">{{ $template->items->count() }}</dd>
                        <dt class="col-5">Runs</dt><dd class="col-7">{{ $template->runs_count }}</dd>
                        <dt class="col-5">Order</dt><dd class="col-7">{{ $template->sort_order }}</dd>
                        <dt class="col-5">Created by</dt><dd class="col-7">{{ $template->creator?->name ?: 'System' }}</dd>
                    </dl>
                </div>
            </div>

            @if($template->description)
                <div class="card content-card">
                    <div class="card-header"><h3 class="h5 mb-1">Description</h3></div>
                    <div class="card-body p-4">
                        <div style="white-space: pre-wrap;">{{ $template->description }}</div>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
