<?php

namespace App\Services;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class InstallerService
{
    /** @return array<string, mixed> */
    public function report(): array
    {
        $sections = [
            'server' => $this->serverRequirements(),
            'extensions' => $this->phpExtensions(),
            'permissions' => $this->folderPermissions(),
            'environment' => $this->environmentGuide(),
            'database' => $this->databaseStatus(),
            'storage' => $this->storageLinkStatus(),
            'admin' => $this->adminStatus(),
            'lock' => $this->lockStatus(),
        ];

        return [
            'locked' => $this->isLocked(),
            'installed' => $this->hasAdminUser(),
            'can_install' => $this->canInstall(),
            'blocked_reason' => $this->blockedReason(),
            'required_ready' => $this->requiredChecksPass($sections),
            'sections' => $sections,
            'lock_path' => $this->displayPath($this->primaryLockPath()),
        ];
    }

    public function canInstall(): bool
    {
        if (! config('installer.enabled', false)) {
            return false;
        }

        try {
            return ! $this->isLocked()
                && ! $this->hasAdminUser()
                && $this->requiredChecksPass([
                    $this->serverRequirements(), $this->phpExtensions(), $this->folderPermissions(),
                    $this->environmentGuide(), $this->databaseStatus(),
                ]);
        } catch (Throwable) {
            return false;
        }
    }

    public function isLocked(): bool
    {
        foreach ($this->lockPaths() as $path) {
            if (File::exists($path)) {
                return true;
            }
        }

        return false;
    }

