<x-guest-layout>
    <div class="auth-form-header">
        <span class="auth-kicker">Create Account</span>
        <h2>Register an admin user</h2>
        <p>Use this only for authorized CMS accounts.</p>
    </div>

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <div class="mb-3">
            <label class="form-label" for="name">{{ __('Name') }}</label>
            <div class="input-group input-group-lg auth-input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input
                    id="name"
                    class="form-control @error('name') is-invalid @enderror"
                    type="text"
                    name="name"
                    value="{{ old('name') }}"
                    required
                    autofocus
                    autocomplete="name"
                >
            </div>
            @error('name')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label class="form-label" for="email">{{ __('Email') }}</label>
            <div class="input-group input-group-lg auth-input-group">
                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                <input
                    id="email"
                    class="form-control @error('email') is-invalid @enderror"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    required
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

        <div class="d-grid gap-3">
            <button class="btn btn-primary btn-lg" type="submit">
                <i class="bi bi-person-plus me-2"></i>{{ __('Register') }}
            </button>
            <a class="btn btn-light" href="{{ route('login') }}">{{ __('Already registered?') }}</a>
        </div>
    </form>
</x-guest-layout>
