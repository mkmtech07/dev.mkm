@extends('layouts.admin')

@section('title', 'Edit Business Member')
@section('page-title', 'Edit Business Member')

@section('content')
    <form class="card content-card" method="POST" action="{{ route($prefix.'.update', [$tenant, $membership]) }}"
        @if($membership->status === \App\Models\TenantMembership::ACTIVE)
            onsubmit="return this.elements.status.value !== 'inactive' || confirm('Deactivate access to this business for this member?');"
        @endif>
        @csrf
        @method('PATCH')
        <div class="card-header">
            <h2 class="h5 mb-1">{{ $membership->user->name }} · {{ $tenant->name }}</h2>
            <p class="small text-secondary mb-0">{{ $membership->user->email }}</p>
        </div>
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="role">Business role</label>
                    <select class="form-select @error('role') is-invalid @enderror" id="role" name="role" required>
                        @foreach($roles as $role)
                            <option value="{{ $role->value }}" @selected(old('role', $membership->role->value) === $role->value)>{{ $role->label() }}</option>
                        @endforeach
                    </select>
                    @error('role') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="status">Business access</label>
                    <select class="form-select @error('status') is-invalid @enderror" id="status" name="status" required>
                        @foreach([\App\Models\TenantMembership::ACTIVE, \App\Models\TenantMembership::INACTIVE] as $status)
                            <option value="{{ $status }}" @selected(old('status', $membership->status) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                    @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
            @if($branches !== null)
                <input type="hidden" name="update_branches" value="1">
                @include('admin.business.members.branches', [
                    'fieldPrefix' => 'member',
                    'errorBag' => 'default',
                    'selectedBranchIds' => old('update_branches') ? (array) old('branch_ids', []) : $membership->branches->modelKeys(),
                ])
            @endif
        </div>
        <div class="card-footer d-flex gap-2 py-3">
            <button class="btn btn-primary" type="submit">Save membership</button>
            <a class="btn btn-light" href="{{ route($prefix.'.index', $tenant) }}">Cancel</a>
        </div>
    </form>
@endsection
