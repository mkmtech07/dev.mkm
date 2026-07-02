<x-guest-layout>
    <div class="auth-form-header">
        <span class="auth-kicker">Email Verification</span>
        <h2>Check your inbox</h2>
        <p>Verify your email address before continuing to the dashboard.</p>
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="alert alert-success" role="alert">
            {{ __('A new verification link has been sent to the email address you provided during registration.') }}
        </div>
    @endif

    <div class="d-grid gap-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <button class="btn btn-primary btn-lg w-100" type="submit">
                <i class="bi bi-send me-2"></i>{{ __('Resend Verification Email') }}
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="btn btn-light w-100">
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
