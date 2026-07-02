<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_health_routes_require_authentication(): void
    {
        $this->get(route('admin.system-health.dashboard'))->assertRedirect(route('login'));
        $this->post(route('admin.system-health.run'))->assertRedirect(route('login'));
        $this->get(route('admin.system-health.report'))->assertRedirect(route('login'));
        $this->post(route('admin.system-health.cache.clear'))->assertRedirect(route('login'));
        $this->post(route('admin.system-health.storage.link'))->assertRedirect(route('login'));
    }

    public function test_dashboard_and_json_report_render_for_super_admin(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get(route('admin.system-health.dashboard'))
            ->assertOk()
            ->assertSee('System readiness dashboard')
            ->assertSee('Database Connection')
            ->assertSee('Server / PHP');

        $response = $this->actingAs($admin)->getJson(route('admin.system-health.report'))
            ->assertOk()
            ->assertJsonStructure([
                'generated_at',
                'overall_status',
                'score',
                'summary' => ['success', 'warning', 'danger', 'skipped'],
                'categories',
                'checks',
            ]);

        $content = $response->getContent();
        $this->assertIsString($content);
        $this->assertStringNotContainsString('DB_PASSWORD', $content);
        $this->assertStringNotContainsString('SMTP_PASSWORD', $content);
    }

    public function test_permissions_are_seeded_and_routes_respect_access(): void
    {
        User::factory()->create();
        $staff = User::factory()->create();
        $dashboard = Permission::create(['name' => 'Dashboard View', 'slug' => 'dashboard.view', 'module' => 'Dashboard', 'status' => true]);
        $role = Role::create(['name' => 'Dashboard Reader', 'slug' => 'dashboard-reader', 'status' => true]);
        $role->permissions()->attach($dashboard);
        $staff->roles()->attach($role);

        $this->actingAs($staff)->get(route('admin.system-health.dashboard'))->assertForbidden();

        $this->seed(RolePermissionSeeder::class);

        $this->assertDatabaseHas('permissions', ['slug' => 'system_health.view', 'module' => 'System Health']);
        $this->assertDatabaseHas('permissions', ['slug' => 'system_health.run', 'module' => 'System Health']);
        $this->assertDatabaseHas('permissions', ['slug' => 'system_health.fix', 'module' => 'System Health']);
        $this->assertTrue(Role::where('slug', 'admin')->firstOrFail()->permissions()->where('slug', 'system_health.fix')->exists());
        $this->assertTrue(Role::where('slug', 'manager')->firstOrFail()->permissions()->where('slug', 'system_health.run')->exists());
    }

    public function test_run_and_cache_clear_are_logged(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.system-health.run'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'system_health_run',
            'module' => 'system_health',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('admin.system-health.cache.clear'), [
            'caches' => ['application'],
        ])->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'cache_clear',
            'module' => 'system_health',
            'user_id' => $admin->id,
        ]);
    }
}
