<?php

namespace App\Services;

use App\Models\MaintenanceLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class MaintenanceToolService
{
    /** @var array<string, string> */
    private const ALLOWED_COMMANDS = [
        'cache:clear' => 'Clear Application Cache',
        'config:clear' => 'Clear Config Cache',
        'route:clear' => 'Clear Route Cache',
        'view:clear' => 'Clear View Cache',
        'optimize:clear' => 'Optimize Clear',
        'clear-compiled' => 'Clear Compiled Files',
        'storage:link' => 'Create Storage Link',
        'config:cache' => 'Rebuild Config Cache',
        'route:cache' => 'Rebuild Route Cache',
        'view:cache' => 'Rebuild View Cache',
    ];

    /** @var array<int, string> */
    private const FAILURE_NOTIFY_COMMANDS = [
        'storage:link',
        'route:cache',
        'config:cache',
        'view:cache',
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly AdminNotificationService $notifications,
    ) {
    }

    /** @return array<string, mixed> */
    public function clearApplicationCache(): array
    {
        return $this->runSafeCommand('cache:clear');
    }

    /** @return array<string, mixed> */
    public function clearConfigCache(): array
    {
        return $this->runSafeCommand('config:clear');
    }

    /** @return array<string, mixed> */
    public function clearRouteCache(): array
    {
        return $this->runSafeCommand('route:clear');
    }

    /** @return array<string, mixed> */
    public function clearViewCache(): array
    {
        return $this->runSafeCommand('view:clear');
    }

    /** @return array<string, mixed> */
    public function optimizeClear(): array
    {
        return $this->runSafeCommand('optimize:clear');
    }

    /** @return array<string, mixed> */
    public function clearCompiled(): array
    {
        return $this->runSafeCommand('clear-compiled');
    }

    /** @return array<string, mixed> */
    public function createStorageLink(): array
    {
        if (File::exists(public_path('storage'))) {
            $result = $this->successResult('storage:link', 'Storage link is already available.');
            $this->recordResult('storage_link_check', $result);

            return $result;
        }

        $result = $this->runSafeCommand('storage:link');
        if ($result['ok'] && ! File::exists(public_path('storage'))) {
            $result = [
                ...$result,
                'ok' => false,
                'status' => 'failed',
                'message' => 'Storage link command finished, but public/storage is still unavailable.',
            ];
            $this->recordResult('storage_link_verify_failed', $result);
            $this->notifyFailure($result);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function rebuildConfigCache(): array
    {
        return $this->runSafeCommand('config:cache');
    }

    /** @return array<string, mixed> */
    public function rebuildRouteCache(): array
    {
        return $this->runSafeCommand('route:cache');
    }

    /** @return array<string, mixed> */
    public function rebuildViewCache(): array
    {
        return $this->runSafeCommand('view:cache');
    }

    /** @return array<string, mixed> */
    public function checkStorageLink(): array
    {
        $status = $this->getStorageStatus();
        $message = $status['public_storage_exists']
            ? 'public/storage is available.'
            : 'public/storage is missing.';
        $result = [
            'ok' => $status['public_storage_exists'],
            'status' => $status['public_storage_exists'] ? 'success' : 'failed',
            'command' => null,
            'label' => 'Storage Link Check',
            'message' => $message,
            'output' => null,
        ];

        $this->recordResult('storage_link_check', $result);

        return $result;
    }

    /** @return array<string, mixed> */
    public function runSafeCommand(string $command): array
    {
        if (! array_key_exists($command, self::ALLOWED_COMMANDS)) {
            $result = [
                'ok' => false,
                'status' => 'failed',
                'command' => null,
                'label' => 'Blocked Command',
                'message' => 'This maintenance command is not allowed.',
                'output' => null,
            ];
            $this->recordResult('blocked_command', $result);
            $this->notifyFailure($result);

            return $result;
        }

        $label = self::ALLOWED_COMMANDS[$command];

        try {
            $exitCode = Artisan::call($command);
            $output = $this->safeOutput(Artisan::output());
            $ok = $exitCode === 0;
            $result = [
                'ok' => $ok,
                'status' => $ok ? 'success' : 'failed',
                'command' => $command,
                'label' => $label,
                'message' => $ok ? "{$label} completed successfully." : "{$label} could not be completed safely.",
                'output' => $output,
            ];
        } catch (Throwable $exception) {
            $result = [
                'ok' => false,
                'status' => 'failed',
                'command' => $command,
                'label' => $label,
                'message' => $this->friendlyFailureMessage($command, $exception),
                'output' => $this->safeOutput($exception->getMessage()),
            ];
        }

        $this->recordResult(Str::snake(str_replace(':', '_', $command)), $result);
        if (! $result['ok'] && in_array($command, self::FAILURE_NOTIFY_COMMANDS, true)) {
            $this->notifyFailure($result);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function getCacheStatus(): array
    {
        $compiledViews = count(File::glob(storage_path('framework/views/*.php')) ?: []);
        $bootstrapCache = base_path('bootstrap/cache');

        return [
            'config_cached' => app()->configurationIsCached(),
            'routes_cached' => app()->routesAreCached(),
            'compiled_views' => $compiledViews,
            'bootstrap_cache_writable' => File::isDirectory($bootstrapCache) && is_writable($bootstrapCache),
            'cache_driver' => (string) config('cache.default'),
            'queue_driver' => (string) config('queue.default'),
            'session_driver' => (string) config('session.driver'),
        ];
    }

    /** @return array<string, mixed> */
    public function getStorageStatus(): array
    {
        $publicStorage = public_path('storage');
        $storagePublic = storage_path('app/public');
        $storage = storage_path();
        $bootstrapCache = base_path('bootstrap/cache');

        return [
            'storage_writable' => File::isDirectory($storage) && is_writable($storage),
            'storage_app_public_exists' => File::isDirectory($storagePublic),
            'storage_app_public_writable' => File::isDirectory($storagePublic) && is_writable($storagePublic),
            'public_storage_exists' => File::exists($publicStorage) && File::isDirectory($publicStorage),
            'public_storage_is_link' => is_link($publicStorage),
            'bootstrap_cache_writable' => File::isDirectory($bootstrapCache) && is_writable($bootstrapCache),
        ];
    }

    /** @return array<string, mixed> */
    public function getBasicPerformanceInfo(): array
    {
        $installer = app(InstallerService::class);

        return [
            'app_env' => (string) config('app.env'),
            'debug_enabled' => (bool) config('app.debug'),
            'cache_driver' => (string) config('cache.default'),
            'queue_driver' => (string) config('queue.default'),
            'session_driver' => (string) config('session.driver'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'memory_limit' => (string) ini_get('memory_limit'),
            'max_execution_time' => (string) ini_get('max_execution_time'),
            'opcache_enabled' => function_exists('opcache_get_status') && (bool) (opcache_get_status(false)['opcache_enabled'] ?? false),
            'storage_writable' => is_writable(storage_path()),
            'bootstrap_cache_writable' => is_writable(base_path('bootstrap/cache')),
            'installer_locked' => $installer->isLocked(),
            'installed' => $installer->hasAdminUser(),
        ];
    }

    /** @return array<int, string> */
    public function allowedCommands(): array
    {
        return array_keys(self::ALLOWED_COMMANDS);
    }

    /** @return array<int, string> */
    public function blockedCommandExamples(): array
    {
        return [
            'migrate',
            'migrate:fresh',
            'db:wipe',
            'db:seed',
            'queue:restart',
            'schedule:run',
            'composer',
            'npm',
            'shell_exec',
            'custom command input',
        ];
    }

    public function latestLog(): ?MaintenanceLog
    {
        if (! Schema::hasTable('maintenance_logs')) {
            return null;
        }

        return MaintenanceLog::query()->with('executor:id,name')->latestFirst()->first();
    }

    /** @param array<string, mixed> $result */
    private function recordResult(string $action, array $result): void
    {
        $log = null;
        if (Schema::hasTable('maintenance_logs')) {
            $log = MaintenanceLog::create([
                'action' => $action,
                'command' => $result['command'] ?? null,
                'status' => $result['status'] ?? 'failed',
                'message' => $result['message'] ?? null,
                'output' => $result['output'] ?? null,
                'executed_by' => auth()->id(),
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ]);
        }

        $this->activityLogger->log(
            ($result['status'] ?? 'failed') === 'success' ? 'maintenance_action' : 'maintenance_action_failed',
            'maintenance_tools',
            $result['message'] ?? 'Maintenance action executed.',
            $log,
            null,
            [
                'action' => $action,
                'command' => $result['command'] ?? null,
                'status' => $result['status'] ?? 'failed',
            ],
            ($result['status'] ?? 'failed') === 'success' ? 'success' : 'failed',
        );
    }

    /** @param array<string, mixed> $result */
    private function notifyFailure(array $result): void
    {
        $this->notifications->notifyAllAdmins(
            'Maintenance Action Failed',
            $result['message'] ?? 'A maintenance action failed.',
            'danger',
            'maintenance_tools',
            route('admin.maintenance-tools.index', [], false),
            [
                'command' => $result['command'] ?? null,
                'label' => $result['label'] ?? null,
            ],
        );
    }

    /** @return array<string, mixed> */
    private function successResult(?string $command, string $message): array
    {
        return [
            'ok' => true,
            'status' => 'success',
            'command' => $command,
            'label' => $command && isset(self::ALLOWED_COMMANDS[$command]) ? self::ALLOWED_COMMANDS[$command] : 'Maintenance Action',
            'message' => $message,
            'output' => null,
        ];
    }

    private function friendlyFailureMessage(string $command, Throwable $exception): string
    {
        if ($command === 'route:cache') {
            return 'Route cache could not be rebuilt. This usually means one or more routes use closures or dynamic definitions.';
        }

        if ($command === 'config:cache') {
            return 'Config cache could not be rebuilt safely. Clear config cache and verify configuration files.';
        }

        if ($command === 'storage:link') {
            return 'Storage link could not be created automatically. Verify filesystem permissions and create the link manually if needed.';
        }

        return 'Maintenance command failed safely: '.$this->safeOutput($exception->getMessage());
    }

    private function safeOutput(?string $output): ?string
    {
        $output = trim((string) $output);
        if ($output === '') {
            return null;
        }

        $replacements = [
            base_path() => '[base_path]',
            storage_path() => '[storage_path]',
            public_path() => '[public_path]',
            app_path() => '[app_path]',
        ];
        $output = str_replace(array_keys($replacements), array_values($replacements), $output);
        $output = preg_replace_callback(
            '/((?:password|passwd|secret|token|api[_-]?key|app[_-]?key|authorization|db_password|smtp_password)\s*[=:]\s*)[^\s,;]+/i',
            static fn (array $matches): string => $matches[1].'[REDACTED]',
            $output,
        ) ?: $output;

        return Str::limit(strip_tags($output), 4000, '');
    }
}
