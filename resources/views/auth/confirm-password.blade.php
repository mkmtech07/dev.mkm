<x-guest-layout>
    <div class="auth-form-header">
        <span class="auth-kicker">Protected Area</span>
        <h2>Confirm your password</h2>
        <p>This action needs one more password check.</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <div class="mb-4">
            <label class="form-label" for="password">{{ __('Password') }}</label>
            <div class="input-group input-group-lg auth-input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input
                    id="password"
                    class="form-control @error('password') is-invalid @enderror"
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                >
                <button class="btn btn-outline-secondary auth-password-toggle" type="button" data-password-toggle data-password-target="#password" aria-label="Show password">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
            @error('password')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <button class="btn btn-primary btn-lg w-100" type="submit">
            <i class="bi bi-shield-check me-2"></i>{{ __('Confirm') }}
        </button>
    </form>
</x-guest-layout>
