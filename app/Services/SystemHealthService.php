<?php

namespace App\Services;

use App\Models\BackupRecord;
use App\Models\EmailAutomationSetting;
use App\Models\MailSetting;
use App\Models\RestoreLog;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Support\MediaLibraryStorage;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SystemHealthService
{
    /** @var array<string, string> */
    private const CATEGORY_LABELS = [
        'server' => 'Server / PHP',
        'application' => 'Application',
        'database' => 'Database',
        'storage' => 'Storage / Files',
        'mail' => 'Mail / SMTP',
        'seo' => 'SEO / Public URLs',
        'api' => 'Public API',
        'tenant' => 'Tenant System',
        'backup_restore' => 'Backup / Restore',
        'security' => 'Security',
        'modules' => 'Module Readiness',
    ];

    /**
     * @return array<string, mixed>
     */
    public function runAllChecks(): array
    {
        $groups = [
            'server' => $this->checkServerRequirements(),
            'application' => $this->checkApplicationConfig(),
            'database' => $this->checkDatabase(),
            'storage' => $this->checkStorage(),
            'mail' => $this->checkMail(),
            'seo' => $this->checkSeoRoutes(),
            'api' => $this->checkApiRoutes(),
            'tenant' => $this->checkTenantSystem(),
            'backup_restore' => $this->checkBackupRestore(),
            'security' => $this->checkSecurity(),
            'modules' => $this->checkModules(),
        ];

        $checks = collect($groups)->flatten(1)->values();
        $summary = [
            'success' => $checks->where('status', 'success')->count(),
            'warning' => $checks->where('status', 'warning')->count(),
            'danger' => $checks->where('status', 'danger')->count(),
            'skipped' => $checks->where('status', 'skipped')->count(),
        ];
        $scoredTotal = max(1, $summary['success'] + $summary['warning'] + $summary['danger']);
        $score = (int) round((($summary['success'] + ($summary['warning'] * 0.5)) / $scoredTotal) * 100);

        return $this->maskSensitiveData([
            'generated_at' => now()->toIso8601String(),
            'overall_status' => $this->getOverallStatus($checks->all()),
            'score' => max(0, min(100, $score)),
            'summary' => $summary,
            'categories' => collect($groups)->map(fn (array $items, string $key) => [
                'key' => $key,
                'label' => self::CATEGORY_LABELS[$key] ?? Str::headline($key),
                'checks' => $items,
            ])->all(),
            'checks' => $checks->all(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkServerRequirements(): array
    {
        $checks = [];
        $phpVersion = PHP_VERSION;
        $checks[] = $this->check(
            'server',
            'PHP Version',
            PHP_VERSION_ID >= 80200 ? 'success' : 'danger',
            "PHP {$phpVersion} detected. Laravel 12 requires PHP 8.2 or newer.",
            PHP_VERSION_ID >= 80200 ? null : 'Upgrade PHP to 8.2 or newer before deploying.'
        );

        $checks[] = $this->check('server', 'Laravel Version', 'success', 'Laravel '.app()->version().' is running.');

        foreach (['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'json', 'mbstring', 'openssl', 'pcre', 'pdo', 'tokenizer', 'xml', 'zip'] as $extension) {
            $loaded = extension_loaded($extension);
            $checks[] = $this->check(
                'server',
                'PHP Extension: '.strtoupper($extension),
                $loaded ? 'success' : 'danger',
                $loaded ? "{$extension} extension is enabled." : "{$extension} extension is missing.",
                $loaded ? null : "Enable the {$extension} PHP extension on the server."
            );
        }

        $hasImageDriver = extension_loaded('gd') || extension_loaded('imagick');
        $checks[] = $this->check(
            'server',
            'Image Processing Extension',
            $hasImageDriver ? 'success' : 'warning',
            $hasImageDriver ? 'GD or Imagick is available for media uploads.' : 'Neither GD nor Imagick is enabled.',
            $hasImageDriver ? null : 'Enable GD or Imagick if image resizing or validation is required.'
        );

        $uploadBytes = $this->parseIniBytes((string) ini_get('upload_max_filesize'));
        $postBytes = $this->parseIniBytes((string) ini_get('post_max_size'));
        $effectiveUpload = min($uploadBytes ?: PHP_INT_MAX, $postBytes ?: PHP_INT_MAX);
        $checks[] = $this->check(
            'server',
            'Upload Limit',
            $effectiveUpload >= 10 * 1024 * 1024 ? 'success' : 'warning',
            'Effective upload limit is '.$this->formatBytes($effectiveUpload).'.',
            $effectiveUpload >= 10 * 1024 * 1024 ? null : 'Raise upload_max_filesize and post_max_size for larger media or imports.'
        );

        $memoryBytes = $this->parseIniBytes((string) ini_get('memory_limit'));
        $checks[] = $this->check(
            'server',
            'Memory Limit',
            $memoryBytes === -1 || $memoryBytes >= 128 * 1024 * 1024 ? 'success' : 'warning',
            $memoryBytes === -1 ? 'Memory limit is unlimited.' : 'Memory limit is '.$this->formatBytes($memoryBytes).'.',
            $memoryBytes === -1 || $memoryBytes >= 128 * 1024 * 1024 ? null : 'Use at least 128 MB memory for backups, imports, and media handling.'
        );

        $executionTime = (int) ini_get('max_execution_time');
        $checks[] = $this->check(
            'server',
            'Execution Time',
            $executionTime === 0 || $executionTime >= 30 ? 'success' : 'warning',
            $executionTime === 0 ? 'Execution time is unlimited.' : "Maximum execution time is {$executionTime} seconds.",
            $executionTime === 0 || $executionTime >= 30 ? null : 'Use at least 30 seconds for admin maintenance actions.'
        );

        return $checks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkApplicationConfig(): array
    {
        $checks = [];
        $env = (string) config('app.env');
        $debug = (bool) config('app.debug');
        $appUrl = (string) config('app.url');
        $appKey = (string) config('app.key');
        $timezone = (string) config('app.timezone');

        $checks[] = $this->check('application', 'APP_NAME', filled(config('app.name')) ? 'success' : 'warning', filled(config('app.name')) ? 'Application name is set.' : 'Application name is empty.', 'Set APP_NAME in .env.');
        $checks[] = $this->check('application', 'APP_ENV', filled($env) ? 'success' : 'danger', filled($env) ? "Environment is {$env}." : 'Application environment is not set.', 'Set APP_ENV to local, staging, or production.');
        $checks[] = $this->check(
            'application',
            'APP_DEBUG',
            $env === 'production' && $debug ? 'danger' : ($debug ? 'warning' : 'success'),
            $debug ? 'Debug mode is enabled.' : 'Debug mode is disabled.',
            $env === 'production' && $debug ? 'Set APP_DEBUG=false before production deployment.' : ($debug ? 'Disable debug mode outside local development.' : null)
        );
        $checks[] = $this->check('application', 'APP_URL', filter_var($appUrl, FILTER_VALIDATE_URL) ? 'success' : 'warning', filter_var($appUrl, FILTER_VALIDATE_URL) ? "APP_URL is {$appUrl}." : 'APP_URL is missing or invalid.', 'Set APP_URL to the public site URL.');
        $checks[] = $this->check('application', 'APP_KEY', filled($appKey) ? 'success' : 'danger', filled($appKey) ? 'Application key is configured.' : 'Application key is missing.', 'Run php artisan key:generate before use.');
        $checks[] = $this->check('application', 'Timezone', filled($timezone) ? 'success' : 'warning', filled($timezone) ? "Timezone is {$timezone}." : 'Timezone is not set.', 'Set APP_TIMEZONE or config/app.php timezone.');

        $installerExists = $this->installerExists();
        $installLocked = $this->installerLocked();
        $checks[] = $this->check(
            'application',
            'Installer Lock',
            $installerExists ? ($installLocked ? 'success' : ($env === 'production' ? 'danger' : 'warning')) : 'skipped',
            $installerExists ? ($installLocked ? 'Installer lock file is present.' : 'Installer appears to be available without a lock file.') : 'No installer module was detected in this project.',
            $installerExists && ! $installLocked ? 'Complete installation and create an install.lock file before production.' : null
        );

        $checks[] = $this->cacheStatusCheck('application', 'Config Cache', app()->configurationIsCached(), $env);
        $checks[] = $this->cacheStatusCheck('application', 'Route Cache', app()->routesAreCached(), $env);
        $compiledViews = count(File::glob(storage_path('framework/views/*.php')) ?: []);
        $checks[] = $this->check(
            'application',
            'View Cache',
            $compiledViews > 0 ? 'success' : ($env === 'production' ? 'warning' : 'skipped'),
            $compiledViews > 0 ? "Compiled views found ({$compiledViews})." : 'No compiled views detected.',
            $env === 'production' && $compiledViews === 0 ? 'Run php artisan view:cache during deployment if desired.' : null
        );

        $queue = (string) config('queue.default');
        $queueStatus = $queue === 'sync' ? 'skipped' : ($queue === 'database' && ! $this->safeTableExists('jobs') ? 'warning' : 'success');
        $checks[] = $this->check(
            'application',
            'Queue Driver',
            $queueStatus,
            $queue === 'sync' ? 'Synchronous queue driver is selected.' : "Queue driver is {$queue}. Worker process status is not detectable from this dashboard.",
            $queueStatus === 'warning' ? 'Run queue table migrations or choose a valid queue backend.' : null
        );

        return $checks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkDatabase(): array
    {
        $checks = [];
        $connected = false;

        try {
            DB::connection()->getPdo();
            $connected = true;
            $checks[] = $this->check('database', 'Database Connection', 'success', 'Database connection is working.');
        } catch (Throwable) {
            $checks[] = $this->check('database', 'Database Connection', 'danger', 'Database connection failed.', 'Verify DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, and DB_PASSWORD.');
        }

        $tableChecks = [
            ['users', 'Users Table', true],
            ['migrations', 'Migrations Table', true],
            ['roles', 'Roles Table', class_exists(Role::class)],
            ['permissions', 'Permissions Table', class_exists(Role::class)],
            ['website_settings', 'Website Settings Table', class_exists(WebsiteSetting::class)],
            ['tenants', 'Tenants Table', class_exists(Tenant::class)],
            ['media_files', 'Media Files Table', class_exists(MediaLibraryStorage::class)],
            ['backup_records', 'Backup Records Table', class_exists(BackupRecord::class)],
            ['restore_logs', 'Restore Logs Table', class_exists(RestoreLog::class)],
        ];

        foreach ($tableChecks as [$table, $name, $expected]) {
            if (! $expected) {
                $checks[] = $this->check('database', $name, 'skipped', "{$name} is not part of this build.");
                continue;
            }

            $exists = $this->safeTableExists($table);
            $checks[] = $this->check(
                'database',
                $name,
                $exists ? 'success' : ($connected ? 'danger' : 'skipped'),
                $exists ? "{$table} table exists." : "{$table} table was not found.",
                $exists ? null : 'Run pending migrations before production use.'
            );
        }

        if ($this->safeTableExists('users')) {
            $checks[] = $this->safeQueryCheck('database', 'Super Admin User', function () {
                $exists = User::query()->oldest('id')->limit(100)->get()->contains(fn (User $user) => $user->isSuperAdmin());

                return $this->check(
                    'database',
                    'Super Admin User',
                    $exists ? 'success' : 'danger',
                    $exists ? 'At least one super admin user exists.' : 'No super admin user was found.',
                    $exists ? null : 'Create or assign a super admin account before handoff.'
                );
            });
        }

        if ($this->safeTableExists('tenants')) {
            $checks[] = $this->safeQueryCheck('database', 'Default Tenant', function () {
                $exists = Tenant::query()->where('slug', 'default')->exists();

                return $this->check(
                    'database',
                    'Default Tenant',
                    $exists ? 'success' : 'warning',
                    $exists ? 'Default tenant exists.' : 'Default tenant was not found.',
                    $exists ? null : 'Create a default tenant or verify the tenant seeder/migration ran.'
                );
            });
        }

        if ($this->safeTableExists('website_settings')) {
            $checks[] = $this->safeQueryCheck('database', 'Required Settings', function () {
                $exists = WebsiteSetting::query()->exists();

                return $this->check(
                    'database',
                    'Required Settings',
                    $exists ? 'success' : 'warning',
                    $exists ? 'Website settings record exists.' : 'Website settings record is missing.',
                    $exists ? null : 'Open Website Settings once or run the default settings seeder.'
                );
            });
        }

        return array_values($checks);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkStorage(): array
    {
        $checks = [];
        foreach ([
            [storage_path(), 'storage'],
            [storage_path('app'), 'storage/app'],
            [storage_path('framework'), 'storage/framework'],
            [storage_path('logs'), 'storage/logs'],
            [base_path('bootstrap/cache'), 'bootstrap/cache'],
        ] as [$path, $label]) {
            $checks[] = $this->pathWritableCheck('storage', $label, $path);
        }

        $publicStorage = public_path('storage');
        $publicStorageReady = File::exists($publicStorage) && File::isDirectory($publicStorage);
        $checks[] = $this->check(
            'storage',
            'Public Storage Link',
            $publicStorageReady ? 'success' : 'warning',
            $publicStorageReady ? 'public/storage is available.' : 'public/storage is missing.',
            $publicStorageReady ? null : 'Use the Create storage link quick action or run php artisan storage:link.',
            $publicStorageReady ? null : 'storage_link'
        );

        $checks[] = $this->pathWritableCheck('storage', 'Media Upload Path', public_path('storage/'.MediaLibraryStorage::DIRECTORY), missingStatus: $publicStorageReady ? 'warning' : 'danger');
        $checks[] = $this->pathWritableCheck('storage', 'Backup Folder', Storage::disk(BackupService::DISK)->path(BackupService::DIRECTORY), missingStatus: 'warning');
        $checks[] = $this->pathWritableCheck('storage', 'Import / Restore Folder', Storage::disk('local')->path('imports'), missingStatus: 'warning');

        $logFile = storage_path('logs/laravel.log');
        $logWritable = File::exists($logFile) ? is_writable($logFile) : is_writable(storage_path('logs'));
        $checks[] = $this->check(
            'storage',
            'Laravel Log File',
            $logWritable ? 'success' : 'warning',
            File::exists($logFile) ? ($logWritable ? 'laravel.log is writable.' : 'laravel.log is not writable.') : 'laravel.log does not exist yet.',
            $logWritable ? null : 'Ensure storage/logs is writable by the web server.'
        );

        return $checks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkMail(): array
    {
        if (! $this->safeTableExists('mail_settings')) {
            return [$this->check('mail', 'Mail Settings Module', 'skipped', 'mail_settings table is not available.')];
        }

        $setting = MailSetting::firstSetting();
        $checks = [];
        $checks[] = $this->check('mail', 'Mail Settings Record', $setting ? 'success' : 'warning', $setting ? 'Mail settings record exists.' : 'Mail settings record is missing.', $setting ? null : 'Open SMTP / Mail Settings and save configuration.');

        if (! $setting) {
            return $checks;
        }

        $checks[] = $this->check('mail', 'Mail Settings Status', $setting->status ? 'success' : 'warning', $setting->status ? 'Mail settings are active.' : 'Mail settings are inactive.', $setting->status ? null : 'Enable mail settings before enabling mail automation.');
        $checks[] = $this->check('mail', 'From Email', filled($setting->from_address) ? 'success' : 'warning', filled($setting->from_address) ? 'From email is configured.' : 'From email is missing.', filled($setting->from_address) ? null : 'Set a valid from address.');
        $checks[] = $this->check(
            'mail',
            'SMTP Host',
            $setting->mailer !== 'smtp' || filled($setting->host) ? 'success' : 'warning',
            $setting->mailer !== 'smtp' ? 'SMTP host is not required for '.$setting->mailer.' mailer.' : (filled($setting->host) ? 'SMTP host is configured.' : 'SMTP host is missing.'),
            $setting->mailer === 'smtp' && blank($setting->host) ? 'Set SMTP host before sending production email.' : null
        );
        $checks[] = $this->check('mail', 'Test Mail Route', $this->safeRouteExists('admin.mail-settings.test') ? 'success' : 'skipped', $this->safeRouteExists('admin.mail-settings.test') ? 'Test mail route is available.' : 'Test mail route is not registered.');

        if ($this->safeTableExists('email_automation_settings')) {
            $automation = EmailAutomationSetting::firstSetting();
            $automationEnabled = (bool) ($automation?->status);
            $checks[] = $this->check(
                'mail',
                'Mail Automation',
                $automationEnabled && ! $setting->status ? 'warning' : ($automation ? 'success' : 'skipped'),
                $automation ? ($automationEnabled ? 'Mail automation is enabled.' : 'Mail automation is disabled.') : 'Mail automation settings are not configured yet.',
                $automationEnabled && ! $setting->status ? 'Activate mail settings or disable automation.' : null
            );
        }

        return $checks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkSeoRoutes(): array
    {
        $checks = [
            $this->check('seo', 'Sitemap Route', $this->safeRouteExists('seo.sitemap') ? 'success' : 'warning', $this->safeRouteExists('seo.sitemap') ? '/sitemap.xml route is registered.' : '/sitemap.xml route is missing.', 'Register a sitemap route before production SEO handoff.'),
            $this->check('seo', 'Robots Route', $this->safeRouteExists('seo.robots') ? 'success' : 'warning', $this->safeRouteExists('seo.robots') ? '/robots.txt route is registered.' : '/robots.txt route is missing.', 'Register a robots.txt route before production SEO handoff.'),
            $this->safeCheckUrl('/'),
        ];

        if ($this->safeTableExists('website_settings')) {
            $settings = WebsiteSetting::query()->first();
            $hasSeo = filled($settings?->meta_title) || filled($settings?->meta_description);
            $checks[] = $this->check('seo', 'Website SEO Settings', $hasSeo ? 'success' : 'warning', $hasSeo ? 'Website SEO fields contain values.' : 'Website SEO title/description are empty.', $hasSeo ? null : 'Fill meta title and description in Website Settings.');
        }

        $requestHost = request()?->getHost();
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($requestHost && $appHost) {
            $matches = strtolower($requestHost) === strtolower($appHost) || in_array($requestHost, ['localhost', '127.0.0.1'], true);
            $checks[] = $this->check('seo', 'APP_URL Domain Match', $matches ? 'success' : 'warning', $matches ? 'APP_URL matches the current request host.' : 'APP_URL host differs from the current request host.', $matches ? null : 'Update APP_URL to match the public domain.');
        }

        return $checks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkApiRoutes(): array
    {
        $routes = [
            ['/api/website-settings', 'frontend.website-settings.show'],
            ['/api/theme-settings', 'frontend.theme-settings.show'],
            ['/api/menus/header', 'frontend.menus.header'],
            ['/api/footer', 'frontend.footer.show'],
            ['/api/homepage-sections', 'frontend.homepage-sections.index'],
            ['/api/maintenance-status', 'frontend.maintenance-status.show'],
            ['/api/seo', 'seo.show'],
        ];

        return collect($routes)->map(function (array $route) {
            [$path, $name] = $route;
            $exists = $this->safeRouteExists($name) || $this->routePathIsRegistered('GET', $path);

            return $this->check(
                'api',
                $path,
                $exists ? 'success' : 'skipped',
                $exists ? "{$path} route is registered." : "{$path} route was not found.",
                $exists ? null : 'Optional API route is not present in this build.'
            );
        })->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkTenantSystem(): array
    {
        if (! $this->safeTableExists('tenants')) {
            return [$this->check('tenant', 'Tenant System', 'skipped', 'Tenant table is not available.')];
        }

        $active = Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->count();
        $suspended = Tenant::query()->where('status', Tenant::STATUS_SUSPENDED)->count();
        $expired = Tenant::query()
            ->where('is_demo', true)
            ->whereNotNull('demo_expires_at')
            ->where('demo_expires_at', '<', now())
            ->count();
        $current = app(TenantManager::class)->selectedTenant();
        $missingTenantColumns = collect([
            'website_settings', 'theme_settings', 'homepage_sections', 'hero_sliders', 'menus',
            'menu_items', 'pages', 'page_blocks', 'services', 'media_files', 'leads',
            'newsletter_subscribers',
        ])->filter(fn (string $table) => $this->safeTableExists($table) && ! Schema::hasColumn($table, 'tenant_id'))->values();

        return [
            $this->check('tenant', 'Default Tenant', Tenant::query()->where('slug', 'default')->exists() ? 'success' : 'warning', Tenant::query()->where('slug', 'default')->exists() ? 'Default tenant exists.' : 'Default tenant is missing.', 'Verify the tenant migration/seeder ran.'),
            $this->check('tenant', 'Active Tenants', $active > 0 ? 'success' : 'warning', "{$active} active tenant(s) found.", $active > 0 ? null : 'Create or activate at least one tenant for demos.'),
            $this->check('tenant', 'Suspended / Expired Tenants', ($suspended + $expired) > 0 ? 'warning' : 'success', "{$suspended} suspended and {$expired} expired demo tenant(s).", ($suspended + $expired) > 0 ? 'Review suspended or expired client demos before handoff.' : null),
            $this->check('tenant', 'Current Admin Tenant', $current ? 'success' : 'warning', $current ? "Current tenant is {$current->name}." : 'No current tenant could be resolved.', $current ? null : 'Select or create a default tenant.'),
            $this->check('tenant', 'Tenant Public URL', $current ? 'success' : 'skipped', $current ? 'Tenant public URL can be generated.' : 'No tenant available for URL generation.', null),
            $this->check('tenant', 'Tenant Data Separation', $missingTenantColumns->isEmpty() ? 'success' : 'warning', $missingTenantColumns->isEmpty() ? 'Important content tables include tenant_id columns.' : 'Missing tenant_id on: '.$missingTenantColumns->implode(', ').'.', $missingTenantColumns->isEmpty() ? null : 'Review tenant-aware migration coverage before multi-tenant demos.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkBackupRestore(): array
    {
        $checks = [];

        if ($this->safeTableExists('backup_records')) {
            $latest = BackupRecord::query()->latest('created_at')->first();
            $recent = BackupRecord::query()->where('status', 'completed')->where('created_at', '>=', now()->subDays(7))->exists();
            $failedCount = BackupRecord::query()->where('status', 'failed')->count();
            $checks[] = $this->pathWritableCheck('backup_restore', 'Backup Folder', Storage::disk('local')->path('backups'), missingStatus: 'warning');
            $checks[] = $this->check('backup_restore', 'Recent Backup', $recent ? 'success' : 'warning', $recent ? 'A completed backup exists from the last 7 days.' : 'No completed backup from the last 7 days.', 'Generate a fresh backup before deployment or client demo.');
            $checks[] = $this->check('backup_restore', 'Last Backup Status', ! $latest ? 'skipped' : ($latest->status === 'completed' ? 'success' : ($latest->status === 'failed' ? 'danger' : 'warning')), $latest ? 'Last backup status is '.$latest->status.'.' : 'No backup records exist yet.', $latest && $latest->status !== 'completed' ? 'Review the backup record before deployment.' : null);
            $checks[] = $this->check('backup_restore', 'Failed Backup Count', $failedCount > 0 ? 'warning' : 'success', "{$failedCount} failed backup record(s).", $failedCount > 0 ? 'Review and clear failed backup issues.' : null);
        } else {
            $checks[] = $this->check('backup_restore', 'Backup System', 'skipped', 'backup_records table is not available.');
        }

        if ($this->safeTableExists('restore_logs')) {
            $latestRestore = RestoreLog::query()->latest('created_at')->first();
            $failedRestoreCount = RestoreLog::query()->where('status', RestoreLog::STATUS_FAILED)->count();
            $checks[] = $this->check('backup_restore', 'Restore Logs Table', 'success', 'Restore logs table exists.');
            $checks[] = $this->check('backup_restore', 'Last Restore Status', ! $latestRestore ? 'skipped' : ($latestRestore->status === RestoreLog::STATUS_COMPLETED ? 'success' : ($latestRestore->status === RestoreLog::STATUS_FAILED ? 'danger' : 'warning')), $latestRestore ? 'Last restore status is '.$latestRestore->status.'.' : 'No restore activity has been logged yet.', $latestRestore && $latestRestore->status === RestoreLog::STATUS_FAILED ? 'Review the restore log before handoff.' : null);
            $checks[] = $this->check('backup_restore', 'Failed Restore Count', $failedRestoreCount > 0 ? 'warning' : 'success', "{$failedRestoreCount} failed restore record(s).", $failedRestoreCount > 0 ? 'Review failed restore attempts.' : null);
            $checks[] = $this->pathWritableCheck('backup_restore', 'Restore Upload Folder', Storage::disk('local')->path('imports'), missingStatus: 'warning');
        } else {
            $checks[] = $this->check('backup_restore', 'Import / Restore System', 'skipped', 'restore_logs table is not available.');
        }

        return $checks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkSecurity(): array
    {
        $env = (string) config('app.env');
        $debug = (bool) config('app.debug');
        $adminRoute = Route::getRoutes()->getByName('admin.dashboard');
        $adminMiddleware = $adminRoute ? $adminRoute->gatherMiddleware() : [];
        $adminProtected = in_array('auth', $adminMiddleware, true);
        $publicSensitiveRoutes = collect(Route::getRoutes())->filter(function ($route) {
            $uri = $route->uri();

            return ! str_starts_with($uri, 'admin/')
                && preg_match('#(?:backup|restore)#i', $uri)
                && ! str_starts_with($uri, 'api/');
        });

        return [
            $this->check('security', 'Production Debug Mode', $env === 'production' && $debug ? 'danger' : 'success', $env === 'production' && $debug ? 'APP_DEBUG is true in production.' : 'Debug mode is acceptable for the current environment.', $env === 'production' && $debug ? 'Set APP_DEBUG=false.' : null),
            $this->check('security', 'Installer Locked', $this->installerExists() ? ($this->installerLocked() ? 'success' : ($env === 'production' ? 'danger' : 'warning')) : 'skipped', $this->installerExists() ? ($this->installerLocked() ? 'Installer lock is present.' : 'Installer lock is missing.') : 'No installer routes or files detected.', $this->installerExists() && ! $this->installerLocked() ? 'Lock the installer after deployment.' : null),
            $this->check('security', 'Admin Route Protection', $adminProtected ? 'success' : 'danger', $adminProtected ? 'Admin dashboard route uses auth middleware.' : 'Admin dashboard route does not appear to use auth middleware.', $adminProtected ? null : 'Protect admin routes with auth middleware.'),
            $this->check('security', 'Public Backup / Restore Routes', $publicSensitiveRoutes->isEmpty() ? 'success' : 'danger', $publicSensitiveRoutes->isEmpty() ? 'No public backup or restore routes were detected.' : 'Public backup/restore route candidates exist.', $publicSensitiveRoutes->isEmpty() ? null : 'Move backup and restore routes behind admin auth.'),
            $this->check('security', 'Public Backup Files', File::exists(public_path('backups')) ? 'danger' : 'success', File::exists(public_path('backups')) ? 'A public backups directory exists.' : 'No public backups directory detected.', File::exists(public_path('backups')) ? 'Store backups under private storage only.' : null),
            $this->check('security', 'Public .env Exposure', File::exists(public_path('.env')) ? 'danger' : 'success', File::exists(public_path('.env')) ? 'A .env file exists under public directory.' : 'No .env file exists under public directory.', File::exists(public_path('.env')) ? 'Remove public/.env immediately.' : null),
            $this->check('security', 'Sensitive Report Data', 'success', 'Health report masks sensitive keys and avoids raw credentials.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkModules(): array
    {
        $modules = [
            ['Website Settings', ['website_settings'], ['admin.website.settings.edit']],
            ['Theme Settings', ['theme_settings'], ['admin.website.theme-settings.edit']],
            ['Menu Builder', ['menus', 'menu_items'], ['admin.menus.index']],
            ['Footer Builder', ['footer_settings', 'footer_sections', 'footer_links', 'footer_social_links'], ['admin.website.footer.settings.edit']],
            ['Homepage Sections', ['homepage_sections'], ['admin.website.homepage-sections.index']],
            ['Hero Sliders', ['hero_sliders'], ['admin.hero-sliders.index']],
            ['Media Library', ['media_files'], ['admin.website.media-library.index']],
            ['SEO Tools', ['seo_pages', 'seo_settings', 'schema_markups'], ['admin.website.seo.pages.index']],
            ['Leads', ['leads', 'lead_notes'], ['admin.leads.index']],
            ['Newsletter', ['newsletter_subscribers'], ['admin.newsletter-subscribers.index']],
            ['Backups', ['backup_records'], ['admin.backups.index']],
            ['Restore', ['restore_logs'], ['admin.restore.index']],
            ['Tenants', ['tenants', 'tenant_settings'], ['admin.tenants.index']],
            ['Analytics', ['visitor_sessions', 'page_views'], ['admin.analytics.dashboard']],
            ['Subscriptions', ['subscription_plans', 'tenant_subscriptions', 'tenant_payments', 'tenant_invoices'], ['admin.subscriptions.dashboard']],
            ['Email Templates', ['email_templates'], ['admin.email-templates.index']],
            ['Mail Settings', ['mail_settings'], ['admin.mail-settings.edit']],
            ['Notifications', ['admin_notifications'], ['admin.notifications.index']],
            ['Activity Logs', ['activity_logs'], ['admin.activity-logs.index']],
            ['Roles / Permissions', ['roles', 'permissions', 'role_user', 'permission_role'], ['admin.roles.index', 'admin.permissions.index']],
        ];

        return collect($modules)->map(function (array $module) {
            [$label, $tables, $routes] = $module;
            $existingTables = collect($tables)->filter(fn (string $table) => $this->safeTableExists($table));
            $existingRoutes = collect($routes)->filter(fn (string $route) => $this->safeRouteExists($route));
            $expected = $existingTables->isNotEmpty() || $existingRoutes->isNotEmpty();
            $ready = $existingTables->count() === count($tables) && $existingRoutes->isNotEmpty();

            return $this->check(
                'modules',
                $label,
                ! $expected ? 'skipped' : ($ready ? 'success' : 'warning'),
                ! $expected ? "{$label} is not detected in this build." : ($ready ? "{$label} tables and admin route are available." : "{$label} is partially available."),
                $expected && ! $ready ? 'Verify migrations and routes for this module.' : null
            );
        })->all();
    }

    /**
     * @param array<int, array<string, mixed>> $checks
     */
    public function getOverallStatus(array $checks): string
    {
        $statuses = collect($checks)->pluck('status');

        if ($statuses->contains('danger')) {
            return 'danger';
        }

        if ($statuses->contains('warning')) {
            return 'warning';
        }

        return 'success';
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes < 0) {
            return 'Unlimited';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = max(0, $bytes);
        $index = 0;
        while ($size >= 1024 && $index < count($units) - 1) {
            $size /= 1024;
            $index++;
        }

        return number_format($size, $index === 0 ? 0 : 2).' '.$units[$index];
    }

    public function safeRouteExists(string $name): bool
    {
        try {
            return Route::has($name);
        } catch (Throwable) {
            return false;
        }
    }

    public function safeTableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function safeCheckUrl(string $path): array
    {
        $exists = $this->routePathIsRegistered('GET', $path);

        return $this->check(
            'seo',
            $path === '/' ? 'Public Frontend Route' : $path,
            $exists ? 'success' : 'skipped',
            $exists ? "{$path} can be matched by the router." : "{$path} could not be matched by the router.",
            $exists ? null : 'Verify frontend fallback or public route registration.'
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function maskSensitiveData(array $data): array
    {
        $masked = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            if ($this->sensitiveKey($key)) {
                $masked[$key] = '[REDACTED]';
                continue;
            }

            $masked[$key] = is_array($value) ? $this->maskSensitiveData($value) : $value;
        }

        return $masked;
    }

    /**
     * @return array<string, mixed>
     */
    private function check(string $category, string $name, string $status, string $message, ?string $suggestion = null, ?string $fixAction = null): array
    {
        return [
            'category' => $category,
            'name' => $name,
            'status' => in_array($status, ['success', 'warning', 'danger', 'skipped'], true) ? $status : 'warning',
            'message' => $message,
            'suggestion' => $suggestion,
            'fix_action' => $fixAction,
        ];
    }

    private function pathWritableCheck(string $category, string $name, string $path, string $missingStatus = 'danger'): array
    {
        $exists = File::isDirectory($path);
        $writable = $exists && is_writable($path);

        return $this->check(
            $category,
            $name,
            $writable ? 'success' : ($exists ? 'danger' : $missingStatus),
            $writable ? "{$name} is writable." : ($exists ? "{$name} is not writable." : "{$name} does not exist."),
            $writable ? null : "Create {$name} if missing and ensure it is writable by the web server."
        );
    }

    private function cacheStatusCheck(string $category, string $name, bool $cached, string $env): array
    {
        return $this->check(
            $category,
            $name,
            $cached ? 'success' : ($env === 'production' ? 'warning' : 'skipped'),
            $cached ? "{$name} is enabled." : "{$name} is not enabled.",
            $env === 'production' && ! $cached ? 'Use Laravel cache commands during deployment when configuration is stable.' : null
        );
    }

    private function parseIniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return $value === '-1' ? -1 : 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return (int) match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function routePathIsRegistered(string $method, string $path): bool
    {
        try {
            Route::getRoutes()->match(HttpRequest::create($path, $method));

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function installerExists(): bool
    {
        return $this->safeRouteExists('installer.welcome')
            || $this->routeUriExists('install')
            || class_exists(\App\Http\Controllers\InstallerController::class)
            || File::exists(app_path('Services/InstallerService.php'))
            || $this->installerLocked();
    }

    private function installerLocked(): bool
    {
        return File::exists(storage_path('app/install.lock'))
            || File::exists(storage_path('app/private/install.lock'))
            || File::exists(base_path('bootstrap/cache/install.lock'));
    }

    private function routeUriExists(string $uri): bool
    {
        $uri = trim($uri, '/');

        try {
            foreach (Route::getRoutes() as $route) {
                $routeUri = trim($route->uri(), '/');
                if ($routeUri === $uri || str_starts_with($routeUri, $uri.'/')) {
                    return true;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    private function sensitiveKey(string $key): bool
    {
        return (bool) preg_match('/(?:password|passwd|secret|token|api_?key|app_?key|credential|authorization|db_password|smtp_password)/i', $key);
    }

    /**
     * @param callable(): array<string, mixed> $callback
     * @return array<string, mixed>
     */
    private function safeQueryCheck(string $category, string $name, callable $callback): array
    {
        try {
            return $callback();
        } catch (Throwable) {
            return $this->check($category, $name, 'warning', "{$name} could not be checked safely.", 'Verify database migrations and table integrity.');
        }
    }
}
