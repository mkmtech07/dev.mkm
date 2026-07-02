<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $websiteSettings->site_name ?: config('app.name', 'CMS Website') }} Admin</title>

        @if ($websiteSettings->favicon)
            <link rel="icon" href="{{ asset($websiteSettings->favicon) }}">
        @endif

        @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    </head>
    <body class="auth-body">
        <main class="auth-page">
            <div class="auth-shell">
                <section class="auth-brand-panel" aria-label="CMS admin">
                    <a class="auth-brand" href="{{ url('/') }}">
                        @if ($websiteSettings->logo)
                            <img
                                class="auth-brand-logo"
                                src="{{ asset($websiteSettings->logo) }}"
                                alt="{{ $websiteSettings->site_name ?: 'CMS Website' }} logo"
                            >
                        @else
                            <span class="auth-brand-mark" aria-hidden="true">
                                <i class="bi bi-grid-1x2-fill"></i>
                            </span>
                        @endif
                        <span>{{ $websiteSettings->site_name ?: config('app.name', 'CMS Website') }}</span>
                    </a>

                    <div class="auth-panel-copy">
                        <span class="auth-kicker">Admin Console</span>
                        <h1>Client-ready CMS control center.</h1>
                        <p>{{ $websiteSettings->site_tagline ?: 'Professional Website CMS' }}</p>
                    </div>

                    <div class="auth-panel-grid" aria-hidden="true">
                        <div>
                            <i class="bi bi-window-stack"></i>
                            <span>Content</span>
                        </div>
                        <div>
                            <i class="bi bi-bar-chart-line"></i>
                            <span>Analytics</span>
                        </div>
                        <div>
                            <i class="bi bi-shield-check"></i>
                            <span>Access</span>
                        </div>
                        <div>
                            <i class="bi bi-bell"></i>
                            <span>Alerts</span>
                        </div>
                    </div>
                </section>

                <section class="auth-card" aria-label="Authentication form">
                    {{ $slot }}
                </section>
            </div>
        </main>
    </body>
</html>
