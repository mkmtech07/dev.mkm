<x-guest-layout>
    <div class="auth-form-header">
        <span class="auth-kicker">Password Help</span>
        <h2>Reset your password</h2>
        <p>Enter your account email and we will send a reset link.</p>
    </div>

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        @if (session('status'))
            <div class="alert alert-success" role="alert">{{ session('status') }}</div>
        @endif

        <div class="mb-4">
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
                    autofocus
                    autocomplete="username"
                >
            </div>
            @error('email')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-grid gap-3">
            <button class="btn btn-primary btn-lg" type="submit">
                <i class="bi bi-send me-2"></i>{{ __('Email Password Reset Link') }}
            </button>
            <a class="btn btn-light" href="{{ route('login') }}">{{ __('Back to login') }}</a>
        </div>
    </form>
</x-guest-layout>
