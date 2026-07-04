<?php

namespace App\Services;

use App\Models\CustomErrorPage;
use App\Models\MaintenanceSetting;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Models\WebsiteSetting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class CustomErrorPageService
{
    /** @return array<string, array<string, mixed>> */
    public function defaults(): array
    {
        return [
            '404' => [
                'title' => 'Page Not Found',
                'subtitle' => 'Sorry, we could not find the page you are looking for.',
                'message' => 'The page may have been moved, deleted, or the link may be incorrect.',
                'button_text' => 'Back to Home',
                'button_url' => '/',
                'secondary_button_text' => 'Contact Support',
                'secondary_button_url' => '/contact',
                'illustration' => '404',
                'meta_title' => 'Page Not Found',
                'meta_description' => 'The requested page could not be found.',
                'status' => true,
            ],
            '403' => [
                'title' => 'Access Forbidden',
                'subtitle' => 'You do not have permission to access this page.',
                'message' => 'If you believe this is a mistake, please contact the administrator.',
                'button_text' => $this->safeAuthenticated() ? 'Back to Dashboard' : 'Back to Home',
                'button_url' => $this->safeAuthenticated() ? '/admin/dashboard' : '/',
                'secondary_button_text' => 'Contact Support',
                'secondary_button_url' => '/contact',
                'illustration' => '403',
                'meta_title' => 'Access Forbidden',
                'meta_description' => 'Access to this page is restricted.',
                'status' => true,
            ],
            '500' => [
                'title' => 'Something Went Wrong',
                'subtitle' => 'We are facing a temporary issue.',
                'message' => 'Please try again later or contact support if the problem continues.',
                'button_text' => 'Back to Home',
                'button_url' => '/',
                'secondary_button_text' => 'Contact Support',
                'secondary_button_url' => '/contact',
                'illustration' => '500',
                'meta_title' => 'Server Error',
                'meta_description' => 'A temporary server issue occurred.',
                'status' => true,
            ],
            '419' => [
                'title' => 'Page Expired',
                'subtitle' => 'Your session has expired.',
                'message' => 'Please refresh the page and try again.',
                'button_text' => 'Refresh Page',
                'button_url' => $this->safeCurrentUrl(),
                'secondary_button_text' => 'Login Again',
                'secondary_button_url' => '/login',
                'illustration' => '419',
                'meta_title' => 'Page Expired',
                'meta_description' => 'The page expired because the session token is no longer valid.',
                'status' => true,
            ],
            '503' => [
                'title' => 'We Are Under Maintenance',
                'subtitle' => 'Our website is temporarily unavailable.',
                'message' => 'We are improving the system and will be back soon.',
                'button_text' => 'Contact Support',
                'button_url' => '/contact',
                'secondary_button_text' => 'Back to Home',
                'secondary_button_url' => '/',
                'illustration' => '503',
                'meta_title' => 'Service Unavailable',
                'meta_description' => 'The website is temporarily unavailable.',
                'status' => true,
            ],
        ];
    }

    public function getErrorPage(string $code): ?CustomErrorPage
    {
        $code = $this->normalizeCode($code);

        try {
            if (! Schema::hasTable('custom_error_pages')) {
                return null;
            }

            return CustomErrorPage::query()
                ->where('error_code', $code)
                ->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    public function getFallbackErrorPage(string $code): array
    {
        $code = $this->normalizeCode($code);
        $defaults = $this->defaults();
        $fallback = $defaults[$code] ?? $defaults['500'];
        $fallback['error_code'] = $code;

        if ($code === '503') {
            $fallback = $this->applyMaintenanceContent($fallback);
        }

        return $fallback;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateErrorPage(CustomErrorPage $page, array $data, ?User $user = null): CustomErrorPage
    {
        $page->update([
            ...$this->cleanPayload($data),
            'updated_by' => $user?->getKey(),
        ]);

        return $page->fresh();
    }

    public function resetToDefault(CustomErrorPage $page, ?User $user = null): CustomErrorPage
    {
        $defaults = $this->getFallbackErrorPage($page->error_code);
        $page->update([
            'title' => $defaults['title'],
            'subtitle' => $defaults['subtitle'],
            'message' => $defaults['message'],
            'button_text' => $defaults['button_text'],
            'button_url' => $defaults['button_url'],
            'secondary_button_text' => $defaults['secondary_button_text'],
            'secondary_button_url' => $defaults['secondary_button_url'],
            'illustration' => $defaults['illustration'],
            'meta_title' => $defaults['meta_title'],
            'meta_description' => $defaults['meta_description'],
            'status' => true,
            'updated_by' => $user?->getKey(),
        ]);

        return $page->fresh();
    }

    public function toggleStatus(CustomErrorPage $page, ?User $user = null): CustomErrorPage
    {
        $page->update([
            'status' => ! $page->status,
            'updated_by' => $user?->getKey(),
        ]);

        return $page->fresh();
    }

    public function seedDefaultPages(): int
    {
        try {
            if (! Schema::hasTable('custom_error_pages') || CustomErrorPage::withTrashed()->exists()) {
                return 0;
            }

            $created = 0;
            foreach (CustomErrorPage::REQUIRED_CODES as $code) {
                CustomErrorPage::create([
                    'error_code' => $code,
                    ...$this->getFallbackErrorPage($code),
                ]);
                $created++;
            }

            return $created;
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return array<string, mixed> */
    public function safeSettings(): array
    {
        $settings = [
            'site_name' => (string) config('app.name', 'CMS'),
            'logo_url' => null,
            'favicon_url' => null,
            'email' => null,
            'phone' => null,
            'primary_color' => '#0d6efd',
        ];

        try {
            if (Schema::hasTable('website_settings')) {
                $website = WebsiteSetting::query()
                    ->when(
                        Schema::hasColumn('website_settings', 'status'),
                        fn ($query) => $query->where('status', true)
                    )
                    ->oldest('id')
                    ->first();

                if ($website) {
                    $settings['site_name'] = $this->cleanText($website->site_name) ?: $settings['site_name'];
                    $settings['logo_url'] = $this->safeAssetUrl($website->logo);
                    $settings['favicon_url'] = $this->safeAssetUrl($website->favicon);
                    $settings['email'] = filter_var($website->email, FILTER_VALIDATE_EMAIL) ? $website->email : null;
                    $settings['phone'] = $this->cleanText($website->phone);
                    $settings['primary_color'] = $this->safeColor($website->primary_color) ?: $settings['primary_color'];
                }
            }
        } catch (Throwable) {
            return $settings;
        }

        try {
            if (Schema::hasTable('theme_settings')) {
                $theme = ThemeSetting::query()
                    ->when(
                        Schema::hasColumn('theme_settings', 'status'),
                        fn ($query) => $query->where('status', true)
                    )
                    ->oldest('id')
                    ->first();

                if ($theme) {
                    $settings['primary_color'] = $this->safeColor($theme->primary_color) ?: $settings['primary_color'];
                }
            }
        } catch (Throwable) {
            return $settings;
        }

        return $settings;
    }

    /** @return array<string, mixed> */
    public function renderErrorPageData(string $code, ?CustomErrorPage $page = null, bool $preview = false): array
    {
        $code = $this->normalizeCode($code);
        $fallback = $this->getFallbackErrorPage($code);
        $page ??= $this->getErrorPage($code);
        $content = $fallback;

        if ($page && ($page->status || $preview)) {
            foreach ([
                'title',
                'subtitle',
                'message',
                'button_text',
                'button_url',
                'secondary_button_text',
                'secondary_button_url',
                'illustration',
                'meta_title',
                'meta_description',
            ] as $field) {
                $value = $page->{$field};
                if ($value !== null && trim((string) $value) !== '') {
                    $content[$field] = $value;
                }
            }
        }

        if ($code === '403' && $this->safeAuthenticated() && ($content['button_url'] ?? '/') === '/') {
            $content['button_text'] = 'Back to Dashboard';
            $content['button_url'] = '/admin/dashboard';
        }

        return [
            'code' => $code,
            'title' => $this->cleanText($content['title'] ?? $fallback['title']),
            'subtitle' => $this->cleanText($content['subtitle'] ?? $fallback['subtitle']),
            'message' => $this->cleanText($content['message'] ?? $fallback['message']),
            'button_text' => $this->cleanText($content['button_text'] ?? $fallback['button_text']),
            'button_url' => $this->safeUrl($content['button_url'] ?? $fallback['button_url'], '/'),
            'secondary_button_text' => $this->cleanText($content['secondary_button_text'] ?? null),
            'secondary_button_url' => $this->safeUrl($content['secondary_button_url'] ?? null, '/contact'),
            'illustration' => $this->cleanText($content['illustration'] ?? $code) ?: $code,
            'meta_title' => $this->cleanText($content['meta_title'] ?? $content['title'] ?? $fallback['meta_title']),
            'meta_description' => $this->cleanText($content['meta_description'] ?? $fallback['meta_description']),
            'settings' => $this->safeSettings(),
            'home_url' => url('/'),
            'contact_url' => url('/contact'),
            'expected_back' => $content['expected_back'] ?? null,
            'preview' => $preview,
        ];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function cleanPayload(array $data): array
    {
        $clean = [];
        foreach ([
            'title',
            'subtitle',
            'message',
            'button_text',
            'secondary_button_text',
            'illustration',
            'meta_title',
            'meta_description',
        ] as $field) {
            $clean[$field] = array_key_exists($field, $data) ? $this->cleanText($data[$field]) : null;
        }

        $clean['button_url'] = array_key_exists('button_url', $data) ? $this->nullableSafeUrl($data['button_url']) : null;
        $clean['secondary_button_url'] = array_key_exists('secondary_button_url', $data) ? $this->nullableSafeUrl($data['secondary_button_url']) : null;
        $clean['status'] = (bool) ($data['status'] ?? false);

        return $clean;
    }

    /** @param array<string, mixed> $fallback @return array<string, mixed> */
    private function applyMaintenanceContent(array $fallback): array
    {
        try {
            $maintenance = MaintenanceSetting::firstSetting();
            if (! $maintenance || ! $maintenance->isCurrentlyActive()) {
                return $fallback;
            }

            $fallback['title'] = $this->cleanText($maintenance->title) ?: $fallback['title'];
            $fallback['message'] = $this->cleanText($maintenance->message) ?: $fallback['message'];
            $fallback['button_text'] = $this->cleanText($maintenance->button_text) ?: $fallback['button_text'];
            $fallback['button_url'] = $this->nullableSafeUrl($maintenance->button_url) ?: $fallback['button_url'];
            $fallback['expected_back'] = $maintenance->end_at?->format('d M Y, h:i A');

            return $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    private function normalizeCode(string $code): string
    {
        $code = preg_replace('/[^0-9]/', '', $code) ?: '500';

        return in_array($code, CustomErrorPage::REQUIRED_CODES, true) ? $code : '500';
    }

    private function cleanText(mixed $value): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : $value;
    }

    private function safeColor(?string $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : null;
    }

    private function safeAssetUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '' || preg_match('/(?:javascript|data)\s*:/i', $path)) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $scheme = parse_url($path, PHP_URL_SCHEME);

            return in_array($scheme, ['http', 'https'], true) ? $path : null;
        }

        $relative = ltrim(str_replace('\\', '/', $path), '/');
        if ($relative === '' || str_contains($relative, '..') || ! File::exists(public_path($relative))) {
            return null;
        }

        return asset($relative);
    }

    private function nullableSafeUrl(mixed $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        return $this->safeUrl($url, '/');
    }

    private function safeUrl(mixed $url, string $fallback): string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/(?:javascript|data|vbscript)\s*:|[\x00-\x1F]/i', $url)) {
            return $fallback;
        }

        if (filter_var($url, FILTER_VALIDATE_URL)) {
            $scheme = parse_url($url, PHP_URL_SCHEME);

            return in_array($scheme, ['http', 'https'], true) ? $url : $fallback;
        }

        if (Str::startsWith($url, '/') && ! Str::startsWith($url, '//') && ! str_contains($url, '\\') && ! str_contains($url, '..')) {
            return $url;
        }

        return $fallback;
    }

    private function safeAuthenticated(): bool
    {
        try {
            return auth()->check();
        } catch (Throwable) {
            return false;
        }
    }

    private function safeCurrentUrl(): string
    {
        try {
            return request()?->fullUrl() ?: '/';
        } catch (Throwable) {
            return '/';
        }
    }
}
