@extends('layouts.admin')

@section('title', 'QA Checklist Templates')
@section('page-title', 'QA Checklist Templates')

@section('content')
    @php($filtersActive = $search !== '' || $status !== '' || $projectType !== '')

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Reusable QA templates</h2>
            <p class="text-secondary mb-0">Build final delivery test checklists for websites, CMS projects, SEO, and landing pages.</p>
        </div>
        @if(auth()->user()->hasPermission('qa_templates.create'))
            <a class="btn btn-primary" href="{{ route('admin.qa-checklist-templates.create') }}">Create Template</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.qa-checklist-templates.index') }}">
                <div class="col-lg-4 col-md-6">
                    <label class="visually-hidden" for="search">Search templates</label>
                    <input class="form-control" id="search" name="search" value="{{ $search }}" placeholder="Search name, slug, or description">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="visually-hidden" for="project_type">Project type</label>
                    <select class="form-select" id="project_type" name="project_type">
                        <option value="">All project types</option>
                        @foreach($projectTypes as $type)
                            <option value="{{ $type }}" @selected($projectType === $type)>{{ \App\Models\QaChecklistTemplate::label($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="visually-hidden" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                </div>
                @if($filtersActive)
                    <div class="col-auto">
                        <a class="btn btn-light" href="{{ route('admin.qa-checklist-templates.index') }}">Clear</a>
                    </div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Template</th>
                        <th>Project Type</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th>Order</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($templates as $template)
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.qa-checklist-templates.show', $template) }}">{{ $template->name }}</a>
                                <div class="small text-secondary">{{ $template->slug }}</div>
                                @if($template->description)
                                    <div class="small text-secondary text-truncate" style="max-width: 30rem;">{{ $template->description }}</div>
                                @endif
                            </td>
                            <td>{{ $template->project_type ? \App\Models\QaChecklistTemplate::label($template->project_type) : 'General' }}</td>
                            <td>{{ number_format($template->items_count) }}</td>
                            <td>
                                @if(auth()->user()->hasPermission('qa_templates.edit'))
                                    <form method="POST" action="{{ route('admin.qa-checklist-templates.toggle-status', $template) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="btn btn-sm {{ $template->status ? 'btn-success' : 'btn-outline-secondary' }}" type="submit">
                                            {{ $template->status ? 'Active' : 'Inactive' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="badge {{ $template->statusBadgeClass() }}">{{ $template->status ? 'Active' : 'Inactive' }}</span>
                                @endif
                            </td>
                            <td>{{ $template->sort_order }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.qa-checklist-templates.show', $template) }}">View</a>
                                    @if(auth()->user()->hasPermission('qa_templates.edit'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.qa-checklist-templates.edit', $template) }}">Edit</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('qa_templates.create'))
                                        <form method="POST" action="{{ route('admin.qa-checklist-templates.duplicate', $template) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary" type="submit">Duplicate</button>
                                        </form>
                                    @endif
                                    @if(auth()->user()->hasPermission('qa_templates.delete'))
                                        <form method="POST" action="{{ route('admin.qa-checklist-templates.destroy', $template) }}" onsubmit="return confirm('Delete this QA template? Existing QA runs will keep their copied items.')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="6">
                                {{ $filtersActive ? 'No QA templates match these filters.' : 'No QA checklist templates have been created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($templates->hasPages())
            <div class="card-footer py-3">{{ $templates->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
