<?php

namespace Tests\Feature\Admin;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\ContactMessage;
use App\Models\FooterLink;
use App\Models\FooterSection;
use App\Models\Lead;
use App\Models\Menu;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\SeoPage;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantCloneLog;
use App\Models\TenantTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantClonerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_preview_and_clone_template_with_relationship_remapping(): void
    {
        $admin = User::factory()->create();
        [$source, $target] = $this->tenants();
        $sourceData = $this->sourceWebsiteData($source);
        $oldTargetPage = Page::create([
            'tenant_id' => $target->id,
            'title' => 'Old Target Page',
            'slug' => 'old-target-page',
            'content' => 'Old content',
            'status' => true,
        ]);
        $template = TenantTemplate::create([
            'name' => 'Business Website Template',
            'slug' => 'business-website-template',
            'source_tenant_id' => $source->id,
            'status' => true,
        ]);

        $payload = [
            'tenant_template_id' => $template->id,
            'target_tenant_id' => $target->id,
            'modules' => ['pages', 'blog', 'services', 'menus', 'footer', 'seo'],
            'clone_mode' => 'replace',
            'media_mode' => 'reuse',
        ];

        $this->actingAs($admin)
            ->post(route('admin.tenant-cloner.preview'), $payload)
            ->assertOk()
            ->assertSee('Clone plan')
            ->assertSee('Replace mode can remove existing target tenant content for selected modules.');

        $this->actingAs($admin)
            ->post(route('admin.tenant-cloner.clone'), [...$payload, 'confirm' => '1'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $log = TenantCloneLog::latest('id')->firstOrFail();
        $this->assertSame(TenantCloneLog::STATUS_COMPLETED, $log->status);
        $this->assertSoftDeleted('pages', ['id' => $oldTargetPage->id]);

        $clonedPage = Page::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'About Us')
            ->firstOrFail();
        $this->assertSame('about-us-client-one', $clonedPage->slug);

        $this->assertDatabaseHas('page_blocks', [
            'tenant_id' => $target->id,
            'page_id' => $clonedPage->id,
            'title' => 'About Block',
        ]);

        $clonedCategory = BlogCategory::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('name', 'Updates')
            ->firstOrFail();
        $clonedBlog = Blog::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'Launch Post')
            ->firstOrFail();
        $this->assertSame($clonedCategory->id, $clonedBlog->blog_category_id);
        $this->assertSame('launch-post-client-one', $clonedBlog->slug);

        $clonedMenu = Menu::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('location', 'header')
            ->firstOrFail();
        $clonedPageItem = $clonedMenu->items()->withoutGlobalScope('tenant')->where('title', 'About')->firstOrFail();
        $clonedChildItem = $clonedMenu->items()->withoutGlobalScope('tenant')->where('title', 'Updates')->firstOrFail();
        $clonedBlogItem = $clonedMenu->items()->withoutGlobalScope('tenant')->where('title', 'Launch')->firstOrFail();
        $this->assertSame($clonedPage->id, $clonedPageItem->page_id);
        $this->assertSame($clonedPageItem->id, $clonedChildItem->parent_id);
        $this->assertSame($clonedCategory->id, $clonedChildItem->blog_category_id);
        $this->assertSame($clonedBlog->id, $clonedBlogItem->blog_id);

        $clonedFooterSection = FooterSection::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'Company')
            ->firstOrFail();
        $clonedFooterLink = FooterLink::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'About')
            ->firstOrFail();
        $this->assertSame($clonedFooterSection->id, $clonedFooterLink->footer_section_id);

        $clonedSeo = SeoPage::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('page_type', 'page')
            ->firstOrFail();
        $this->assertSame($clonedPage->id, $clonedSeo->related_id);
        $this->assertSame('/about-us-client-one', $clonedSeo->route_path);

        $this->assertSame(0, Lead::withoutGlobalScope('tenant')->where('tenant_id', $target->id)->count());
        $this->assertSame(0, ContactMessage::withoutGlobalScope('tenant')->where('tenant_id', $target->id)->count());
        $this->assertSame(0, NewsletterSubscriber::withoutGlobalScope('tenant')->where('tenant_id', $target->id)->count());

        $counts = $log->cloned_counts;
        $this->assertSame(1, $counts['pages']['pages']);
        $this->assertSame(1, $counts['pages']['page_blocks']);
        $this->assertSame(1, $counts['blog']['blog_categories']);
        $this->assertSame(1, $counts['blog']['blogs']);
        $this->assertNotSame($sourceData['page']->id, $clonedPage->id);
    }

    public function test_append_mode_keeps_existing_target_content(): void
    {
        $admin = User::factory()->create();
        [$source, $target] = $this->tenants();
        $this->sourceWebsiteData($source);
        $template = TenantTemplate::create([
            'name' => 'Append Template',
            'slug' => 'append-template',
            'source_tenant_id' => $source->id,
            'status' => true,
        ]);

        $payload = [
            'tenant_template_id' => $template->id,
            'target_tenant_id' => $target->id,
            'modules' => ['pages'],
            'clone_mode' => 'append',
            'media_mode' => 'reuse',
            'confirm' => '1',
        ];

        $this->actingAs($admin)->post(route('admin.tenant-cloner.clone'), $payload)->assertRedirect();
        $this->actingAs($admin)->post(route('admin.tenant-cloner.clone'), $payload)->assertRedirect();

        $pages = Page::withoutGlobalScope('tenant')
            ->where('tenant_id', $target->id)
            ->where('title', 'About Us')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('slug')
            ->all();

        $this->assertCount(2, $pages);
        $this->assertSame(['about-us-client-one', 'about-us-client-one-2'], $pages);
    }

    /** @return array{0: Tenant, 1: Tenant} */
    private function tenants(): array
    {
        $source = Tenant::create([
            'name' => 'Business Demo',
            'slug' => 'business-demo',
            'status' => Tenant::STATUS_ACTIVE,
            'is_demo' => true,
        ]);
        $target = Tenant::create([
            'name' => 'Client One',
            'slug' => 'client-one',
            'status' => Tenant::STATUS_ACTIVE,
            'is_demo' => true,
        ]);

        return [$source, $target];
    }

    /** @return array<string, mixed> */
    private function sourceWebsiteData(Tenant $source): array
    {
        $page = Page::create([
            'tenant_id' => $source->id,
            'title' => 'About Us',
            'slug' => 'about-us',
            'content' => 'About source content',
            'status' => true,
        ]);
        PageBlock::create([
            'tenant_id' => $source->id,
            'page_id' => $page->id,
            'title' => 'About Block',
            'type' => 'text',
            'content' => 'Block content',
            'status' => true,
        ]);

        $category = BlogCategory::create([
            'tenant_id' => $source->id,
            'name' => 'Updates',
            'slug' => 'updates',
            'status' => true,
        ]);
        $blog = Blog::create([
            'tenant_id' => $source->id,
            'blog_category_id' => $category->id,
            'title' => 'Launch Post',
            'slug' => 'launch-post',
            'content' => 'Launch content',
            'status' => true,
        ]);
        $service = Service::create([
            'tenant_id' => $source->id,
            'title' => 'Consulting',
            'slug' => 'consulting',
            'status' => true,
        ]);

        $menu = Menu::create([
            'tenant_id' => $source->id,
            'name' => 'Header',
            'location' => 'header',
            'status' => true,
        ]);
        $pageItem = $menu->items()->create([
            'tenant_id' => $source->id,
            'title' => 'About',
            'type' => 'page',
            'page_id' => $page->id,
            'status' => true,
        ]);
        $menu->items()->create([
            'tenant_id' => $source->id,
            'parent_id' => $pageItem->id,
            'title' => 'Updates',
            'type' => 'blog_category',
            'blog_category_id' => $category->id,
            'status' => true,
        ]);
        $menu->items()->create([
            'tenant_id' => $source->id,
            'title' => 'Launch',
            'type' => 'blog',
            'blog_id' => $blog->id,
            'status' => true,
        ]);

        $footerSection = FooterSection::create([
            'tenant_id' => $source->id,
            'title' => 'Company',
            'type' => 'links',
            'status' => true,
        ]);
        FooterLink::create([
            'tenant_id' => $source->id,
            'footer_section_id' => $footerSection->id,
            'title' => 'About',
            'url' => '/about-us',
            'status' => true,
        ]);

        SeoPage::create([
            'tenant_id' => $source->id,
            'page_type' => 'page',
            'related_id' => $page->id,
            'route_path' => '/about-us',
            'title' => 'About SEO',
            'status' => true,
        ]);

        Lead::create([
            'tenant_id' => $source->id,
            'name' => 'Private Lead',
            'email' => 'lead@example.test',
            'source' => 'manual',
            'status' => 'new',
            'priority' => 'medium',
            'status_active' => true,
        ]);
        ContactMessage::create([
            'tenant_id' => $source->id,
            'name' => 'Private Contact',
            'email' => 'contact@example.test',
            'message' => 'Private message',
        ]);
        NewsletterSubscriber::create([
            'tenant_id' => $source->id,
            'email' => 'subscriber@example.test',
            'source' => 'manual',
            'status' => 'subscribed',
            'status_active' => true,
        ]);

        return compact('page', 'category', 'blog', 'service', 'menu', 'footerSection');
    }
}
