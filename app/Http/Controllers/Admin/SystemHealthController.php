<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Services\ActivityLogger;
use App\Services\AdminNotificationService;
use App\Services\SystemHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class SystemHealthController extends Controller
{
    public function dashboard(SystemHealthService $health): View
    {
        return view('admin.system-health.dashboard', [
            'report' => $health->runAllChecks(),
        ]);
    }

    public function run(
        Request $request,
        SystemHealthService $health,
        ActivityLogger $logger,
        AdminNotificationService $notifications,
    ): RedirectResponse {
        $report = $health->runAllChecks();

        $logger->log(
            'system_health_run',
            'system_health',
            'System health check was run from the admin dashboard.',
            null,
            null,
            [
                'overall_status' => $report['overall_status'],
                'summary' => $report['summary'],
                'score' => $report['score'],
            ],
            user: $request->user(),
        );
        $this->notifyCriticalIssues($report, $notifications);

        return back()->with('success', 'System health check completed.');
    }

    public function report(SystemHealthService $health): JsonResponse
    {
        return response()
            ->json($health->runAllChecks())
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function clearCache(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $validated = $request->validate([
            'caches' => ['nullable', 'array'],
            'caches.*' => ['string', 'in:application,config,route,view'],
        ]);
        $caches = $validated['caches'] ?? ['application', 'config', 'route', 'view'];
        $caches = $caches === [] ? ['application', 'config', 'route', 'view'] : $caches;

        foreach (array_unique($caches) as $cache) {
            match ($cache) {
                'application' => Artisan::call('cache:clear'),
                'config' => Artisan::call('config:clear'),
                'route' => Artisan::call('route:clear'),
                'view' => Artisan::call('view:clear'),
            };
        }

        $logger->log(
            'cache_clear',
            'system_health',
            'Cleared selected Laravel caches from the health dashboard.',
            null,
            null,
            ['caches' => array_values(array_unique($caches))],
            user: $request->user(),
        );

        return back()->with('success', 'Selected caches cleared successfully.');
    }

    public function storageLink(Request $request, ActivityLogger $logger): RedirectResponse
    {
        if (File::exists(public_path('storage'))) {
            return back()->with('success', 'public/storage is already available.');
        }

        try {
            Artisan::call('storage:link');
        } catch (Throwable) {
            $logger->log(
                'storage_link_failed',
                'system_health',
                'Storage link creation failed from the health dashboard.',
                null,
                null,
                ['manual_command' => 'php artisan storage:link'],
                'failed',
                $request->user(),
            );

            return back()->with('error', 'Storage link could not be created automatically. Run: php artisan storage:link');
        }

        if (! File::exists(public_path('storage'))) {
            return back()->with('error', 'Storage link command finished, but public/storage is still missing. Run: php artisan storage:link');
        }

        $logger->log(
            'storage_link_created',
            'system_health',
            'Storage link was created from the health dashboard.',
            null,
            null,
            ['path' => 'public/storage'],
            user: $request->user(),
        );

        return back()->with('success', 'Storage link created successfully.');
    }

    /**
     * @param array<string, mixed> $report
     */
    private function notifyCriticalIssues(array $report, AdminNotificationService $notifications): void
    {
        if (! Schema::hasTable('admin_notifications')) {
            return;
        }

        $dangerChecks = collect($report['checks'] ?? [])
            ->where('status', 'danger')
            ->take(5)
            ->values();

        if ($dangerChecks->isEmpty()) {
            return;
        }

        $recentExists = AdminNotification::query()
            ->where('title', 'System Health Critical Issues')
            ->where('module', 'system_health')
            ->where('created_at', '>=', now()->subHours(6))
            ->exists();

        if ($recentExists) {
            return;
        }

        $notifications->notifyAllAdmins(
            'System Health Critical Issues',
            'One or more system health checks require attention.',
            'danger',
            'system_health',
            route('admin.system-health.dashboard', [], false),
            [
                'overall_status' => $report['overall_status'] ?? 'danger',
                'danger_count' => count($dangerChecks),
                'checks' => $dangerChecks->pluck('name')->all(),
            ],
        );
    }
}
