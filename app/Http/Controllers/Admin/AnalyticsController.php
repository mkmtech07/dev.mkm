<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageView;
use App\Models\Tenant;
use App\Models\VisitorSession;
use App\Services\AnalyticsService;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function dashboard(Request $request, AnalyticsService $analytics): View
    {
        [$tenantId, $tenants, $tenantFilter] = $this->tenantContext($request);
        $dateRange = $this->dateRange($request);

        return view('admin.analytics.dashboard', [
            ...$this->sharedFilters($request, $tenants, $tenantFilter),
            'stats' => $analytics->getDashboardStats($tenantId, $dateRange),
            'topPages' => $analytics->getTopPages($tenantId, $dateRange, 8),
            'referrers' => $analytics->getReferrerStats($tenantId, $dateRange, 8),
            'devices' => $analytics->getDeviceStats($tenantId, $dateRange),
            'browsers' => $analytics->getBrowserStats($tenantId, $dateRange),
        ]);
    }

    public function visitors(Request $request): View
    {
        [$tenantId, $tenants, $tenantFilter] = $this->tenantContext($request);
        $dateRange = $this->dateRange($request);
        $search = $this->search($request);
        $device = $this->filterValue($request, 'device', 50);
        $browser = $this->filterValue($request, 'browser', 100);

        $visitorSessions = VisitorSession::query()
            ->with('tenant:id,name,slug')
            ->withCount('pageViews')
            ->forTenant($tenantId)
            ->when($dateRange, fn ($query) => $query->whereBetween('started_at', [$dateRange['from'], $dateRange['to']]))
            ->when($device !== '', fn ($query) => $query->where('device', $device))
            ->when($browser !== '', fn ($query) => $query->where('browser', $browser))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('session_id', 'like', "%{$search}%")
                    ->orWhere('visitor_hash', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('browser', 'like', "%{$search}%")
                    ->orWhere('device', 'like', "%{$search}%")
                    ->orWhere('referrer', 'like', "%{$search}%")
                    ->orWhere('landing_page', 'like', "%{$search}%")
                    ->orWhere('last_page', 'like', "%{$search}%");
            }))
            ->latest('last_activity_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.analytics.visitors', [
            ...$this->sharedFilters($request, $tenants, $tenantFilter),
            'visitorSessions' => $visitorSessions,
            'search' => $search,
            'device' => $device,
            'browser' => $browser,
            'deviceOptions' => $this->distinctOptions('visitor_sessions', 'device', $tenantId),
            'browserOptions' => $this->distinctOptions('visitor_sessions', 'browser', $tenantId),
        ]);
    }

    public function pageViews(Request $request): View
    {
        [$tenantId, $tenants, $tenantFilter] = $this->tenantContext($request);
        $dateRange = $this->dateRange($request);
        $search = $this->search($request);

        $pageViews = PageView::query()
            ->with(['tenant:id,name,slug', 'visitorSession:id,visitor_hash,session_id'])
            ->forTenant($tenantId)
            ->when($dateRange, fn ($query) => $query->whereBetween('viewed_at', [$dateRange['from'], $dateRange['to']]))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('path', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%")
                    ->orWhere('page_title', 'like', "%{$search}%")
                    ->orWhere('referrer', 'like', "%{$search}%")
                    ->orWhere('visitor_hash', 'like', "%{$search}%");
            }))
            ->latest('viewed_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.analytics.page-views', [
            ...$this->sharedFilters($request, $tenants, $tenantFilter),
            'pageViews' => $pageViews,
            'search' => $search,
        ]);
    }

    public function topPages(Request $request, AnalyticsService $analytics): View
    {
        [$tenantId, $tenants, $tenantFilter] = $this->tenantContext($request);

        return view('admin.analytics.top-pages', [
            ...$this->sharedFilters($request, $tenants, $tenantFilter),
            'topPages' => $analytics->getTopPages($tenantId, $this->dateRange($request), 50),
        ]);
    }

    public function referrers(Request $request, AnalyticsService $analytics): View
    {
        [$tenantId, $tenants, $tenantFilter] = $this->tenantContext($request);

        return view('admin.analytics.referrers', [
            ...$this->sharedFilters($request, $tenants, $tenantFilter),
            'referrers' => $analytics->getReferrerStats($tenantId, $this->dateRange($request), 50),
        ]);
    }

    public function devices(Request $request, AnalyticsService $analytics): View
    {
        [$tenantId, $tenants, $tenantFilter] = $this->tenantContext($request);
        $dateRange = $this->dateRange($request);

        return view('admin.analytics.devices', [
            ...$this->sharedFilters($request, $tenants, $tenantFilter),
            'devices' => $analytics->getDeviceStats($tenantId, $dateRange),
            'browsers' => $analytics->getBrowserStats($tenantId, $dateRange),
            'operatingSystems' => $analytics->getOsStats($tenantId, $dateRange),
        ]);
    }

    /** @return array{0: int|null, 1: Collection<int, Tenant>, 2: string} */
    private function tenantContext(Request $request): array
    {
        if (! Schema::hasTable('tenants')) {
            abort_unless($request->user()?->isSuperAdmin(), 403);

            return [null, collect(), 'all'];
        }

        $user = $request->user();
        $tenants = Tenant::query()->orderBy('name')->get(['id', 'name', 'slug', 'status', 'is_demo']);
        $selectedTenantId = app(TenantManager::class)->selectedTenant()?->id;
        abort_if(! $user?->isSuperAdmin() && ! $selectedTenantId, 403);
        $filter = (string) $request->query('tenant_id', $selectedTenantId ?: 'all');

        if ($user?->isSuperAdmin() && $filter === 'all') {
            return [null, $tenants, 'all'];
        }

        if ($user?->isSuperAdmin() && ctype_digit($filter) && $tenants->contains('id', (int) $filter)) {
            return [(int) $filter, $tenants, $filter];
        }

        return [$selectedTenantId, $tenants, (string) $selectedTenantId];
    }

    /** @return array{from: Carbon, to: Carbon} */
    private function dateRange(Request $request): array
    {
        $range = (string) $request->query('range', 'last_30_days');
        $today = now();

        if ($range === 'today') {
            return ['from' => $today->copy()->startOfDay(), 'to' => $today->copy()->endOfDay()];
        }
        if ($range === 'last_7_days') {
            return ['from' => $today->copy()->subDays(6)->startOfDay(), 'to' => $today->copy()->endOfDay()];
        }
        if ($range === 'this_month') {
            return ['from' => $today->copy()->startOfMonth(), 'to' => $today->copy()->endOfDay()];
        }
        if ($range === 'custom') {
            $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_from'))
                ? Carbon::parse($request->query('date_from'))->startOfDay()
                : $today->copy()->subDays(29)->startOfDay();
            $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_to'))
                ? Carbon::parse($request->query('date_to'))->endOfDay()
                : $today->copy()->endOfDay();

            return $from->gt($to)
                ? ['from' => $to->copy()->startOfDay(), 'to' => $from->copy()->endOfDay()]
                : ['from' => $from, 'to' => $to];
        }

        return ['from' => $today->copy()->subDays(29)->startOfDay(), 'to' => $today->copy()->endOfDay()];
    }

    /** @return array<string, mixed> */
    private function sharedFilters(Request $request, $tenants, string $tenantFilter): array
    {
        return [
            'range' => (string) $request->query('range', 'last_30_days'),
            'dateFrom' => (string) $request->query('date_from', ''),
            'dateTo' => (string) $request->query('date_to', ''),
            'tenants' => $tenants,
            'tenantFilter' => $tenantFilter,
            'dateRange' => $this->dateRange($request),
        ];
    }

    private function search(Request $request): string
    {
        return str(trim((string) $request->query('search')))->limit(255, '')->toString();
    }

    private function filterValue(Request $request, string $key, int $limit): string
    {
        return str(trim((string) $request->query($key)))->limit($limit, '')->toString();
    }

    /** @return array<int, string> */
    private function distinctOptions(string $table, string $column, ?int $tenantId): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        return VisitorSession::query()
            ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->filter()
            ->values()
            ->all();
    }
}
