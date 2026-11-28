@extends('installer.layout')

@section('content')
    @php
        $statusClasses = [
            'success' => 'text-bg-success',
            'warning' => 'text-bg-warning',
            'danger' => 'text-bg-danger',
            'skipped' => 'text-bg-secondary',
        ];
    @endphp

    <div class="installer-header">
        <div>
            <span class="auth-kicker">Deployment</span>
            <h1>CMS installer</h1>
            <p>Check the server, run setup actions, create an account, and lock the installer. Platform access must be granted separately from the server CLI.</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('login') }}">
            <i class="bi bi-box-arrow-in-right me-1"></i> Login
        </a>
    </div>

    @if (session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">Review the highlighted installer fields.</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="installer-grid">
                @foreach ($report['sections'] as $section)
                    <section class="installer-section">
                        <div class="installer-section-title">
                            <h2>{{ $section['label'] }}</h2>
                            <span class="badge {{ $statusClasses[$section['status']] ?? 'text-bg-secondary' }}">{{ ucfirst($section['status']) }}</span>
                        </div>

                        <div class="installer-checks">
                            @foreach ($section['items'] as $item)
                                <div class="installer-check-row">
                                    <span class="installer-check-icon is-{{ $item['status'] }}">
                                        <i class="bi {{ $item['status'] === 'success' ? 'bi-check-lg' : ($item['status'] === 'danger' ? 'bi-x-lg' : 'bi-exclamation-lg') }}"></i>
                                    </span>
                                    <div>
                                        <div class="fw-semibold">{{ $item['name'] }}</div>
                                        <div class="text-secondary small">{{ $item['detail'] }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        </div>

        <div class="col-lg-5">
            <section class="installer-form-panel">
                <div class="installer-section-title mb-3">
                    <h2>Run Setup</h2>
                    <span class="badge {{ $report['required_ready'] ? 'text-bg-success' : 'text-bg-danger' }}">
                        {{ $report['required_ready'] ? 'Ready' : 'Blocked' }}
                    </span>
                </div>

                <form method="POST" action="{{ route('installer.run') }}">
                    @csrf

                    <div class="installer-option">
                        <input class="form-check-input" type="checkbox" value="1" id="run_migrations" name="run_migrations" checked>
                        <label class="form-check-label" for="run_migrations">
                            <span>Run pending migrations</span>
                            <small>Uses php artisan migrate --force.</small>
                        </label>
                    </div>

                    <div class="installer-option">
                        <input class="form-check-input" type="checkbox" value="1" id="run_seeders" name="run_seeders" checked>
                        <label class="form-check-label" for="run_seeders">
                            <span>Seed roles and permissions</span>
                            <small>Runs only the access-control seeder.</small>
                        </label>
                    </div>

                    <div class="installer-option">
                        <input class="form-check-input" type="checkbox" value="1" id="create_storage_link" name="create_storage_link" checked>
                        <label class="form-check-label" for="create_storage_link">
                            <span>Check storage link</span>
                            <small>Creates public/storage when it is missing.</small>
                        </label>
                    </div>

                    <hr>

                    <div class="mb-3">
                        <label class="form-label" for="admin_name">Account Name</label>
                        <input id="admin_name" class="form-control @error('admin_name') is-invalid @enderror" type="text" name="admin_name" value="{{ old('admin_name') }}" autocomplete="name">
                        @error('admin_name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="admin_email">Account Email</label>
                        <input id="admin_email" class="form-control @error('admin_email') is-invalid @enderror" type="email" name="admin_email" value="{{ old('admin_email') }}" autocomplete="username">
                        @error('admin_email')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="admin_password">Account Password</label>
                        <input id="admin_password" class="form-control @error('admin_password') is-invalid @enderror" type="password" name="admin_password" autocomplete="new-password">
                        @error('admin_password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="admin_password_confirmation">Confirm Password</label>
                        <input id="admin_password_confirmation" class="form-control" type="password" name="admin_password_confirmation" autocomplete="new-password">
                    </div>

                    <div class="alert alert-info small" role="alert">
                        A private install lock will be written to {{ $report['lock_path'] }} after successful setup.
                    </div>

                    <button class="btn btn-primary btn-lg w-100" type="submit" @disabled(! $report['required_ready'])>
                        <i class="bi bi-shield-lock me-2"></i> Run installer
                    </button>
                </form>
            </section>
        </div>
    </div>
@endsection
