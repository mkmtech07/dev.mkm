<?php

namespace Tests\Feature\Admin;

use App\Models\MaintenanceLog;
use App\Models\Role;
use App\Models\User;
use App\Services\MaintenanceToolService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_maintenance_tool_routes_require_authentication(): void
    {
        $this->get(route('admin.maintenance-tools.index'))->assertRedirect(route('login'));
        $this->get(route('admin.maintenance-tools.logs'))->assertRedirect(route('login'));
        $this->post(route('admin.maintenance-tools.clear-cache'))->assertRedirect(route('login'));
        $this->post(route('admin.maintenance-tools.check-storage'))->assertRedirect(route('login'));
        $this->post(route('admin.maintenance-tools.config-cache'))->assertRedirect(route('login'));
    }

    public function test_dashboard_renders_safe_runtime_information_for_super_admin(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.maintenance-tools.index'))
            ->assertOk()
            ->assertSee('Cache / Performance Tools')
            ->assertSee('Safe cache and performance console')
            ->assertSee('Allowed Commands')
            ->assertSee('Blocked Examples')
            ->assertDontSee('DB_PASSWORD')
            ->assertDontSee('APP_KEY')
            ->assertDontSee((string) config('app.key'));
    }

    public function test_clear_application_cache_is_audited(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.maintenance-tools.clear-cache'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('maintenance_logs', [
            'action' => 'cache_clear',
            'command' => 'cache:clear',
            'status' => 'success',
            'executed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'maintenance_tools',
            'user_id' => $admin->id,
            'status' => 'success',
        ]);
    }

    public function test_unapproved_commands_are_blocked_by_the_service(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin);
        $result = app(MaintenanceToolService::class)->runSafeCommand('migrate:fresh');

        $this->assertFalse($result['ok']);
        $this->assertSame('This maintenance command is not allowed.', $result['message']);
        $this->assertDatabaseHas('maintenance_logs', [
            'action' => 'blocked_command',
            'command' => null,
            'status' => 'failed',
            'executed_by' => $admin->id,
        ]);
        $this->assertDatabaseMissing('maintenance_logs', [
            'command' => 'migrate:fresh',
        ]);
    }

    public function test_permissions_are_seeded_for_high_level_admins_only(): void
    {
        User::factory()->create();

        $this->seed(RolePermissionSeeder::class);

        foreach (['maintenance_tools.view', 'maintenance_tools.run', 'maintenance_tools.logs'] as $slug) {
            $this->assertDatabaseHas('permissions', [
                'slug' => $slug,
                'module' => 'Maintenance Tools',
            ]);
        }

        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $managerRole = Role::where('slug', 'manager')->firstOrFail();

        $this->assertTrue($adminRole->permissions()->where('slug', 'maintenance_tools.run')->exists());
        $this->assertFalse($managerRole->permissions()->where('slug', 'maintenance_tools.run')->exists());
    }

    public function test_logs_page_lists_maintenance_actions(): void
    {
        $admin = User::factory()->create();
        MaintenanceLog::create([
            'action' => 'cache_clear',
            'command' => 'cache:clear',
            'status' => 'success',
            'message' => 'Clear Application Cache completed successfully.',
            'executed_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.maintenance-tools.logs', ['search' => 'cache']))
            ->assertOk()
            ->assertSee('Maintenance logs')
            ->assertSee('Cache Clear')
            ->assertSee('cache:clear');
    }
}
