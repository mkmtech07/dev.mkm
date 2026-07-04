<?php

namespace Tests\Feature\Admin;

use App\Models\FooterLink;
use App\Models\FooterSection;
use App\Models\Page;
use App\Models\User;
use App\Models\WebsiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPageGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_preview_and_generate_a_legal_page_as_a_cms_page(): void
    {
        WebsiteSetting::create([
            'site_name' => 'Billsoft Demo',
            'email' => 'support@example.com',
            'phone' => '+1 555 111 2222',
            'address' => '123 Market Street',
            'status' => true,
        ]);
        $admin = User::factory()->create();

        $payload = $this->payload([
            'status' => 'published',
            'add_to_footer' => '1',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.legal-pages.index'))
            ->assertOk()
            ->assertSee('Legal Page Generator');

        $this->actingAs($admin)
            ->post(route('admin.legal-pages.preview'), $payload)
            ->assertOk()
            ->assertSee('Information We Collect')
            ->assertSee('Confirm generate');

        $this->actingAs($admin)
            ->post(route('admin.legal-pages.store'), [...$payload, 'confirmed' => '1'])
            ->assertRedirect(route('admin.legal-pages.index'))
            ->assertSessionHas('success');

        $page = Page::query()->where('slug', 'privacy-policy')->firstOrFail();

        $this->assertSame('page', $page->page_type);
        $this->assertSame('legal:privacy_policy', $page->template);
        $this->assertTrue($page->status);
        $this->assertStringContainsString('This is a general template.', $page->content);

        $this->assertDatabaseHas('seo_pages', [
            'page_type' => 'page',
            'related_id' => $page->id,
            'route_path' => '/privacy-policy',
            'status' => true,
        ]);
        $this->assertDatabaseHas('footer_sections', ['title' => 'Legal', 'type' => 'links']);
        $this->assertDatabaseHas('footer_links', ['title' => 'Privacy Policy', 'url' => '/privacy-policy']);
        $this->assertDatabaseHas('activity_logs', ['module' => 'legal_pages', 'action' => 'generated']);

        $this->getJson(route('frontend.pages.show', ['slug' => 'privacy-policy']))
            ->assertOk()
            ->assertJsonPath('data.title', 'Privacy Policy');
    }

    public function test_draft_legal_pages_are_not_public_and_footer_links_are_not_duplicated(): void
    {
        $admin = User::factory()->create();
        $section = FooterSection::create(['title' => 'Legal', 'type' => 'links', 'status' => true]);
        FooterLink::create([
            'footer_section_id' => $section->id,
            'title' => 'Refund Policy',
            'url' => '/refund-policy',
            'status' => true,
        ]);

        $payload = $this->payload([
            'page_type' => 'refund_policy',
            'title' => 'Refund Policy',
            'slug' => 'refund-policy',
            'status' => 'draft',
            'add_to_footer' => '1',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.legal-pages.store'), [...$payload, 'confirmed' => '1'])
            ->assertRedirect(route('admin.legal-pages.index'));

        $page = Page::query()->where('slug', 'refund-policy')->firstOrFail();
        $this->assertFalse($page->status);
        $this->assertSame(1, FooterLink::query()->where('url', '/refund-policy')->count());

        $this->getJson(route('frontend.pages.show', ['slug' => 'refund-policy']))
            ->assertNotFound();

        $this->assertDatabaseHas('seo_pages', [
            'related_id' => $page->id,
            'route_path' => '/refund-policy',
            'status' => false,
        ]);
    }

    public function test_unsafe_html_is_rejected(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->from(route('admin.legal-pages.create'))
            ->post(route('admin.legal-pages.preview'), $this->payload([
                'content' => '<h2>Unsafe</h2><script>alert(1)</script>',
            ]))
            ->assertRedirect(route('admin.legal-pages.create'))
            ->assertSessionHasErrors('content');
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'page_type' => 'privacy_policy',
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
            'business_name' => 'Billsoft Demo',
            'website_url' => 'https://example.com',
            'contact_email' => 'support@example.com',
            'phone' => '+1 555 111 2222',
            'address' => '123 Market Street',
            'country' => 'United States',
            'state' => 'California',
            'effective_date' => '2026-07-02',
            'last_updated_date' => '2026-07-02',
            'status' => 'draft',
            'add_to_footer' => '0',
            'meta_title' => 'Privacy Policy - Billsoft Demo',
            'meta_description' => 'Read the privacy policy for Billsoft Demo.',
            'content' => '',
        ], $overrides);
    }
}
