<x-guest-layout>
    <div class="auth-form-header">
        <span class="auth-kicker">Account Recovery</span>
        <h2>Create a new password</h2>
        <p>Choose a strong password for your admin account.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="mb-3">
            <label class="form-label" for="email">{{ __('Email') }}</label>
            <div class="input-group input-group-lg auth-input-group">
                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                <input
                    id="email"
                    class="form-control @error('email') is-invalid @enderror"
                    type="email"
                    name="email"
                    value="{{ old('email', $request->email) }}"
                    required
                    autofocus
                    autocomplete="username"
                >
            </div>
            @error('email')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label class="form-label" for="password">{{ __('Password') }}</label>
            <div class="input-group input-group-lg auth-input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input
                    id="password"
                    class="form-control @error('password') is-invalid @enderror"
                    type="password"
                    name="password"
                    required
                    autocomplete="new-password"
                >
                <button class="btn btn-outline-secondary auth-password-toggle" type="button" data-password-toggle data-password-target="#password" aria-label="Show password">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
            @error('password')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label class="form-label" for="password_confirmation">{{ __('Confirm Password') }}</label>
            <div class="input-group input-group-lg auth-input-group">
                <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                <input
                    id="password_confirmation"
                    class="form-control @error('password_confirmation') is-invalid @enderror"
                    type="password"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                >
                <button class="btn btn-outline-secondary auth-password-toggle" type="button" data-password-toggle data-password-target="#password_confirmation" aria-label="Show password">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
            @error('password_confirmation')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <button class="btn btn-primary btn-lg w-100" type="submit">
            <i class="bi bi-check2-circle me-2"></i>{{ __('Reset Password') }}
        </button>
    </form>
</x-guest-layout>
