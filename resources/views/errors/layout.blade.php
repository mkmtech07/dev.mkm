@php
    $errorPage ??= app(\App\Services\CustomErrorPageService::class)->renderErrorPageData($code ?? '500');
    $settings = $errorPage['settings'] ?? [];
    $siteName = $settings['site_name'] ?? config('app.name', 'CMS');
    $primaryColor = $settings['primary_color'] ?? '#0d6efd';
    $logoUrl = $settings['logo_url'] ?? null;
    $faviconUrl = $settings['favicon_url'] ?? null;
    $supportEmail = $settings['email'] ?? null;
    $supportPhone = $settings['phone'] ?? null;
    $buttonUrl = $errorPage['button_url'] ?? '/';
    $secondaryUrl = $errorPage['secondary_button_url'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="{{ $errorPage['meta_description'] ?? '' }}">
    <title>{{ $errorPage['meta_title'] ?? $errorPage['title'] }} | {{ $siteName }}</title>
    @if($faviconUrl)
        <link rel="icon" href="{{ $faviconUrl }}">
    @endif
    <style>
        :root {
            --error-primary: {{ $primaryColor }};
            --error-primary-soft: color-mix(in srgb, var(--error-primary) 13%, #ffffff);
            --error-text: #162033;
            --error-muted: #657083;
            --error-border: #dbe3ef;
            --error-bg: #f5f7fb;
        }
        * { box-sizing: border-box; }
        html { min-height: 100%; }
        body {
            min-height: 100vh;
            margin: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background:
                radial-gradient(circle at 10% 10%, rgba(13, 110, 253, 0.08), transparent 30rem),
                linear-gradient(135deg, #f8fbff 0%, var(--error-bg) 100%);
            color: var(--error-text);
        }
        .error-page {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 32px 18px;
        }
        .error-shell {
            width: min(100%, 920px);
            display: grid;
            grid-template-columns: minmax(0, 1fr) 220px;
            gap: 32px;
            align-items: center;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid var(--error-border);
            border-radius: 8px;
            box-shadow: 0 24px 70px rgba(27, 39, 62, 0.12);
            padding: 36px;
        }
        .error-brand {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 32px;
            color: var(--error-text);
            text-decoration: none;
            font-weight: 700;
        }
        .error-brand img {
            max-width: 44px;
            max-height: 44px;
            object-fit: contain;
        }
        .error-brand-mark {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            background: var(--error-primary);
            color: #fff;
            font-weight: 800;
        }
        .error-code {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            background: var(--error-primary-soft);
            color: var(--error-primary);
            border: 1px solid color-mix(in srgb, var(--error-primary) 25%, #ffffff);
            padding: 6px 12px;
            font-size: 0.875rem;
            font-weight: 700;
            margin-bottom: 18px;
        }
        h1 {
            margin: 0;
            font-size: clamp(2rem, 5vw, 3.75rem);
            line-height: 1.05;
            letter-spacing: 0;
        }
        .error-subtitle {
            margin: 18px 0 0;
            font-size: clamp(1.05rem, 2.4vw, 1.25rem);
            color: var(--error-muted);
            line-height: 1.6;
        }
        .error-message {
            max-width: 620px;
            margin: 14px 0 0;
            color: var(--error-muted);
            line-height: 1.7;
        }
        .error-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 28px;
        }
        .error-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 10px 18px;
            border-radius: 7px;
            border: 1px solid var(--error-border);
            background: #fff;
            color: var(--error-text);
            text-decoration: none;
            font-weight: 700;
            cursor: pointer;
        }
        .error-button.primary {
            background: var(--error-primary);
            border-color: var(--error-primary);
            color: #fff;
        }
        .error-support {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 24px;
            color: var(--error-muted);
            font-size: 0.95rem;
        }
        .error-support a {
            color: var(--error-primary);
            text-decoration: none;
            font-weight: 700;
        }
        .error-visual {
            min-height: 230px;
            border-radius: 8px;
            background:
                linear-gradient(145deg, color-mix(in srgb, var(--error-primary) 16%, #ffffff), #ffffff);
            border: 1px solid color-mix(in srgb, var(--error-primary) 18%, #ffffff);
            display: grid;
            place-items: center;
            position: relative;
            overflow: hidden;
        }
        .error-visual::before,
        .error-visual::after {
            content: "";
            position: absolute;
            inset: auto;
            border-radius: 999px;
            border: 1px solid color-mix(in srgb, var(--error-primary) 20%, transparent);
        }
        .error-visual::before {
            width: 170px;
            height: 170px;
        }
        .error-visual::after {
            width: 110px;
            height: 110px;
            background: rgba(255, 255, 255, 0.58);
        }
        .error-visual span {
            position: relative;
            z-index: 1;
            color: var(--error-primary);
            font-size: clamp(3rem, 9vw, 5.5rem);
            font-weight: 900;
        }
        .expected-back {
            margin-top: 16px;
            color: var(--error-muted);
            font-weight: 700;
        }
        @media (max-width: 760px) {
            .error-shell {
                grid-template-columns: 1fr;
                padding: 24px;
            }
            .error-visual {
                order: -1;
                min-height: 160px;
            }
            .error-brand {
                margin-bottom: 22px;
            }
            .error-actions {
                flex-direction: column;
            }
            .error-button {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <main class="error-page">
        <section class="error-shell" aria-labelledby="error-title">
            <div>
                <a class="error-brand" href="{{ $errorPage['home_url'] ?? url('/') }}">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $siteName }} logo">
                    @else
                        <span class="error-brand-mark" aria-hidden="true">{{ str($siteName)->substr(0, 1)->upper() }}</span>
                    @endif
                    <span>{{ $siteName }}</span>
                </a>

                <div class="error-code">Error {{ $errorPage['code'] }}</div>
                <h1 id="error-title">{{ $errorPage['title'] }}</h1>
                <p class="error-subtitle">{{ $errorPage['subtitle'] }}</p>
                <p class="error-message">{{ $errorPage['message'] }}</p>

                @if(! empty($errorPage['expected_back']))
                    <p class="expected-back">Expected back: {{ $errorPage['expected_back'] }}</p>
                @endif

                <div class="error-actions">
                    <a class="error-button primary" href="{{ $buttonUrl }}">{{ $errorPage['button_text'] ?: 'Back to Home' }}</a>
                    @if($buttonUrl !== '/')
                        <a class="error-button" href="{{ $errorPage['home_url'] ?? url('/') }}">Home</a>
                    @endif
                    @if(! empty($errorPage['secondary_button_text']) && $secondaryUrl)
                        <a class="error-button" href="{{ $secondaryUrl }}">{{ $errorPage['secondary_button_text'] }}</a>
                    @endif
                    <button class="error-button" type="button" onclick="window.history.length > 1 ? window.history.back() : window.location.assign('{{ $errorPage['home_url'] ?? url('/') }}')">Back</button>
                </div>

                @if($supportEmail || $supportPhone)
                    <div class="error-support">
                        @if($supportEmail)
                            <span>Email <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a></span>
                        @endif
                        @if($supportPhone)
                            <span>Phone <a href="tel:{{ preg_replace('/\s+/', '', $supportPhone) }}">{{ $supportPhone }}</a></span>
                        @endif
                    </div>
                @endif
            </div>
            <div class="error-visual" aria-hidden="true">
                <span>{{ $errorPage['illustration'] ?: $errorPage['code'] }}</span>
            </div>
        </section>
    </main>
</body>
</html>
