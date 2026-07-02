<?php

namespace App\Services;

use App\Models\PageView;
use App\Models\Tenant;
use App\Models\VisitorSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AnalyticsService
{
    /** @return array{tracked: bool, page_view_id: int|null} */
    public function trackPageView(Request $request): array
    {
        if (! Schema::hasTable('page_views') || ! Schema::hasTable('visitor_sessions')) {
            return ['tracked' => false, 'page_view_id' => null];
        }

        $path = $this->sanitizePath($request->input('path'));
        if (! $path || ! $this->isTrackablePath($path)) {
            return ['tracked' => false, 'page_view_id' => null];
        }

        $session = $this->getOrCreateVisitorSession($request);
        if (! $session) {
            return ['tracked' => false, 'page_view_id' => null];
        }

        $now = now();
        $userAgent = $this->sanitizeUserAgent($request->userAgent());
        $attributes = [
            'tenant_id' => $session->tenant_id,
            'visitor_session_id' => $session->id,
            'session_id' => $session->session_id,
            'visitor_hash' => $session->visitor_hash,
            'url' => $this->sanitizeUrl($request->input('url')),
            'path' => $path,
            'page_title' => $this->sanitizeText($request->input('page_title'), 255),
            'referrer' => $this->sanitizeUrl($request->input('referrer')),
            'ip_address' => $this->maskIp($request->ip()),
            'user_agent' => $userAgent,
            'browser' => $session->browser ?: $this->detectBrowser($userAgent),
            'os' => $session->os ?: $this->detectOs($userAgent),
            'device' => $session->device ?: $this->detectDevice($userAgent),
            'viewed_at' => $now,
        ];

        $pageView = PageView::query()->create($attributes);
        $session->update([
            'last_page' => $path,
            'last_activity_at' => $now,
        ]);
        $session->increment('page_views');

        return ['tracked' => true, 'page_view_id' => $pageView->id];
    }

    public function getOrCreateVisitorSession(Request $request): ?VisitorSession
    {
        $tenantId = $this->tenantId();
        $sessionId = $this->sessionId($request);
        $visitorHash = $this->createVisitorHash($request);
        $now = now();

        $session = VisitorSession::query()
            ->where('visitor_hash', $visitorHash)
            ->when($sessionId, fn ($query) => $query->where('session_id', $sessionId))
            ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))
            ->where('last_activity_at', '>=', $now->copy()->subMinutes(30))
            ->latest('last_activity_at')
            ->first();

        if ($session) {
            return $session;
        }

        $userAgent = $this->sanitizeUserAgent($request->userAgent());
        $path = $this->sanitizePath($request->input('path')) ?: '/';

        return VisitorSession::query()->create([
            'tenant_id' => $tenantId,
            'session_id' => $sessionId,
            'visitor_hash' => $visitorHash,
            'ip_address' => $this->maskIp($request->ip()),
            'user_agent' => $userAgent,
            'browser' => $this->detectBrowser($userAgent),
            'os' => $this->detectOs($userAgent),
            'device' => $this->detectDevice($userAgent),
            'referrer' => $this->sanitizeUrl($request->input('referrer')),
            'landing_page' => $path,
            'last_page' => $path,
            'started_at' => $now,
            'last_activity_at' => $now,
            'page_views' => 0,
        ]);
    }

    public function createVisitorHash(Request $request): string
    {
        $fingerprint = implode('|', [
            $request->ip() ?: 'unknown',
            $request->userAgent() ?: 'unknown',
            $this->sessionId($request) ?: 'no-session',
        ]);

        return hash_hmac('sha256', $fingerprint, (string) config('app.key'));
    }

    public function detectBrowser(?string $userAgent): string
    {
        $userAgent = (string) $userAgent;

        return match (true) {
            stripos($userAgent, 'Edg/') !== false || stripos($userAgent, 'Edge/') !== false => 'Edge',
            stripos($userAgent, 'Chrome/') !== false && stripos($userAgent, 'Chromium') === false => 'Chrome',
            stripos($userAgent, 'Firefox/') !== false => 'Firefox',
            stripos($userAgent, 'Safari/') !== false && stripos($userAgent, 'Chrome/') === false => 'Safari',
            stripos($userAgent, 'OPR/') !== false || stripos($userAgent, 'Opera') !== false => 'Opera',
            stripos($userAgent, 'bot') !== false || stripos($userAgent, 'crawler') !== false => 'Bot',
            default => 'Other',
        };
    }

    public function detectOs(?string $userAgent): string
    {
        $userAgent = (string) $userAgent;

        return match (true) {
            stripos($userAgent, 'Windows') !== false => 'Windows',
            stripos($userAgent, 'Android') !== false => 'Android',
            stripos($userAgent, 'iPhone') !== false || stripos($userAgent, 'iPad') !== false => 'iOS',
            stripos($userAgent, 'Mac OS X') !== false || stripos($userAgent, 'Macintosh') !== false => 'macOS',
            stripos($userAgent, 'Linux') !== false => 'Linux',
            default => 'Other',
        };
    }

    public function detectDevice(?string $userAgent): string
    {
        $userAgent = (string) $userAgent;

        return match (true) {
            stripos($userAgent, 'bot') !== false || stripos($userAgent, 'crawler') !== false => 'bot',
            stripos($userAgent, 'iPad') !== false || stripos($userAgent, 'Tablet') !== false => 'tablet',
            stripos($userAgent, 'Mobile') !== false || stripos($userAgent, 'Android') !== false || stripos($userAgent, 'iPhone') !== false => 'mobile',
            default => 'desktop',
        };
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function getDashboardStats(?int $tenantId = null, ?array $dateRange = null): array
    {
        $sessions = $this->visitorSessionsQuery($tenantId, $dateRange);
        $pageViews = $this->pageViewsQuery($tenantId, $dateRange);
        $totalVisitors = (clone $sessions)->count();
        $uniqueVisitors = (clone $sessions)->whereNotNull('visitor_hash')->distinct('visitor_hash')->count('visitor_hash');
        $totalPageViews = (clone $pageViews)->count();
        $conversionStats = $this->getConversionStats($tenantId, $dateRange, $uniqueVisitors);

        return [
            'total_visitors' => $totalVisitors,
            'unique_visitors' => $uniqueVisitors,
            'total_page_views' => $totalPageViews,
            'today_visitors' => $this->visitorSessionsQuery($tenantId, ['from' => now()->startOfDay(), 'to' => now()->endOfDay()])->count(),
            'today_page_views' => $this->pageViewsQuery($tenantId, ['from' => now()->startOfDay(), 'to' => now()->endOfDay()])->count(),
            'week_visitors' => $this->visitorSessionsQuery($tenantId, ['from' => now()->startOfWeek(), 'to' => now()->endOfDay()])->count(),
            'month_visitors' => $this->visitorSessionsQuery($tenantId, ['from' => now()->startOfMonth(), 'to' => now()->endOfDay()])->count(),
            'average_page_views' => $totalVisitors > 0 ? round($totalPageViews / $totalVisitors, 2) : 0,
            'conversion_rate' => $conversionStats['leads_rate'],
            'conversions' => $conversionStats,
            'visitors_by_day' => $this->dailyCounts('visitor_sessions', 'started_at', $tenantId, $dateRange),
            'page_views_by_day' => $this->dailyCounts('page_views', 'viewed_at', $tenantId, $dateRange),
        ];
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function getTopPages(?int $tenantId = null, ?array $dateRange = null, int $limit = 20): array
    {
        if (! Schema::hasTable('page_views')) {
            return [];
        }

        return $this->pageViewsQuery($tenantId, $dateRange)
            ->select([
                'path',
                DB::raw('MAX(page_title) as page_title'),
                DB::raw('COUNT(*) as total_views'),
                DB::raw('COUNT(DISTINCT visitor_hash) as unique_visitors'),
                DB::raw('MAX(viewed_at) as last_viewed_at'),
            ])
            ->whereNotNull('path')
            ->groupBy('path')
            ->orderByDesc('total_views')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'path' => $row->path,
                'page_title' => $row->page_title,
                'total_views' => (int) $row->total_views,
                'unique_visitors' => (int) $row->unique_visitors,
                'last_viewed_at' => $row->last_viewed_at ? Carbon::parse($row->last_viewed_at) : null,
            ])
            ->all();
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function getReferrerStats(?int $tenantId = null, ?array $dateRange = null, int $limit = 20): array
    {
        if (! Schema::hasTable('page_views')) {
            return ['top' => [], 'summary' => []];
        }

        $rows = $this->pageViewsQuery($tenantId, $dateRange)
            ->select(['referrer', DB::raw('COUNT(*) as total')])
            ->groupBy('referrer')
            ->orderByDesc('total')
            ->limit(max($limit, 50))
            ->get();

        $summary = ['Direct' => 0, 'Search' => 0, 'Social' => 0, 'Other' => 0];
        $top = $rows->map(function ($row) use (&$summary): array {
            $source = $this->referrerSource($row->referrer);
            $summary[$source] += (int) $row->total;

            return [
                'referrer' => $row->referrer ?: 'Direct',
                'source' => $source,
                'total' => (int) $row->total,
            ];
        })->take($limit)->values()->all();

        return ['top' => $top, 'summary' => $summary];
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function getDeviceStats(?int $tenantId = null, ?array $dateRange = null): array
    {
        return $this->groupedPageViewStats('device', $tenantId, $dateRange, ['desktop', 'mobile', 'tablet', 'bot']);
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function getBrowserStats(?int $tenantId = null, ?array $dateRange = null): array
    {
        return $this->groupedPageViewStats('browser', $tenantId, $dateRange);
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function getOsStats(?int $tenantId = null, ?array $dateRange = null): array
    {
        return $this->groupedPageViewStats('os', $tenantId, $dateRange);
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function getConversionStats(?int $tenantId = null, ?array $dateRange = null, ?int $uniqueVisitors = null): array
    {
        $uniqueVisitors ??= $this->visitorSessionsQuery($tenantId, $dateRange)
            ->whereNotNull('visitor_hash')
            ->distinct('visitor_hash')
            ->count('visitor_hash');

        $leads = $this->conversionCount('leads', $tenantId, $dateRange);
        $contactMessages = $this->conversionCount('contact_messages', $tenantId, $dateRange);
        $newsletterSubscribers = $this->conversionCount('newsletter_subscribers', $tenantId, $dateRange);

        return [
            'leads' => $leads,
            'contact_messages' => $contactMessages,
            'newsletter_subscribers' => $newsletterSubscribers,
            'leads_today' => $this->conversionCount('leads', $tenantId, ['from' => now()->startOfDay(), 'to' => now()->endOfDay()]),
            'contact_messages_today' => $this->conversionCount('contact_messages', $tenantId, ['from' => now()->startOfDay(), 'to' => now()->endOfDay()]),
            'newsletter_subscribers_today' => $this->conversionCount('newsletter_subscribers', $tenantId, ['from' => now()->startOfDay(), 'to' => now()->endOfDay()]),
            'leads_rate' => $uniqueVisitors > 0 ? round(($leads / $uniqueVisitors) * 100, 2) : 0,
            'contact_messages_rate' => $uniqueVisitors > 0 ? round(($contactMessages / $uniqueVisitors) * 100, 2) : 0,
            'newsletter_subscribers_rate' => $uniqueVisitors > 0 ? round(($newsletterSubscribers / $uniqueVisitors) * 100, 2) : 0,
        ];
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function visitorSessionsQuery(?int $tenantId = null, ?array $dateRange = null): Builder
    {
        $query = DB::table('visitor_sessions')->whereNull('deleted_at');

        return $this->applyTenantAndDate($query, $tenantId, $dateRange, 'started_at');
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    public function pageViewsQuery(?int $tenantId = null, ?array $dateRange = null): Builder
    {
        $query = DB::table('page_views')->whereNull('deleted_at');

        return $this->applyTenantAndDate($query, $tenantId, $dateRange, 'viewed_at');
    }

    public function isTrackablePath(?string $path): bool
    {
        $path = '/'.ltrim((string) $path, '/');
        $lower = strtolower($path);

        if ($lower === '/api/analytics/track') {
            return true;
        }

        if (preg_match('#^/(admin|dashboard|login|register|logout|forgot-password|reset-password|verify-email|password|profile)(/|$)#', $lower)) {
            return false;
        }

        if (preg_match('#^/(api|assets|build|storage|vendor)(/|$)#', $lower)) {
            return false;
        }

        return ! preg_match('/\.(?:css|js|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|pdf|zip)$/i', $lower);
    }

    public function sanitizePath(mixed $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        $parsed = parse_url($path);
        $clean = $parsed['path'] ?? $path;
        $clean = '/'.ltrim(str_replace('\\', '/', $clean), '/');
        $clean = preg_replace('#/+#', '/', $clean) ?: '/';

        return Str::limit($clean, 500, '');
    }

    private function sanitizeUrl(mixed $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return Str::limit(strip_tags($url), 1000, '');
        }

        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']).'://' : '';
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        $path = $parts['path'] ?? '';

        if ($host === '') {
            return $this->sanitizePath($path ?: $url);
        }

        if (! in_array(rtrim($scheme, '://'), ['http', 'https'], true)) {
            return null;
        }

        return Str::limit($scheme.$host.$path, 1000, '');
    }

    private function sanitizeText(mixed $value, int $limit): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : Str::limit($value, $limit, '');
    }

    private function sanitizeUserAgent(?string $userAgent): ?string
    {
        $userAgent = trim((string) $userAgent);

        return $userAgent === '' ? null : Str::limit($userAgent, 1000, '');
    }

    private function maskIp(?string $ip): ?string
    {
        if (! $ip) {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[3] = '0';

            return implode('.', $parts);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $ip);

            return implode(':', array_slice($parts, 0, 4)).'::';
        }

        return null;
    }

    private function sessionId(Request $request): ?string
    {
        try {
            return $request->hasSession() ? Str::limit($request->session()->getId(), 120, '') : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function tenantId(): ?int
    {
        if (! Schema::hasTable('tenants')) {
            return null;
        }

        return app(TenantManager::class)->currentId();
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    private function applyTenantAndDate(Builder $query, ?int $tenantId, ?array $dateRange, string $dateColumn): Builder
    {
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        if ($dateRange) {
            $query->whereBetween($dateColumn, [$dateRange['from'], $dateRange['to']]);
        }

        return $query;
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    private function dailyCounts(string $table, string $column, ?int $tenantId, ?array $dateRange): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        $range = $dateRange ?? ['from' => now()->subDays(6)->startOfDay(), 'to' => now()->endOfDay()];
        $from = Carbon::parse($range['from'])->startOfDay();
        $to = Carbon::parse($range['to'])->endOfDay();
        $format = $this->dateSelectExpression($column);

        $query = DB::table($table)
            ->whereNull('deleted_at')
            ->whereBetween($column, [$from, $to])
            ->selectRaw("{$format} as day, COUNT(*) as total")
            ->groupBy('day')
            ->orderBy('day');

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $counts = $query->pluck('total', 'day');
        $days = [];
        for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
            $key = $date->toDateString();
            $days[$key] = (int) ($counts[$key] ?? 0);
        }

        return $days;
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    private function groupedPageViewStats(string $column, ?int $tenantId, ?array $dateRange, array $preferred = []): array
    {
        if (! Schema::hasTable('page_views')) {
            return [];
        }

        $rows = $this->pageViewsQuery($tenantId, $dateRange)
            ->selectRaw("COALESCE({$column}, 'Other') as label, COUNT(*) as total")
            ->groupBy('label')
            ->orderByDesc('total')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->label => (int) $row->total])
            ->all();

        foreach ($preferred as $label) {
            $rows[$label] ??= 0;
        }

        arsort($rows);

        return $rows;
    }

    /** @param array{from: CarbonInterface, to: CarbonInterface}|null $dateRange */
    private function conversionCount(string $table, ?int $tenantId, ?array $dateRange): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $query = DB::table($table);
        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if ($tenantId && Schema::hasColumn($table, 'tenant_id')) {
            $query->where('tenant_id', $tenantId);
        }
        if ($dateRange && Schema::hasColumn($table, 'created_at')) {
            $query->whereBetween('created_at', [$dateRange['from'], $dateRange['to']]);
        }

        return $query->count();
    }

    private function referrerSource(?string $referrer): string
    {
        $referrer = strtolower((string) $referrer);
        if ($referrer === '') {
            return 'Direct';
        }

        return match (true) {
            str_contains($referrer, 'google.') || str_contains($referrer, 'bing.') || str_contains($referrer, 'duckduckgo.') || str_contains($referrer, 'yahoo.') => 'Search',
            str_contains($referrer, 'facebook.') || str_contains($referrer, 'instagram.') || str_contains($referrer, 'linkedin.') || str_contains($referrer, 'twitter.') || str_contains($referrer, 'x.com') || str_contains($referrer, 'youtube.') => 'Social',
            default => 'Other',
        };
    }

    private function dateSelectExpression(string $column): string
    {
        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'sqlite' => "strftime('%Y-%m-%d', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY-MM-DD')",
            default => "DATE({$column})",
        };
    }
}
