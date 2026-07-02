@extends('installer.layout')

@section('content')
    <section class="installer-blocked">
        <span class="installer-lock-icon">
            <i class="bi bi-shield-lock"></i>
        </span>

        <span class="auth-kicker">Installer Locked</span>
        <h1>Setup is blocked</h1>
        <p>{{ $report['blocked_reason'] ?: 'This CMS is already installed.' }}</p>

        @if (session('success'))
            <div class="alert alert-success text-start" role="alert">
                <div class="fw-semibold">{{ session('success') }}</div>
                @if (session('installer_results'))
                    <ul class="mb-0 mt-2">
                        @foreach (session('installer_results') as $result)
                            <li>{{ $result }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <div class="installer-blocked-actions">
            <a class="btn btn-primary" href="{{ route('login') }}">
                <i class="bi bi-box-arrow-in-right me-1"></i> Login
            </a>
            @if (Route::has('admin.system-health.dashboard'))
                <a class="btn btn-outline-secondary" href="{{ route('admin.system-health.dashboard') }}">
                    <i class="bi bi-activity me-1"></i> Health
                </a>
            @endif
        </div>

        @unless ($report['locked'])
            <div class="alert alert-warning text-start mt-4 mb-0" role="alert">
                Create {{ $report['lock_path'] }} during deployment so the lock check is explicit.
            </div>
        @endunless
    </section>
@endsection
