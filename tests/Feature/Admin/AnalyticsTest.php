<?php

namespace Tests\Feature\Admin;

use App\Models\ContactMessage;
use App\Models\Lead;
use App\Models\NewsletterSubscriber;
use App\Models\PageView;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VisitorSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_tracking_endpoint_stores_page_views_and_sessions_safely(): void
    {
        $tenant = Tenant::where('slug', 'default')->firstOrFail();
        $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

        $this->withHeader('User-Agent', $userAgent)
            ->postJson(route('api.analytics.track'), [
                'url' => 'https://example.test/about?token=secret#section',
                'path' => '/about?token=secret',
                'page_title' => 'About Company',
                'referrer' => 'https://google.com/search?q=company&token=secret',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $session = VisitorSession::firstOrFail();
        $this->assertSame($tenant->id, $session->tenant_id);
        $this->assertSame('Chrome', $session->browser);
        $this->assertSame('Windows', $session->os);
        $this->assertSame('desktop', $session->device);
        $this->assertSame('/about', $session->landing_page);
        $this->assertSame(1, $session->refresh()->page_views);

        $pageView = PageView::firstOrFail();
        $this->assertSame('/about', $pageView->path);
        $this->assertStringNotContainsString('token=secret', (string) $pageView->url);
        $this->assertStringNotContainsString('token=secret', (string) $pageView->referrer);

        $this->withHeader('User-Agent', $userAgent)
            ->postJson(route('api.analytics.track'), [
                'url' => 'https://example.test/admin/dashboard',
                'path' => '/admin/dashboard',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->postJson(route('api.analytics.track'), ['url' => 'https://example.test'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame(1, PageView::count());
        $this->assertSame(1, VisitorSession::count());
    }

    public function test_admin_analytics_pages_render_and_tenant_conversion_counts_are_filtered(): void
    {
        $admin = User::factory()->create();
        $tenantA = Tenant::create([
            'name' => 'Tenant A',
            'slug' => 'tenant-a',
            'status' => Tenant::STATUS_ACTIVE,
            'is_demo' => true,
        ]);
        $tenantB = Tenant::create([
            'name' => 'Tenant B',
            'slug' => 'tenant-b',
            'status' => Tenant::STATUS_ACTIVE,
            'is_demo' => true,
        ]);

        $sessionA = VisitorSession::create([
            'tenant_id' => $tenantA->id,
            'session_id' => 'session-a',
            'visitor_hash' => 'hash-a',
            'landing_page' => '/',
            'last_page' => '/contact',
            'browser' => 'Chrome',
            'os' => 'Windows',
            'device' => 'desktop',
            'started_at' => now()->subDay(),
            'last_activity_at' => now(),
            'page_views' => 2,
        ]);
        PageView::create([
            'tenant_id' => $tenantA->id,
            'visitor_session_id' => $sessionA->id,
            'session_id' => 'session-a',
            'visitor_hash' => 'hash-a',
            'path' => '/contact',
            'page_title' => 'Contact',
            'referrer' => 'https://google.com/search',
            'browser' => 'Chrome',
            'os' => 'Windows',
            'device' => 'desktop',
            'viewed_at' => now()->subHour(),
        ]);

        $sessionB = VisitorSession::create([
            'tenant_id' => $tenantB->id,
            'session_id' => 'session-b',
            'visitor_hash' => 'hash-b',
            'landing_page' => '/services',
            'last_page' => '/services',
            'browser' => 'Safari',
            'os' => 'iOS',
            'device' => 'mobile',
            'started_at' => now()->subDay(),
            'last_activity_at' => now(),
            'page_views' => 1,
        ]);
        PageView::create([
            'tenant_id' => $tenantB->id,
            'visitor_session_id' => $sessionB->id,
            'session_id' => 'session-b',
            'visitor_hash' => 'hash-b',
            'path' => '/services',
            'page_title' => 'Services',
            'browser' => 'Safari',
            'os' => 'iOS',
            'device' => 'mobile',
            'viewed_at' => now()->subHour(),
        ]);

        Lead::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Lead A',
            'email' => 'lead-a@example.test',
            'source' => 'contact_form',
            'status' => 'new',
            'priority' => 'medium',
            'status_active' => true,
        ]);
        ContactMessage::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Contact A',
            'email' => 'contact-a@example.test',
            'message' => 'Hello',
        ]);
        NewsletterSubscriber::create([
            'tenant_id' => $tenantA->id,
            'email' => 'subscriber-a@example.test',
            'source' => 'manual',
            'status' => 'subscribed',
            'status_active' => true,
        ]);

        $this->get(route('admin.analytics.dashboard'))->assertRedirect(route('login'));

        $query = ['tenant_id' => $tenantA->id, 'range' => 'last_30_days'];
        $this->actingAs($admin)
            ->get(route('admin.analytics.dashboard', $query))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['total_visitors'] === 1
                && $stats['unique_visitors'] === 1
                && $stats['total_page_views'] === 1
                && $stats['conversions']['leads'] === 1
                && $stats['conversions']['contact_messages'] === 1
                && $stats['conversions']['newsletter_subscribers'] === 1);

        foreach ([
            'admin.analytics.visitors',
            'admin.analytics.page-views',
            'admin.analytics.top-pages',
            'admin.analytics.referrers',
            'admin.analytics.devices',
        ] as $routeName) {
            $this->actingAs($admin)->get(route($routeName, $query))->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('admin.analytics.dashboard', ['tenant_id' => 'all', 'range' => 'last_30_days']))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['total_visitors'] === 2 && $stats['total_page_views'] === 2);
    }
}
