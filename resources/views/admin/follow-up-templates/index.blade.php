@extends('layouts.admin')

@section('title', 'Follow-up Templates')
@section('page-title', 'Follow-up Templates')

@section('content')
    @php($filtersActive = $search !== '' || $type !== '' || $status !== '')

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">WhatsApp / follow-up templates</h2>
            <p class="text-secondary mb-0">Reusable sales messages for copying or opening in WhatsApp Web.</p>
        </div>
        @if(auth()->user()->hasPermission('follow_up_templates.create'))
            <a class="btn btn-primary" href="{{ route('admin.follow-up-templates.create') }}">Create template</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.follow-up-templates.index') }}">
                <div class="col-md-6 col-xl-4">
                    <input class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search name, type, subject, or message">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="type">
                        <option value="">All types</option>
                        @foreach(\App\Models\FollowUpMessageTemplate::TYPES as $item)
                            <option value="{{ $item }}" @selected($type === $item)>{{ \App\Models\FollowUpMessageTemplate::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)<div class="col-auto"><a class="btn btn-light" href="{{ route('admin.follow-up-templates.index') }}">Clear</a></div>@endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Template</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Sort</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($templates as $template)
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.follow-up-templates.show', $template) }}">{{ $template->name }}</a>
                                <div class="small text-secondary"><code>{{ $template->slug }}</code></div>
                                <div class="small text-secondary text-truncate" style="max-width: 34rem;">{{ $template->subject ?: Str::limit($template->message, 90) }}</div>
                            </td>
                            <td><span class="badge {{ $template->typeClass() }}">{{ \App\Models\FollowUpMessageTemplate::label($template->type) }}</span></td>
                            <td><span class="badge {{ $template->statusBadgeClass() }}">{{ $template->status ? 'Active' : 'Inactive' }}</span></td>
                            <td>{{ $template->sort_order }}</td>
                            <td class="text-nowrap">{{ $template->created_at?->format('d M Y') ?: 'N/A' }}</td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.follow-up-templates.show', $template) }}">View</a>
                                @if(auth()->user()->hasPermission('follow_up_templates.preview'))
                                    <a class="btn btn-sm btn-outline-info" href="{{ route('admin.follow-up-templates.preview', $template) }}">Preview</a>
                                @endif
                                @if(auth()->user()->hasPermission('follow_up_templates.edit'))
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.follow-up-templates.edit', $template) }}">Edit</a>
                                    <form class="d-inline" method="POST" action="{{ route('admin.follow-up-templates.toggle-status', $template) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-info" type="submit">{{ $template->status ? 'Disable' : 'Enable' }}</button></form>
                                @endif
                                @if(auth()->user()->hasPermission('follow_up_templates.create'))
                                    <form class="d-inline" method="POST" action="{{ route('admin.follow-up-templates.duplicate', $template) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Duplicate</button></form>
                                @endif
                                @if(auth()->user()->hasPermission('follow_up_templates.delete'))
                                    <form class="d-inline" method="POST" action="{{ route('admin.follow-up-templates.destroy', $template) }}" onsubmit="return confirm('Delete this follow-up template?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="6">
                                {{ $filtersActive ? 'No templates match the selected filters.' : 'No follow-up templates have been created yet.' }}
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
