<?php

namespace Tests\Feature\Admin;

use App\Models\CustomErrorPage;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CustomErrorPageSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_error_page_admin_routes_require_authentication(): void
    {
        $page = CustomErrorPage::create([
            'error_code' => '404',
            'title' => 'Page Not Found',
            'status' => true,
        ]);

        $this->get(route('admin.custom-error-pages.index'))->assertRedirect(route('login'));
        $this->get(route('admin.custom-error-pages.edit', $page))->assertRedirect(route('login'));
        $this->put(route('admin.custom-error-pages.update', $page), [])->assertRedirect(route('login'));
        $this->get(route('admin.custom-error-pages.preview', $page))->assertRedirect(route('login'));
        $this->post(route('admin.custom-error-pages.reset', $page))->assertRedirect(route('login'));
        $this->patch(route('admin.custom-error-pages.toggle-status', $page))->assertRedirect(route('login'));
    }

    public function test_static_error_views_render_without_sensitive_details(): void
    {
        $this->get('/admin/not-a-real-page')
            ->assertNotFound()
            ->assertSee('Page Not Found')
            ->assertSee('Back to Home')
            ->assertDontSee('DB_PASSWORD')
            ->assertDontSee('APP_KEY')
            ->assertDontSee('Stack trace')
            ->assertDontSee(base_path());

        $html419 = view('errors.419')->render();
        $html500 = view('errors.500')->render();
        $html503 = view('errors.503')->render();

        $this->assertStringContainsString('Page Expired', $html419);
        $this->assertStringContainsString('Something Went Wrong', $html500);
        $this->assertStringContainsString('We Are Under Maintenance', $html503);
        $this->assertStringNotContainsString('DB_PASSWORD', $html500);
    }

    public function test_forbidden_response_uses_friendly_403_page(): void
    {
        User::factory()->create();
        $staff = User::factory()->create();
        $dashboard = Permission::create(['name' => 'Dashboard View', 'slug' => 'dashboard.view', 'module' => 'Dashboard', 'status' => true]);
        $role = Role::create(['name' => 'Dashboard Reader', 'slug' => 'dashboard-reader', 'status' => true]);
        $role->permissions()->attach($dashboard);
        $staff->roles()->attach($role);

        $this->actingAs($staff)
            ->get(route('admin.custom-error-pages.index'))
            ->assertForbidden()
            ->assertSee('Access Forbidden')
            ->assertDontSee('You do not have permission to access this area.');
    }

    public function test_admin_can_update_preview_toggle_and_reset_error_pages(): void
    {
        $admin = User::factory()->create();
        $this->seed(CustomErrorPageSeeder::class);

        $page = CustomErrorPage::where('error_code', '404')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.custom-error-pages.index'))
            ->assertOk()
            ->assertSee('Custom error page manager')
            ->assertSee('404');

        $this->actingAs($admin)
            ->put(route('admin.custom-error-pages.update', $page), [
                'title' => 'Lost in the CMS',
                'subtitle' => 'That page is not available.',
                'message' => 'Use the links below to continue.',
                'button_text' => 'Go Home',
                'button_url' => '/',
                'secondary_button_text' => 'Contact',
                'secondary_button_url' => '/contact',
                'illustration' => '404',
                'meta_title' => 'Custom 404',
                'meta_description' => 'Custom not found message.',
                'status' => '1',
            ])
            ->assertRedirect(route('admin.custom-error-pages.edit', $page))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('custom_error_pages', [
            'error_code' => '404',
            'title' => 'Lost in the CMS',
            'updated_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'custom_error_pages',
            'action' => 'update',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.custom-error-pages.preview', $page->fresh()))
            ->assertOk()
            ->assertSee('Lost in the CMS')
            ->assertDontSee('Stack trace');

        $this->actingAs($admin)
            ->patch(route('admin.custom-error-pages.toggle-status', $page->fresh()))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertFalse($page->fresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.custom-error-pages.reset', $page->fresh()))
            ->assertRedirect(route('admin.custom-error-pages.edit', $page->fresh()))
            ->assertSessionHas('success');

        $page->refresh();
        $this->assertTrue($page->status);
        $this->assertSame('Page Not Found', $page->title);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'custom_error_pages',
            'action' => 'reset',
            'user_id' => $admin->id,
        ]);
    }

    public function test_validation_blocks_html_and_unsafe_urls(): void
    {
        $admin = User::factory()->create();
        $this->seed(CustomErrorPageSeeder::class);
        $page = CustomErrorPage::where('error_code', '500')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.custom-error-pages.edit', $page))
            ->put(route('admin.custom-error-pages.update', $page), [
                'title' => '<script>alert(1)</script>',
                'message' => 'Please try again.',
                'button_text' => 'Run',
                'button_url' => 'javascript:alert(1)',
                'secondary_button_text' => 'Bad',
                'secondary_button_url' => '//evil.example',
                'status' => '1',
            ])
            ->assertRedirect(route('admin.custom-error-pages.edit', $page))
            ->assertSessionHasErrors(['title', 'button_url', 'secondary_button_url']);
    }

    public function test_permissions_are_seeded_for_admin_roles(): void
    {
        User::factory()->create();

        $this->seed(RolePermissionSeeder::class);

        foreach (['custom_error_pages.view', 'custom_error_pages.edit', 'custom_error_pages.preview', 'custom_error_pages.reset'] as $slug) {
            $this->assertDatabaseHas('permissions', [
                'slug' => $slug,
                'module' => 'Custom Error Pages',
            ]);
        }

        $this->assertTrue(Role::where('slug', 'admin')->firstOrFail()->permissions()->where('slug', 'custom_error_pages.reset')->exists());
        $this->assertFalse(Role::where('slug', 'manager')->firstOrFail()->permissions()->where('slug', 'custom_error_pages.reset')->exists());
    }
}
