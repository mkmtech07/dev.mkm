@extends('layouts.admin')

@section('title', $branch->name)
@section('page-title', 'Branch Details')

@section('content')
    @php($active = $branch->status === \App\Models\TenantBranch::ACTIVE)
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="h4 mb-1">{{ $branch->name }}</h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="text-secondary">{{ $tenant->name }}</span>
                <span class="badge {{ $active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($branch->status) }}</span>
                @if($branch->is_primary)<span class="badge text-bg-primary">Primary</span>@endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light" href="{{ route('admin.business.branches.index', $tenant) }}">Back to branches</a>
            @can('manageBusinessBranches', $tenant)
                @if($active && !$branch->is_primary)
                    <form method="POST" action="{{ route('admin.business.branches.primary', [$tenant, $branch]) }}">
                        @csrf
                        @method('PATCH')
                        <button class="btn btn-outline-primary" type="submit">Make primary</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.business.branches.status', [$tenant, $branch]) }}"
                    @if($active) onsubmit="return confirm('Deactivate this branch? Members will lose access to this branch until it is reactivated.');" @endif>
                    @csrf
                    @method('PATCH')
                    <button class="btn {{ $active ? 'btn-outline-danger' : 'btn-outline-success' }}" name="status" value="{{ $active ? 'inactive' : 'active' }}" type="submit">
                        {{ $active ? 'Deactivate branch' : 'Activate branch' }}
                    </button>
                </form>
                <a class="btn btn-primary" href="{{ route('admin.business.branches.edit', [$tenant, $branch]) }}">Edit branch</a>
            @endcan
        </div>
    </div>

    @error('primary') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
    @error('status') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror

    <div class="card content-card">
        <div class="card-body p-4">
            @include('admin.business.branches.information')
            <dl class="row mb-0">
                <dt class="col-sm-4">Active assigned members</dt>
                <dd class="col-sm-8 mb-0">{{ $branch->assigned_members_count }}</dd>
            </dl>
        </div>
    </div>
@endsection
