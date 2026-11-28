@php($isStaff = $kind === 'staff')
@php($refill = old('kind') === $kind)

<form class="card content-card" method="POST" action="{{ route($prefix.'.store', $tenant) }}">
    @csrf
    <input type="hidden" name="kind" value="{{ $kind }}">
    <div class="card-header"><h3 class="h5 mb-0">{{ $isStaff ? 'Create staff account' : 'Add existing user' }}</h3></div>
    <div class="card-body p-4">
        @if($isStaff)
            <div class="mb-3">
                <label class="form-label" for="staff_name">Full name</label>
                <input class="form-control @error('name', $kind) is-invalid @enderror" id="staff_name" name="name" value="{{ $refill ? old('name') : '' }}" maxlength="255" autocomplete="name" required>
                @error('name', $kind) <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        @endif
        <div class="mb-3">
            <label class="form-label" for="{{ $kind }}_email">{{ $isStaff ? 'Email' : 'Account email' }}</label>
            <input class="form-control @error('email', $kind) is-invalid @enderror" id="{{ $kind }}_email" name="email" type="email" value="{{ $refill ? old('email') : '' }}" maxlength="255" required>
            @error('email', $kind) <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        @if($isStaff)
            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label class="form-label" for="staff_password">Initial password</label>
                    <input class="form-control @error('password', $kind) is-invalid @enderror" id="staff_password" name="password" type="password" autocomplete="new-password" required>
                    @error('password', $kind) <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="staff_password_confirmation">Confirm password</label>
                    <input class="form-control" id="staff_password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
            </div>
        @endif
        <label class="form-label" for="{{ $kind }}_role">Business role</label>
        <select class="form-select @error('role', $kind) is-invalid @enderror" id="{{ $kind }}_role" name="role" required>
            @foreach($roles as $role)
                <option value="{{ $role->value }}" @selected(($refill ? old('role', 'staff') : 'staff') === $role->value)>{{ $role->label() }}</option>
            @endforeach
        </select>
        @error('role', $kind) <div class="invalid-feedback">{{ $message }}</div> @enderror
        @if($branches !== null)
            @include('admin.business.members.branches', [
                'fieldPrefix' => $kind,
                'errorBag' => $kind,
                'selectedBranchIds' => $refill ? (array) old('branch_ids', []) : [],
            ])
        @endif
    </div>
    <div class="card-footer py-3">
        <button class="btn btn-primary" type="submit">{{ $isStaff ? 'Create account and add' : 'Add member' }}</button>
    </div>
</form>
