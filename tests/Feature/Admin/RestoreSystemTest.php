<?php

namespace Tests\Feature\Admin;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\FooterLink;
use App\Models\FooterSection;
use App\Models\Lead;
use App\Models\Menu;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\RestoreLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class RestoreSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_validates_json_without_changing_database_and_skips_private_tables(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $target = $this->tenant('Client One', 'client-one');
        $file = UploadedFile::fake()->createWithContent('content-export.json', json_encode([
            'generated_at' => now()->toIso8601String(),
            'tables' => [
                'pages' => [$this->pageRow()],
                'leads' => [['id' => 500, 'name' => 'Private Lead', 'email' => 'lead@example.test']],
                'users' => [['id' => 501, 'name' => 'Imported User', 'password' => 'secret']],
            ],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->post(route('admin.restore.preview'), [
                'import_file' => $file,
                'target_tenant_id' => $target->id,
                'mode' => 'preview',
                'modules' => ['pages'],
            ])
            ->assertOk()
            ->assertSee('Preview only completed')
            ->assertSee('Sensitive or private data is intentionally not importable');

        $this->assertDatabaseMissing('pages', ['title' => 'About Us']);
        $this->assertSame(0, Lead::withoutGlobalScope('tenant')->where('tenant_id', $target->id)->count());

        $log = RestoreLog::firstOrFail();
        $this->assertSame(RestoreLog::MODE_PREVIEW, $log->mode);
        $this->assertSame(RestoreLog::STATUS_COMPLETED, $log->status);
        $this->assertArrayHasKey('leads', $log->skipped_modules);
        $this->assertArrayHasKey('users', $log->skipped_modules);
        Storage::disk('local')->assertExists($log->file_path);
    }

    public function test_admin_can_append_json_import_with_relationship_mapping(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $target = $this->tenant('Client One', 'client-one');
        Page::create([
            'tenant_id' => $target->id,
            'title' => 'Existing About',
            'slug' => 'about-us',
            'content' => 'Existing target content',
            'status' => true,
        ]);

        $modules = ['pages', 'blog', 'menus', 'footer', 'seo'];
        $log = $this->previewImport($admin, $target, $modules, 'append');

        $this->actingAs($admin)
            ->post(route('admin.restore.process'), [
                'restore_log_id' => $log->id,
                'target_tenant_id' => $target->id,
                'mode' => 'append',
                'modules' => $modules,
                'confirm' => '1',
            ])
            ->assertRedirect(route('admin.restore.logs.show', $log));

        $log->refresh();
        $this->assertSame(RestoreLog::STATUS_COMPLETED, $log->status);

        $page = Page::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'About Us')
            ->firstOrFail();
        $this->assertSame('about-us-client-one', $page->slug);
        $this->assertDatabaseHas('page_blocks', [
            'tenant_id' => $target->id,
            'page_id' => $page->id,
            'title' => 'About Block',
        ]);

        $category = BlogCategory::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('name', 'Updates')
            ->firstOrFail();
        $blog = Blog::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'Launch Post')
            ->firstOrFail();
        $this->assertSame($category->id, $blog->blog_category_id);
        $this->assertSame('launch-post', $blog->slug);
        $this->assertSame(0, $blog->views);

        $menu = Menu::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('location', 'header')
            ->firstOrFail();
        $pageItem = $menu->items()->withoutGlobalScope('tenant')->where('title', 'About')->firstOrFail();
        $childItem = $menu->items()->withoutGlobalScope('tenant')->where('title', 'Updates')->firstOrFail();
        $blogItem = $menu->items()->withoutGlobalScope('tenant')->where('title', 'Launch')->firstOrFail();
        $this->assertSame($page->id, $pageItem->page_id);
        $this->assertSame($pageItem->id, $childItem->parent_id);
        $this->assertSame($category->id, $childItem->blog_category_id);
        $this->assertSame($blog->id, $blogItem->blog_id);

        $footerSection = FooterSection::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'Company')
            ->firstOrFail();
        $footerLink = FooterLink::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'About')
            ->firstOrFail();
        $this->assertSame($footerSection->id, $footerLink->footer_section_id);

        $this->assertDatabaseHas('seo_pages', [
            'tenant_id' => $target->id,
            'page_type' => 'page',
            'related_id' => $page->id,
            'route_path' => '/about-us-client-one',
        ]);
        $this->assertSame(0, NewsletterSubscriber::withoutGlobalScope('tenant')->where('tenant_id', $target->id)->count());
    }

    public function test_zip_import_preview_reads_backup_content_export_json(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->assertFalse(class_exists(ZipArchive::class));

            return;
        }

        Storage::fake('local');
        $admin = User::factory()->create();
        $target = $this->tenant('Client Zip', 'client-zip');
        $file = $this->zipUpload($this->importPayload());

        $this->actingAs($admin)
            ->post(route('admin.restore.preview'), [
                'import_file' => $file,
                'target_tenant_id' => $target->id,
                'mode' => 'preview',
                'modules' => ['pages'],
            ])
            ->assertOk()
            ->assertSee('ZIP')
            ->assertSee('Pages and Page Blocks');

        $log = RestoreLog::latest('id')->firstOrFail();
        $this->assertSame(RestoreLog::STATUS_COMPLETED, $log->status);
        $this->assertSame('content-export.zip', $log->file_name);
    }

    public function test_replace_clears_only_selected_safe_modules_for_target_tenant(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $target = $this->tenant('Client Two', 'client-two');
        $otherTenant = $this->tenant('Other Tenant', 'other-tenant');
        $oldPage = Page::create([
            'tenant_id' => $target->id,
            'title' => 'Old Target Page',
            'slug' => 'old-target-page',
            'content' => 'Old content',
            'status' => true,
        ]);
        $otherPage = Page::create([
            'tenant_id' => $otherTenant->id,
            'title' => 'Other Tenant Page',
            'slug' => 'other-tenant-page',
            'content' => 'Other content',
            'status' => true,
        ]);
        $keptBlog = Blog::create([
            'tenant_id' => $target->id,
            'title' => 'Keep Blog',
            'slug' => 'keep-blog',
            'content' => 'This module is not selected',
            'status' => true,
        ]);

        $log = $this->previewImport($admin, $target, ['pages'], 'replace');

        $this->actingAs($admin)
            ->post(route('admin.restore.process'), [
                'restore_log_id' => $log->id,
                'target_tenant_id' => $target->id,
                'mode' => 'replace',
                'modules' => ['pages'],
                'confirm' => '1',
            ])
            ->assertRedirect(route('admin.restore.logs.show', $log));

        $this->assertSoftDeleted('pages', ['id' => $oldPage->id]);
        $this->assertDatabaseHas('pages', ['id' => $otherPage->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('blogs', ['id' => $keptBlog->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('pages', [
            'tenant_id' => $target->id,
            'title' => 'About Us',
            'slug' => 'about-us',
            'deleted_at' => null,
        ]);
    }

    private function previewImport(User $admin, Tenant $target, array $modules, string $mode): RestoreLog
    {
        $file = UploadedFile::fake()->createWithContent('content-export.json', json_encode($this->importPayload(), JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->post(route('admin.restore.preview'), [
                'import_file' => $file,
                'target_tenant_id' => $target->id,
                'mode' => $mode,
                'modules' => $modules,
            ])
            ->assertOk()
            ->assertSee('Import preview');

        return RestoreLog::latest('id')->firstOrFail();
    }

    private function tenant(string $name, string $slug): Tenant
    {
        return Tenant::create([
            'name' => $name,
            'slug' => $slug,
            'status' => Tenant::STATUS_ACTIVE,
            'is_demo' => true,
        ]);
    }

    private function zipUpload(array $payload): UploadedFile
    {
        $directory = storage_path('framework/testing');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/content-export-'.Str::uuid().'.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('content/content-export.json', json_encode($payload, JSON_THROW_ON_ERROR));
        $zip->close();

        return new UploadedFile($path, 'content-export.zip', 'application/zip', null, true);
    }

    /** @return array<string, mixed> */
    private function importPayload(): array
    {
        return [
            'export_version' => '1.0',
            'cms' => 'Laravel CMS',
            'exported_at' => now()->toIso8601String(),
            'tables' => [
                'pages' => [$this->pageRow()],
                'page_blocks' => [[
                    'id' => 20,
                    'page_id' => 10,
                    'title' => 'About Block',
                    'type' => 'text',
                    'content' => 'Block content',
                    'status' => true,
                    'sort_order' => 0,
                ]],
                'blog_categories' => [[
                    'id' => 30,
                    'name' => 'Updates',
                    'slug' => 'updates',
                    'status' => true,
                    'sort_order' => 0,
                ]],
                'blogs' => [[
                    'id' => 31,
                    'blog_category_id' => 30,
                    'title' => 'Launch Post',
                    'slug' => 'launch-post',
                    'content' => 'Launch content',
                    'status' => true,
                    'views' => 99,
                ]],
                'menus' => [[
                    'id' => 40,
                    'name' => 'Header',
                    'location' => 'header',
                    'status' => true,
                ]],
                'menu_items' => [
                    [
                        'id' => 41,
                        'menu_id' => 40,
                        'title' => 'About',
                        'type' => 'page',
                        'page_id' => 10,
                        'target' => '_self',
                        'status' => true,
                    ],
                    [
                        'id' => 42,
                        'menu_id' => 40,
                        'parent_id' => 41,
                        'title' => 'Updates',
                        'type' => 'blog_category',
                        'blog_category_id' => 30,
                        'target' => '_self',
                        'status' => true,
                    ],
                    [
                        'id' => 43,
                        'menu_id' => 40,
                        'title' => 'Launch',
                        'type' => 'blog',
                        'blog_id' => 31,
                        'target' => '_self',
                        'status' => true,
                    ],
                ],
                'footer_sections' => [[
                    'id' => 50,
                    'title' => 'Company',
                    'type' => 'links',
                    'status' => true,
                    'sort_order' => 0,
                ]],
                'footer_links' => [[
                    'id' => 51,
                    'footer_section_id' => 50,
                    'title' => 'About',
                    'url' => '/about-us',
                    'target' => '_self',
                    'status' => true,
                    'sort_order' => 0,
                ]],
                'seo_pages' => [[
                    'id' => 60,
                    'page_type' => 'page',
                    'related_id' => 10,
                    'route_path' => '/about-us',
                    'title' => 'About SEO',
                    'status' => true,
                ]],
                'newsletter_subscribers' => [[
                    'id' => 70,
                    'email' => 'subscriber@example.test',
                    'status' => 'subscribed',
                ]],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function pageRow(): array
    {
        return [
            'id' => 10,
            'title' => 'About Us',
            'slug' => 'about-us',
            'content' => 'About import content',
            'page_type' => 'default',
            'template' => 'default',
            'status' => true,
            'show_in_menu' => true,
            'sort_order' => 0,
        ];
    }
}
