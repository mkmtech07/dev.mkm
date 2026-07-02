<?php

namespace Tests\Feature\Admin;

use App\Models\DemoSetupLog;
use App\Models\Lead;
use App\Models\MediaFile;
use App\Models\Page;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DemoSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_render_and_store_runs_append_demo_setup(): void
    {
        $admin = User::factory()->create();
        $tenant = Tenant::query()->where('slug', 'default')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.demo-setup.index'))
            ->assertOk()
            ->assertSee('Quick demo setup')
            ->assertSee('Business Website Demo');

        $this->actingAs($admin)
            ->get(route('admin.demo-setup.create'))
            ->assertOk()
            ->assertSee('Run Demo Setup')
            ->assertSee('Media Placeholders');

        $this->actingAs($admin)
            ->post(route('admin.demo-setup.store'), [
                'demo_type' => 'business',
                'target_tenant_id' => $tenant->id,
                'mode' => 'append',
                'modules' => ['pages', 'services', 'faq'],
                'confirm' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $log = DemoSetupLog::query()->latest('id')->firstOrFail();
        $this->assertSame(DemoSetupLog::STATUS_COMPLETED, $log->status);
        $this->assertSame(['pages', 'services', 'faq'], $log->selected_modules);

        $this->assertDatabaseHas('pages', ['tenant_id' => $tenant->id, 'title' => 'Home']);
        $this->assertDatabaseHas('services', ['tenant_id' => $tenant->id, 'title' => 'Website Development']);
        $this->assertSame(0, Lead::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count());
    }

    public function test_artisan_command_seeds_and_replace_mode_preserves_regular_media(): void
    {
        $tenant = Tenant::query()->where('slug', 'default')->firstOrFail();
        MediaFile::create([
            'tenant_id' => $tenant->id,
            'title' => 'Real Client Image',
            'file_name' => 'client.svg',
            'original_name' => 'client.svg',
            'file_path' => 'media-library/client.svg',
            'mime_type' => 'image/svg+xml',
            'file_type' => 'image',
            'file_size' => 20,
            'status' => true,
        ]);

        $appendExit = Artisan::call('cms:seed-demo', [
            '--type' => 'software',
            '--tenant' => 'default',
            '--mode' => 'append',
            '--module' => ['media_placeholders', 'pages'],
        ]);

        $this->assertSame(0, $appendExit);
        $this->assertDatabaseHas('pages', ['tenant_id' => $tenant->id, 'title' => 'Products']);
        $this->assertSame(3, MediaFile::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('file_path', 'like', 'demo-placeholders/%')
            ->whereNull('deleted_at')
            ->count());

        $replaceExit = Artisan::call('cms:seed-demo', [
            '--type' => 'software',
            '--tenant' => 'default',
            '--mode' => 'replace',
            '--module' => ['media_placeholders'],
            '--force' => true,
        ]);

        $this->assertSame(0, $replaceExit);
        $this->assertDatabaseHas('media_files', [
            'tenant_id' => $tenant->id,
            'title' => 'Real Client Image',
            'deleted_at' => null,
        ]);
        $this->assertSame(3, MediaFile::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('file_path', 'like', 'demo-placeholders/%')
            ->whereNull('deleted_at')
            ->count());
    }
}
