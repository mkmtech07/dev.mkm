<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminHelpService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminHelpTest extends TestCase
{
    use RefreshDatabase;

    public function test_help_routes_require_authentication(): void
    {
        $this->get(route('admin.help.index'))->assertRedirect(route('login'));
        $this->get(route('admin.help.show', 'getting-started'))->assertRedirect(route('login'));
    }

    public function test_help_routes_require_admin_help_permission(): void
    {
        User::factory()->create();
        $staff = User::factory()->create();

        $this->actingAs($staff)->get(route('admin.help.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.help.show', 'getting-started'))->assertForbidden();
    }

    public function test_super_admin_can_view_help_index_and_topic(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.help.index'))
            ->assertOk()
            ->assertSee('Help / Documentation')
            ->assertSee('data-help-search', false)
            ->assertSee('Getting Started')
            ->assertSee('System Health / Cache Tools')
            ->assertSee(route('admin.help.index'), false)
            ->assertSee(route('admin.website.settings.edit'), false);

        $this->actingAs($admin)
            ->get(route('admin.help.show', 'website-settings'))
            ->assertOk()
            ->assertSee('Website Settings')
            ->assertSee('Branding and contact')
            ->assertSee('Related admin links')
            ->assertSee(route('admin.website.settings.edit'), false)
            ->assertDontSee('DB_PASSWORD')
            ->assertDontSee(base_path());
    }

    public function test_common_help_alias_urls_resolve_to_canonical_topics(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.help.show', 'leads'))
            ->assertOk()
            ->assertSee('Leads / Contact Messages / Newsletter');

        $this->actingAs($admin)
            ->get(route('admin.help.show', 'cache-tools'))
            ->assertOk()
            ->assertSee('System Health / Cache Tools');
    }

    public function test_related_links_are_hidden_when_route_or_permission_is_unavailable(): void
    {
        User::factory()->create();
        $staff = User::factory()->create();
        $permission = Permission::firstOrCreate(['slug' => 'admin_help.view'], [
            'name' => 'Admin Help View',
            'module' => 'Admin Help',
            'status' => true,
        ]);
        $role = Role::create(['name' => 'Help Reader', 'slug' => 'help-reader', 'status' => true]);
        $role->permissions()->attach($permission);
        $staff->roles()->attach($role);

        $this->actingAs($staff)
            ->get(route('admin.help.show', 'website-settings'))
            ->assertOk()
            ->assertSee('Website Settings')
            ->assertSee('No related admin links are available')
            ->assertDontSee(route('admin.website.settings.edit'), false);

        config()->set('admin_help.docs', [[
            'title' => 'Route Filter',
            'slug' => 'route-filter',
            'description' => 'Checks that missing routes are filtered.',
            'sections' => [['heading' => 'Steps', 'steps' => ['Open a valid route.']]],
            'related' => [
                ['label' => 'Help', 'route' => 'admin.help.index', 'permission' => 'admin_help.view'],
                ['label' => 'Missing', 'route' => 'admin.missing-route.index', 'permission' => 'admin_help.view'],
            ],
        ]]);

        $links = app(AdminHelpService::class)->getRelatedLinks('route-filter', $staff);

        $this->assertCount(1, $links);
        $this->assertSame('Help', $links[0]['label']);
        $this->assertTrue(app(AdminHelpService::class)->moduleRouteExists('admin.help.index'));
        $this->assertFalse(app(AdminHelpService::class)->moduleRouteExists('admin.missing-route.index'));
    }

    public function test_admin_help_permission_is_seeded_and_views_are_not_logged(): void
    {
        $admin = User::factory()->create();

        $this->seed(RolePermissionSeeder::class);

        $this->assertDatabaseHas('permissions', [
            'slug' => 'admin_help.view',
            'module' => 'Admin Help',
        ]);

        foreach ([Role::SUPER_ADMIN, 'admin', 'editor', 'manager', 'staff'] as $roleSlug) {
            $this->assertTrue(
                Role::where('slug', $roleSlug)->firstOrFail()->permissions()->where('slug', 'admin_help.view')->exists(),
                "{$roleSlug} should receive admin_help.view."
            );
        }

        $this->actingAs($admin)->get(route('admin.help.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.help.show', 'getting-started'))->assertOk();

        $this->assertDatabaseMissing('activity_logs', ['module' => 'admin_help']);
    }
}
