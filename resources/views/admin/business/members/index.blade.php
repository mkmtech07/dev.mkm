@extends('layouts.admin')

@section('title', 'Business Members')
@section('page-title', 'Business Members')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="h5 mb-0">{{ $tenant->name }}</h2>
        @if($prefix === 'admin.tenants.members')
            <a class="btn btn-light" href="{{ route('admin.tenants.show', $tenant) }}">Business details</a>
        @endif
    </div>

    <div class="card content-card mb-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Member</th>
                        <th scope="col">Role</th>
                        <th scope="col">Access</th>
                        @if($branches !== null)<th scope="col">Branches</th>@endif
                        <th scope="col">Joined</th>
                        <th class="text-end" scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($memberships as $membership)
                        <tr>
                            <td><div class="fw-semibold">{{ $membership->user->name }}</div><div class="small text-secondary">{{ $membership->user->email }}</div></td>
                            <td>{{ $membership->role->label() }}</td>
                            <td><span class="badge {{ $membership->status === \App\Models\TenantMembership::ACTIVE ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($membership->status) }}</span></td>
                            @if($branches !== null)
                                <td>
                                    @if($membership->hasBusinessWideAccess())
                                        All Branches
                                    @else
                                        @forelse($membership->branches->sortBy('name') as $branch)
                                            <span class="badge text-bg-light">{{ $branch->name }}{{ $branch->status === \App\Models\TenantBranch::INACTIVE ? ' (Inactive)' : '' }}</span>
                                        @empty
                                            <span class="text-secondary">Unassigned</span>
                                        @endforelse
                                    @endif
                                </td>
                            @endif
                            <td class="text-nowrap">{{ $membership->created_at?->toFormattedDateString() ?? '—' }}</td>
                            <td class="text-end">
                                @if($canManageOwners || $membership->role !== \App\Enums\BusinessRole::Owner)
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route($prefix.'.edit', [$tenant, $membership]) }}">Edit</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="{{ $branches !== null ? 6 : 5 }}">No members have been added yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($memberships->hasPages())
            <div class="card-footer py-3">{{ $memberships->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>

    @error('kind') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
    <div class="row g-4">
        <div class="col-lg-6">@include('admin.business.members.add', ['kind' => 'existing'])</div>
        <div class="col-lg-6">@include('admin.business.members.add', ['kind' => 'staff'])</div>
    </div>
@endsection