    public function hasAdminUser(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');
            if (! Schema::hasTable('users')) {
                return false;
            }

            return User::query()->exists();
        } catch (Throwable) {
            throw new RuntimeException('The account state could not be verified.');
        }
    }

    /** @param array<string, mixed> $data */
    public function run(array $data): array
    {
        // This coordination file is permanent. All installer attempts lock the
        // same inode and never unlink it; the separate install.lock remains the
        // durable completion/recovery marker.
        $guardPath = $this->primaryLockPath().'.guard';
        if (is_link($guardPath)) {
            throw new RuntimeException('Installer coordination is unavailable.');
        }
        $guard = @fopen($guardPath, 'c');
        if ($guard === false) {
            throw new RuntimeException('Installer coordination is unavailable.');
        }
        try {
            if (! flock($guard, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another installer attempt is running.');
            }

            try {
                return $this->runWithGuard($data);
            } finally {
                flock($guard, LOCK_UN);
            }
        } finally {
            fclose($guard);
        }
    }

    /** @param array<string, mixed> $data */
    private function runWithGuard(array $data): array
    {
        if (! $this->canInstall()) {
            throw new RuntimeException('The installer is blocked because this CMS already appears to be installed.');
        }

        $report = $this->report();
        if (! $this->requiredChecksPass($report['sections'])) {
            throw new RuntimeException('Resolve required server, folder, environment, and database checks before running the installer.');
        }

        $results = [];

        if (! empty($data['run_migrations'])) {
            $this->runMigrations($results);
        }

        if (! empty($data['run_seeders'])) {
            $this->seedRolesAndPermissions($results);
        }

        if (! empty($data['create_storage_link'])) {
            $this->createStorageLink($results);
        }

        $ownedLock = null;
        $commitStarted = false;
        try {
            DB::transaction(function () use ($data, &$results, &$ownedLock, &$commitStarted): void {
                // Serialize first-run setup with platform-administrator commands.
                DB::table('platform_admin_lock')->where('id', 1)->lockForUpdate()->firstOrFail();
                if ($this->isLocked() || $this->hasAdminUser()) {
                    throw new RuntimeException('Installation is already complete.');
                }
                $user = $this->createFirstAdmin($data, $results);
                $this->verifyFirstAdmin($user, $data);
                $this->createLockFile($results, $ownedLock);
                // A lost connection after lock creation must still roll back setup.
                $this->verifyFirstAdmin($user, $data);
                if (! $this->lockBelongsToAttempt($ownedLock)) {
                    throw new RuntimeException('The installation lock could not be verified.');
                }
                $commitStarted = true;
            });
        } catch (Throwable) {
            if ($ownedLock !== null) {
                // Once commit has started, its outcome can be unknown. Keep the
                // lock and require an operator to inspect the database.
                if ($commitStarted) {
                    Log::error('Installer commit outcome is uncertain; the installation lock was retained.');
                    throw new RuntimeException('Installation outcome is uncertain. Operator recovery is required.');
                }
                // Never unlink a marker in this process: pathname-based
                // ownership checks cannot make a subsequent unlink atomic.
                Log::error('Installer failed after lock creation; the installation lock was retained for operator recovery.');
                throw new RuntimeException('Installation failed and the lock requires operator review.');
            }

            throw new RuntimeException('Installation could not be completed safely.');
        }

        if (! $this->lockBelongsToAttempt($ownedLock)) {
            Log::error('Installer committed but its installation lock could not be verified.');
            throw new RuntimeException('Installation lock state is uncertain. Operator recovery is required.');
        }

        return [
            'message' => 'Installation completed. The installer is now locked.',
            'results' => $results,
        ];
    }

    /** @return array<int, string> */
    public function lockPaths(): array
    {
        return [
            storage_path('app/private/install.lock'),
            storage_path('app/install.lock'),
            base_path('bootstrap/cache/install.lock'),
        ];
    }

    public function primaryLockPath(): string
    {
        return storage_path('app/private/install.lock');
    }

    private function blockedReason(): ?string
    {
        if ($this->isLocked()) {
            return 'The installer lock file is present.';
        }

        if ($this->hasAdminUser()) {
            return 'An administrator account already exists, so first-run installation is blocked.';
        }

        return null;
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function serverRequirements(): array
    {
        return $this->section('Server Requirement Check', [
            $this->check('PHP Version', version_compare(PHP_VERSION, '8.2.0', '>='), 'Running PHP '.PHP_VERSION.'.', 'PHP 8.2 or newer is required.', true),
            $this->check('Laravel Framework', true, 'Laravel '.app()->version().' is loaded.', null, true),
            $this->check('Disk Space', @disk_free_space(base_path()) === false || (int) @disk_free_space(base_path()) > 50 * 1024 * 1024, 'Project disk has writable working space.', 'Free at least 50 MB for caches, uploads, and install artifacts.', true),
        ]);
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function phpExtensions(): array
    {
        $required = ['ctype', 'fileinfo', 'filter', 'hash', 'json', 'mbstring', 'openssl', 'pcre', 'pdo', 'session', 'tokenizer', 'xml'];
        $connection = (string) config('database.default');
        $driverExtension = match ($connection) {
            'mysql', 'mariadb' => 'pdo_mysql',
            'pgsql' => 'pdo_pgsql',
            'sqlsrv' => 'pdo_sqlsrv',
            'sqlite' => 'pdo_sqlite',
            default => null,
        };

        if ($driverExtension) {
            $required[] = $driverExtension;
        }

        $items = collect(array_unique($required))
            ->map(fn (string $extension) => $this->check(
                $extension,
                extension_loaded($extension),
                "{$extension} is loaded.",
                "{$extension} must be enabled in PHP.",
                true
            ))
            ->values()
            ->all();

        $items[] = $this->check('curl', extension_loaded('curl'), 'curl is loaded.', 'Enable curl when integrations or remote HTTP checks are needed.', false);
        $items[] = $this->check('dom', extension_loaded('dom'), 'dom is loaded.', 'Enable dom if HTML/XML tooling is needed.', false);
        $items[] = $this->check('zip', extension_loaded('zip'), 'ZIP imports and backups are available.', 'Enable zip for ZIP restore/import support.', false);

        return $this->section('PHP Extension Check', $items);
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function folderPermissions(): array
    {
        $paths = [
            'storage' => storage_path(),
            'storage/app/private' => storage_path('app/private'),
            'storage/app/public' => storage_path('app/public'),
            'storage/framework' => storage_path('framework'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
        ];

        $items = [];
        foreach ($paths as $label => $path) {
            $writable = is_dir($path) && is_writable($path);
            $items[] = $this->check($label, $writable, $this->displayPath($path).' is writable.', $this->displayPath($path).' must be writable.', true);
        }

        return $this->section('Folder Permission Check', $items);
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function environmentGuide(): array
    {
        $items = [
            $this->check('.env File', File::exists(base_path('.env')), '.env file exists.', 'Create .env from .env.example and configure the deployment values.', true),
            $this->check('APP_KEY', filled(config('app.key')), 'Application key is configured.', 'Run php artisan key:generate before installation.', true),
            $this->check('APP_ENV', filled(config('app.env')), 'Environment is set to '.config('app.env').'.', 'Set APP_ENV in .env.', true),
            $this->check('APP_DEBUG', ! (bool) config('app.debug'), 'Debug mode is disabled.', 'Set APP_DEBUG=false before production or client demo.', false),
            $this->check('Database Settings', filled(config('database.default')), 'Database connection name is configured. Credentials are not displayed.', 'Configure DB_* values in .env.', true),
        ];

        return $this->section('Environment Setup Guide', $items);
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function databaseStatus(): array
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');

            $items = [
                $this->check('Database Connection', true, 'Database connection test passed.', null, true),
                $this->check('Migrations Table', $this->tableExists('migrations'), 'Migration repository is available.', 'Run migrations from the installer or CLI.', false),
                $this->check('Users Table', $this->tableExists('users'), 'Users table is available.', 'Run migrations before creating the first administrator.', false),
            ];
        } catch (Throwable) {
            $items = [
                $this->check('Database Connection', false, 'Database connection test passed.', 'Database connection failed. Review DB_* values in .env.', true),
            ];
        }

        return $this->section('Database Connection Test', $items);
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function storageLinkStatus(): array
    {
        return $this->section('Storage Link Check', [
            $this->check('public/storage', File::exists(public_path('storage')), 'public/storage is available.', 'Run php artisan storage:link or enable the installer storage link option.', false),
        ]);
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function adminStatus(): array
    {
        $hasAdmin = $this->hasAdminUser();

        return $this->section('First Admin User', [
            [
                'name' => 'Admin Account',
                'status' => $hasAdmin ? 'success' : 'warning',
                'detail' => $hasAdmin ? 'An administrator account already exists.' : 'No administrator account exists yet.',
                'required' => false,
            ],
        ]);
    }

    /** @return array{label: string, status: string, items: array<int, array<string, mixed>>} */
    private function lockStatus(): array
    {
        return $this->section('Install Lock', [
            [
                'name' => 'Installer Lock',
                'status' => $this->isLocked() ? 'success' : 'warning',
                'detail' => $this->isLocked() ? 'Install lock is present.' : 'Install lock will be created after a successful installer run.',
                'required' => false,
            ],
        ]);
    }

    /** @param array<int, array<string, mixed>> $items */
    private function section(string $label, array $items): array
    {
        return [
            'label' => $label,
            'status' => $this->sectionStatus($items),
            'items' => $items,
        ];
    }

    private function check(string $name, bool $passes, string $success, ?string $failure, bool $required): array
    {
        return [
            'name' => $name,
            'status' => $passes ? 'success' : ($required ? 'danger' : 'warning'),
            'detail' => $passes ? $success : ($failure ?: $success),
            'required' => $required,
        ];
    }

    /** @param array<int, array<string, mixed>> $items */
    private function sectionStatus(array $items): string
    {
        $statuses = collect($items)->pluck('status');

        if ($statuses->contains('danger')) {
            return 'danger';
        }

        if ($statuses->contains('warning')) {
            return 'warning';
        }

        return 'success';
    }

    /** @param array<string, array{items: array<int, array<string, mixed>>}> $sections */
    private function requiredChecksPass(array $sections): bool
    {
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                if (($item['required'] ?? false) && ($item['status'] ?? 'danger') !== 'success') {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param array<int, string> $results */
    private function runMigrations(array &$results): void
    {
        try {
            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RuntimeException('Migration command failed.');
            }
        } catch (Throwable) {
            throw new RuntimeException('Migrations could not be run safely. Run php artisan migrate manually and review the console output.');
        }

        $results[] = 'Migrations checked successfully.';
    }

    /** @param array<int, string> $results */
    private function seedRolesAndPermissions(array &$results): void
    {
        if (! $this->tableExists('roles') || ! $this->tableExists('permissions')) {
            $results[] = 'Role and permission seeder skipped because access-control tables are not available.';

            return;
        }

        try {
            $exitCode = Artisan::call('db:seed', [
                '--class' => RolePermissionSeeder::class,
                '--force' => true,
            ]);
            if ($exitCode !== 0) {
                throw new RuntimeException('Role seeder failed.');
            }
        } catch (Throwable) {
            throw new RuntimeException('Role and permission seeding failed. Run php artisan db:seed --class=RolePermissionSeeder manually.');
        }

        $results[] = 'Roles and permissions seeded safely.';
    }

    /** @param array<int, string> $results */
    private function createStorageLink(array &$results): void
    {
        if (File::exists(public_path('storage'))) {
            $results[] = 'Storage link already exists.';

            return;
        }

        try {
            Artisan::call('storage:link');
        } catch (Throwable) {
            throw new RuntimeException('Storage link could not be created automatically. Run php artisan storage:link manually.');
        }

        if (! File::exists(public_path('storage'))) {
            throw new RuntimeException('Storage link command finished, but public/storage is still unavailable.');
        }

        $results[] = 'Storage link is available.';
    }

    /** @param array<string, mixed> $data */
    private function createFirstAdmin(array $data, array &$results): User
    {
        if (! $this->tableExists('users')) {
            throw new RuntimeException('Users table is missing. Run migrations before creating the first administrator.');
        }

        $name = trim((string) ($data['admin_name'] ?? ''));
        $email = strtolower(trim((string) ($data['admin_email'] ?? '')));
        $password = (string) ($data['admin_password'] ?? '');

        if ($name === '' || $email === '' || $password === '') {
            throw new RuntimeException('First administrator name, email, and password are required.');
        }

        if (User::query()->where('email', $email)->exists()) {
            throw new RuntimeException('That administrator email is already in use.');
        }

        $this->seedRolesAndPermissions($results);

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
        ]);
        $user->save();

        $results[] = 'Account created without platform privileges. Run php artisan platform-admin:grant with its email from the server CLI.';

        return $user;
    }

    /** @param array<string, mixed> $data */
    private function verifyFirstAdmin(User $user, array $data): void
    {
        $verified = User::query()->whereKey($user->getKey())
            ->where('email', strtolower(trim((string) ($data['admin_email'] ?? ''))))
            ->where('is_platform_admin', false)
            ->firstOrFail();

        if (! Hash::check((string) ($data['admin_password'] ?? ''), $verified->password)) {
            throw new RuntimeException('The setup account could not be verified.');
        }
    }

    /** @param array<int, string> $results */
    private function createLockFile(array &$results, ?array &$ownedLock): void
    {
        $path = $this->primaryLockPath();

        try {
            File::ensureDirectoryExists(dirname($path));
            $token = bin2hex(random_bytes(32));
            $contents = json_encode([
                'attempt_token' => $token,
                'installed_at' => now()->toIso8601String(),
                'app_url' => config('app.url'),
                'laravel' => app()->version(),
                'php' => PHP_VERSION,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $handle = @fopen($path, 'x');
            if ($handle === false) {
                throw new RuntimeException('Install lock could not be created exclusively.');
            }
            $stat = fstat($handle);
            $ownedLock = ['token' => $token, 'dev' => $stat['dev'] ?? null, 'ino' => $stat['ino'] ?? null];
            try {
                if (fwrite($handle, $contents) !== strlen($contents) || ! fflush($handle)) {
                    throw new RuntimeException('Install lock write failed.');
                }
            } finally {
                fclose($handle);
            }
            if (! File::isFile($path)) {
                throw new RuntimeException('Install lock was not found.');
            }
        } catch (Throwable) {
            throw new RuntimeException('The install lock could not be written. Create storage/app/private/install.lock manually before exposing the site.');
        }

        $results[] = 'Install lock created at '.$this->displayPath($path).'.';
    }

    /** @param array{token: string, dev: mixed, ino: mixed}|null $ownedLock */
    private function lockBelongsToAttempt(?array $ownedLock): bool
    {
        if ($ownedLock === null) {
            return false;
        }
        $path = $this->primaryLockPath();
        clearstatcache(true, $path);
        if (! is_file($path) || is_link($path)) {
            return false;
        }
        $stat = @stat($path);
        $contents = @file_get_contents($path);
        $data = is_string($contents) ? json_decode($contents, true) : null;

        return is_array($stat) && ($stat['dev'] ?? null) === $ownedLock['dev']
            && ($stat['ino'] ?? null) === $ownedLock['ino']
            && is_array($data) && is_string($data['attempt_token'] ?? null)
            && hash_equals($ownedLock['token'], $data['attempt_token']);
    }

    private function tableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    private function displayPath(string $path): string
    {
        return str_replace('\\', '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $path));
    }
}
