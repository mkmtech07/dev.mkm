<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\InstallerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string|null> */
    private array $existingLocks = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (app(InstallerService::class)->lockPaths() as $path) {
            $this->existingLocks[$path] = File::exists($path) ? File::get($path) : null;
            File::delete($path);
        }
    }

    protected function tearDown(): void
    {
        foreach (app(InstallerService::class)->lockPaths() as $path) {
            File::delete($path);

            if (array_key_exists($path, $this->existingLocks) && $this->existingLocks[$path] !== null) {
                File::ensureDirectoryExists(dirname($path));
                File::put($path, $this->existingLocks[$path]);
            }
        }

        parent::tearDown();
    }

    public function test_installer_renders_when_no_admin_exists(): void
    {
        $this->get(route('installer.welcome'))
            ->assertOk()
            ->assertSee('CMS installer')
            ->assertSee('Database Connection Test')
            ->assertSee('Run Setup');
    }

    public function test_installer_creates_first_admin_and_lock_then_blocks(): void
    {
        $this->post(route('installer.run'), [
            'run_migrations' => '1',
            'run_seeders' => '1',
            'admin_name' => 'Demo Admin',
            'admin_email' => 'demo-admin@example.com',
            'admin_password' => 'SecurePass123',
            'admin_password_confirmation' => 'SecurePass123',
        ])
            ->assertRedirect(route('installer.welcome'))
            ->assertSessionHas('success');

        $admin = User::query()->where('email', 'demo-admin@example.com')->firstOrFail();
        $this->assertTrue($admin->hasRole(Role::SUPER_ADMIN));
        $this->assertFileExists(app(InstallerService::class)->primaryLockPath());

        $this->get(route('installer.welcome'))
            ->assertOk()
            ->assertSee('Setup is blocked');
    }

    public function test_installer_is_blocked_when_admin_already_exists(): void
    {
        User::factory()->create();

        $this->get(route('installer.welcome'))
            ->assertOk()
            ->assertSee('Setup is blocked');

        $this->post(route('installer.run'), [
            'admin_name' => 'Second Admin',
            'admin_email' => 'second@example.com',
            'admin_password' => 'SecurePass123',
            'admin_password_confirmation' => 'SecurePass123',
        ])->assertForbidden();
    }
}
