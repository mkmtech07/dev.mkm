@extends('layouts.admin')

@section('title', 'Tenant Templates')
@section('page-title', 'Tenant Templates')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Reusable site templates</h2>
            <p class="text-secondary mb-0">Manage template records that point to completed source tenants.</p>
        </div>
        @if(auth()->user()->hasPermission('tenant_templates.create'))
            <a class="btn btn-primary" href="{{ route('admin.tenant-templates.create') }}">Add template</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.tenant-templates.index') }}">
                <div class="col-md-5">
                    <label class="visually-hidden" for="search">Search templates</label>
                    <input class="form-control" id="search" name="search" type="search" value="{{ $search }}" placeholder="Search template, slug, source tenant">
                </div>
                <div class="col-sm-4 col-md-3">
                    <label class="visually-hidden" for="category">Category</label>
                    <select class="form-select" id="category" name="category">
                        <option value="">All categories</option>
                        @foreach($categories as $option)
                            <option value="{{ $option }}" @selected($category === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-4 col-md-2">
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
                @if($search !== '' || $category !== '' || $status !== '')
                    <div class="col-auto">
                        <a class="btn btn-light" href="{{ route('admin.tenant-templates.index') }}">Clear</a>
                    </div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Template</th>
                        <th scope="col">Source tenant</th>
                        <th scope="col">Category</th>
                        <th scope="col">Status</th>
                        <th scope="col">Clones</th>
                        <th class="text-end" scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($templates as $template)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    @if($template->thumbnail)
                                        <img class="rounded border" src="{{ asset($template->thumbnail) }}" alt="{{ $template->name }}" style="width: 56px; height: 40px; object-fit: cover;">
                                    @endif
                                    <div>
                                        <div class="fw-semibold">{{ $template->name }}</div>
                                        <div class="text-secondary small">{{ $template->slug }}</div>
                                        @if($template->is_default)
                                            <span class="badge text-bg-primary">Default</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                @if($template->sourceTenant)
                                    <a href="{{ route('admin.tenants.show', $template->sourceTenant) }}">{{ $template->sourceTenant->name }}</a>
                                    <div class="text-secondary small">{{ $template->sourceTenant->slug }}</div>
                                @else
                                    <span class="text-secondary">Missing source</span>
                                @endif
                            </td>
                            <td>{{ $template->category ?: 'Uncategorized' }}</td>
                            <td><span class="badge {{ $template->statusBadgeClass() }}">{{ $template->status ? 'Active' : 'Inactive' }}</span></td>
                            <td>{{ $template->clone_logs_count }}</td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tenant-templates.show', $template) }}">View</a>
                                @if(auth()->user()->hasPermission('tenant_cloner.view'))
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.tenant-cloner.create', ['tenant_template_id' => $template->id]) }}">Clone</a>
                                @endif
                                @if(auth()->user()->hasPermission('tenant_templates.edit'))
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tenant-templates.edit', $template) }}">Edit</a>
                                @endif
                                @if(auth()->user()->hasPermission('tenant_templates.delete'))
                                    <form class="d-inline" method="POST" action="{{ route('admin.tenant-templates.destroy', $template) }}" onsubmit="return confirm('Delete this template? Clone history will remain available.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="6">No tenant templates found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($templates->hasPages())
            <div class="card-footer py-3">
                {{ $templates->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
