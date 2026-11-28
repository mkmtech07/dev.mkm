@extends('layouts.admin')

@section('title', 'Branches')
@section('page-title', 'Branches')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="h5 mb-0">{{ $tenant->name }}</h2>
        @if($canManage)
            <a class="btn btn-primary" href="{{ route('admin.business.branches.create', $tenant) }}">Create branch</a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-body border-bottom">
            <form class="row g-3 align-items-end" method="GET" action="{{ route('admin.business.branches.index', $tenant) }}">
                <div class="col-sm-5 col-lg-4">
                    <label class="form-label" for="search">Search by name, code or city</label>
                    <input class="form-control" id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" maxlength="120">
                </div>
                <div class="col-sm-4 col-lg-3">
                    <label class="form-label" for="type">Branch type</label>
                    <select class="form-select" id="type" name="type">
                        <option value="">All types</option>
                        @foreach(\App\Enums\BranchType::cases() as $type)
                            <option value="{{ $type->value }}" @selected(($filters['type'] ?? null) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                @if($canManage)
                    <div class="col-sm-3 col-lg-2">
                        <label class="form-label" for="status">Status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="">All statuses</option>
                            @foreach(\App\Models\TenantBranch::STATUSES as $status)
                                <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ ucfirst($status) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-auto d-flex gap-2">
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                    @if(array_filter($filters, fn ($value) => $value !== null))
                        <a class="btn btn-light" href="{{ route('admin.business.branches.index', $tenant) }}">Clear</a>
                    @endif
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Branch</th>
                        <th scope="col">Code</th>
                        <th scope="col">Type</th>
                        <th scope="col">City</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($branches as $branch)
                        <tr>
                            <td>
                                <a class="fw-semibold" href="{{ route('admin.business.branches.show', [$tenant, $branch]) }}">{{ $branch->name }}</a>
                                @if($branch->is_primary)<span class="badge text-bg-primary ms-1">Primary</span>@endif
                            </td>
                            <td>{{ $branch->code }}</td>
                            <td>{{ $branch->type->label() }}</td>
                            <td>{{ $branch->city ?: '—' }}</td>
                            <td><span class="badge {{ $branch->status === \App\Models\TenantBranch::ACTIVE ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($branch->status) }}</span></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.business.branches.show', [$tenant, $branch]) }}">View</a>
                                @if($canManage)
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.business.branches.edit', [$tenant, $branch]) }}">Edit</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="6">{{ array_filter($filters, fn ($value) => $value !== null) ? 'No branches match these filters.' : 'No branches have been configured.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($branches->hasPages())
            <div class="card-footer py-3">{{ $branches->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
