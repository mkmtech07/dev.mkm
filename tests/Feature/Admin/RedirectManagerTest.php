<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Blog;
use App\Models\BrokenLink;
use App\Models\Page;
use App\Models\Portfolio;
use App\Models\PortfolioCategory;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RedirectManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_redirects_and_public_hits_are_counted(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.redirects.index'))
            ->assertOk()
            ->assertSee('Redirect Manager');

        $this->actingAs($admin)
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'source_path' => '/old-page/',
                'target_url' => '/new-page',
            ]))
            ->assertRedirect(route('admin.redirects.index'))
            ->assertSessionHasNoErrors();

        $redirect = Redirect::query()->where('source_path', '/old-page')->firstOrFail();

        $this->get('/old-page')
            ->assertStatus(301)
            ->assertRedirect('/new-page');

        $this->assertSame(1, $redirect->fresh()->hits_count);
        $this->assertNotNull($redirect->fresh()->last_hit_at);

        $this->actingAs($admin)
            ->post(route('admin.redirects.test', $redirect))
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->patch(route('admin.redirects.toggle-status', $redirect))
            ->assertSessionHas('success');

        $this->assertFalse($redirect->fresh()->is_active);

        $this->get('/old-page')
            ->assertNotFound();

        $this->assertDatabaseHas('broken_links', [
            'path' => '/old-page',
            'status' => BrokenLink::STATUS_OPEN,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'source_path' => '/temporary-page',
                'target_url' => '/current-page',
                'status_code' => 302,
            ]))
            ->assertSessionHasNoErrors();

        $this->get('/temporary-page')
            ->assertStatus(302)
            ->assertRedirect('/current-page');

        $this->actingAs($admin)
            ->delete(route('admin.redirects.destroy', $redirect->fresh()))
            ->assertRedirect(route('admin.redirects.index'));

        $this->assertSoftDeleted($redirect);
        $this->assertDatabaseHas('activity_logs', ['module' => 'redirects', 'action' => 'delete']);
    }

    public function test_redirect_validation_blocks_private_paths_external_sources_and_loops(): void
    {
        $admin = User::factory()->create();

        Redirect::create($this->redirectRecord([
            'source_path' => '/a',
            'target_url' => '/b',
        ]));

        $this->actingAs($admin)
            ->from(route('admin.redirects.create'))
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'source_path' => '/b',
                'target_url' => '/a',
            ]))
            ->assertRedirect(route('admin.redirects.create'))
            ->assertSessionHasErrors('target_url');

        $this->actingAs($admin)
            ->from(route('admin.redirects.create'))
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'source_path' => '/admin/old',
                'target_url' => '/new',
            ]))
            ->assertSessionHasErrors('source_path');

        $this->actingAs($admin)
            ->from(route('admin.redirects.create'))
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'source_path' => 'https://example.com/old',
                'target_url' => '/new',
            ]))
            ->assertSessionHasErrors('source_path');

        $this->actingAs($admin)
            ->from(route('admin.redirects.create'))
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'source_path' => '/external',
                'target_url' => 'https://example.org/new',
            ]))
            ->assertSessionHasErrors('allow_external_target');

        $this->actingAs($admin)
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'source_path' => '/external',
                'target_url' => 'https://example.org/new?token=secret&ref=ok',
                'allow_external_target' => '1',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('redirects', [
            'source_path' => '/external',
            'target_url' => 'https://example.org/new?ref=ok',
        ]);
    }

    public function test_public_missing_pages_and_blog_posts_are_logged_safely(): void
    {
        $this->withHeader('referer', 'https://example.com/source?token=secret')
            ->getJson(route('frontend.pages.show', ['slug' => 'missing-page']))
            ->assertNotFound();

        $this->getJson(route('frontend.pages.show', ['slug' => 'missing-page']))
            ->assertNotFound();

        $brokenLink = BrokenLink::query()->where('path', '/missing-page')->firstOrFail();
        $this->assertSame(2, $brokenLink->hits_count);
        $this->assertSame('https://example.com/source', $brokenLink->referrer);

        $this->getJson(route('frontend.blogs.show', ['slug' => 'missing-post']))
            ->assertNotFound();

        $this->assertDatabaseHas('broken_links', [
            'path' => '/blog/missing-post',
            'status' => BrokenLink::STATUS_OPEN,
        ]);

        $this->get('/admin/not-a-real-page')->assertNotFound();
        $this->assertDatabaseMissing('broken_links', ['path' => '/admin/not-a-real-page']);
    }

    public function test_public_fallback_serves_known_spa_routes_and_logs_true_broken_paths(): void
    {
        Page::create($this->pageData([
            'title' => 'Real Page',
            'slug' => 'real-page',
        ]));

        $blog = Blog::create($this->blogData([
            'title' => 'Real Blog',
            'slug' => 'real-blog',
        ]));

        $category = PortfolioCategory::create([
            'name' => 'Websites',
            'slug' => 'websites',
            'status' => true,
            'sort_order' => 1,
        ]);

        Portfolio::create($this->portfolioData([
            'portfolio_category_id' => $category->id,
            'title' => 'Real Portfolio',
            'slug' => 'real-portfolio',
        ]));

        $this->get('/about')->assertOk()->assertSee('frontend-app');
        $this->get('/real-page')->assertOk()->assertSee('frontend-app');
        $this->get('/blog/'.$blog->slug)->assertOk()->assertSee('frontend-app');
        $this->get('/portfolio')->assertOk()->assertSee('frontend-app');
        $this->get('/portfolio/category/'.$category->slug)->assertOk()->assertSee('frontend-app');
        $this->get('/portfolio/real-portfolio')->assertOk()->assertSee('frontend-app');

        $this->withHeader('referer', 'https://example.com/source?token=secret')
            ->get('/missing-direct-page?token=secret')
            ->assertNotFound();

        $this->assertDatabaseHas('broken_links', [
            'path' => '/missing-direct-page',
            'referrer' => 'https://example.com/source',
            'status' => BrokenLink::STATUS_OPEN,
        ]);

        $this->get('/api/missing-direct-page')->assertNotFound();
        $this->assertDatabaseMissing('broken_links', ['path' => '/api/missing-direct-page']);
    }

    public function test_admin_can_create_redirect_from_broken_link(): void
    {
        $admin = User::factory()->create();
        $brokenLink = BrokenLink::create([
            'path' => '/old-service',
            'full_url' => 'https://example.com/old-service',
            'hits_count' => 4,
            'status' => BrokenLink::STATUS_OPEN,
            'last_seen_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.broken-links.create-redirect', $brokenLink))
            ->assertRedirect(route('admin.redirects.create', ['broken_link_id' => $brokenLink->id]));

        $this->actingAs($admin)
            ->post(route('admin.redirects.store'), $this->redirectPayload([
                'broken_link_id' => $brokenLink->id,
                'source_path' => '/old-service',
                'target_url' => '/services/website-development',
                'type' => Redirect::TYPE_BROKEN_LINK_FIX,
            ]))
            ->assertRedirect(route('admin.redirects.index'))
            ->assertSessionHasNoErrors();

        $redirect = Redirect::query()->where('source_path', '/old-service')->firstOrFail();
        $brokenLink->refresh();

        $this->assertSame(BrokenLink::STATUS_FIXED, $brokenLink->status);
        $this->assertSame($redirect->id, $brokenLink->fixed_redirect_id);
        $this->assertDatabaseHas('activity_logs', ['module' => 'broken_links', 'action' => 'fixed']);
    }

    public function test_page_blog_and_service_slug_changes_create_redirects(): void
    {
        $admin = User::factory()->create();
        $page = Page::create($this->pageData([
            'title' => 'Old Page',
            'slug' => 'old-page',
        ]));
        $blog = Blog::create($this->blogData([
            'title' => 'Old Blog',
            'slug' => 'old-blog',
        ]));
        $service = Service::create($this->serviceData([
            'title' => 'Old Service',
            'slug' => 'old-service',
        ]));

        $this->actingAs($admin)
            ->put(route('admin.pages.update', $page), $this->pageData([
                'title' => 'New Page',
                'slug' => 'new-page',
            ]))
            ->assertRedirect(route('admin.pages.index'));

        $this->actingAs($admin)
            ->put(route('admin.blogs.update', $blog), $this->blogData([
                'title' => 'New Blog',
                'slug' => 'new-blog',
            ]))
            ->assertRedirect(route('admin.blogs.index'));

        $this->actingAs($admin)
            ->put(route('admin.services.update', $service), $this->serviceData([
                'title' => 'New Service',
                'slug' => 'new-service',
            ]))
            ->assertRedirect(route('admin.services.index'));

        $this->assertDatabaseHas('redirects', [
            'source_path' => '/old-page',
            'target_url' => '/new-page',
            'type' => Redirect::TYPE_PAGE_SLUG_CHANGE,
        ]);
        $this->assertDatabaseHas('redirects', [
            'source_path' => '/blog/old-blog',
            'target_url' => '/blog/new-blog',
            'type' => Redirect::TYPE_BLOG_SLUG_CHANGE,
        ]);
        $this->assertDatabaseHas('redirects', [
            'source_path' => '/services/old-service',
            'target_url' => '/services/new-service',
            'type' => Redirect::TYPE_SERVICE_SLUG_CHANGE,
        ]);

        $this->assertSame(3, ActivityLog::query()->where('module', 'redirects')->where('action', 'create')->count());
    }

    /** @return array<string, mixed> */
    private function redirectPayload(array $overrides = []): array
    {
        return array_merge([
            'source_path' => '/old',
            'target_url' => '/new',
            'status_code' => 301,
            'type' => Redirect::TYPE_MANUAL,
            'description' => 'Move old URL to the current page.',
            'is_active' => '1',
            'allow_external_target' => '0',
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function redirectRecord(array $overrides = []): array
    {
        return array_merge([
            'source_path' => '/old',
            'target_url' => '/new',
            'status_code' => 301,
            'type' => Redirect::TYPE_MANUAL,
            'is_active' => true,
            'hits_count' => 0,
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function pageData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
            'meta_title' => 'Privacy Policy',
            'meta_description' => 'How we collect and use information.',
            'content' => '<h2>Your privacy</h2><p>We respect your privacy.</p>',
            'page_type' => 'default',
            'template' => 'default',
            'status' => true,
            'show_in_menu' => false,
            'sort_order' => 10,
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function blogData(array $overrides = []): array
    {
        return array_merge([
            'blog_category_id' => null,
            'title' => 'Simpler Business Reporting',
            'slug' => 'simpler-business-reporting',
            'excerpt' => 'A practical approach to useful business reports.',
            'content' => '<h2>Start with the goal</h2><p>Useful reports answer clear questions.</p>',
            'author' => 'Billsoft Editorial',
            'publish_at' => now()->subHour(),
            'is_featured' => false,
            'status' => true,
            'views' => 0,
            'meta_title' => 'Simpler Business Reporting Guide',
            'meta_description' => 'Learn how to build simpler and more useful business reports.',
            'canonical_url' => 'https://example.com/blog/simpler-business-reporting',
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function serviceData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Billing Solutions',
            'slug' => 'billing-solutions',
            'short_description' => 'Fast, accurate invoicing for everyday operations.',
            'description' => 'A complete billing solution for growing businesses.',
            'icon' => '01',
            'status' => true,
            'sort_order' => 10,
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function portfolioData(array $overrides = []): array
    {
        return array_merge([
            'portfolio_category_id' => null,
            'title' => 'Billing Software Launch',
            'slug' => 'billing-software-launch',
            'client_name' => 'Acme Traders',
            'business_name' => 'Acme Traders',
            'business_type' => 'Retail',
            'project_type' => 'billing_software',
            'short_description' => 'A billing workflow launch for a growing retail team.',
            'description' => 'Built and launched a billing workflow.',
            'features' => [],
            'technologies' => [],
            'services_delivered' => [],
            'is_featured' => false,
            'status' => 'published',
            'sort_order' => 10,
        ], $overrides);
    }
}
