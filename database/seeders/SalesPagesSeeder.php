<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\SeoPage;
use App\Models\Tenant;
use App\Services\MenuCacheService;
use App\Services\SeoManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class SalesPagesSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('pages') || ! Schema::hasTable('page_blocks')) {
            return;
        }

        $pages = [];
        foreach ($this->pageDefinitions() as $definition) {
            $page = $this->upsertPage($definition['page']);
            $this->upsertBlocks($page, $definition['blocks']);
            $this->upsertSeo($page, $definition['seo']);
            $pages[$page->slug] = $page;
        }

        $this->seedMenuItems($pages);

        app(SeoManager::class)->forgetSitemapCache();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pageDefinitions(): array
    {
        return [
            [
                'page' => [
                    'title' => 'Website, CMS and Billing Software',
                    'slug' => 'product',
                    'meta_title' => 'Professional Website & CMS Development Services',
                    'meta_description' => 'Affordable website, CMS, admin panel, ecommerce, billing software, demo setup, SEO, and maintenance services for local businesses.',
                    'content' => '<p>Professional website, CMS and billing software services for growing businesses.</p>',
                    'page_type' => 'landing',
                    'template' => 'default',
                    'status' => true,
                    'show_in_menu' => true,
                    'sort_order' => 10,
                ],
                'seo' => [
                    'meta_title' => 'Professional Website & CMS Development Services',
                    'meta_description' => 'Get a modern business website with admin panel, SEO, enquiry system, demo setup, and business-ready features.',
                    'meta_keywords' => 'website development, cms development, billing software, ecommerce website, admin panel',
                    'priority' => 0.9,
                ],
                'blocks' => [
                    [
                        'block_key' => 'sales-hero',
                        'type' => 'hero',
                        'title' => 'Professional Website, CMS & Billing Software for Your Business',
                        'subtitle' => 'Website, CMS and software services',
                        'content' => '<p>Get a modern website with admin panel, SEO, enquiry system, demo setup, and business-ready features.</p>',
                        'image' => 'assets/demo-placeholders/hero.svg',
                        'button_text' => 'Book Free Demo',
                        'button_url' => '/book-demo',
                        'secondary_button_text' => 'View Pricing',
                        'secondary_button_url' => '/pricing',
                        'background_color' => '#0d1b2a',
                        'sort_order' => 10,
                    ],
                    [
                        'block_key' => 'sales-features',
                        'type' => 'features',
                        'title' => 'Everything your business website needs',
                        'subtitle' => 'Business-ready features',
                        'content' => '<p>Launch with a practical setup that is easy to manage after delivery.</p>',
                        'settings' => ['items' => [
                            $this->feature('Admin panel editing', 'Update pages, services, gallery, FAQs, blogs, menus, and footer content without developer help.', 'bi bi-window-sidebar'),
                            $this->feature('SEO-ready pages', 'Meta titles, descriptions, sitemap, robots file, schema support, and page-level SEO controls.', 'bi bi-search'),
                            $this->feature('Lead enquiry system', 'Capture customer enquiries, track follow-ups, add notes, and manage lead status from admin.', 'bi bi-person-lines-fill'),
                            $this->feature('Mobile responsive design', 'Clean Bootstrap 5 layouts that work well on phones, tablets, and desktops.', 'bi bi-phone'),
                            $this->feature('Client demo setup', 'Prepare demo websites for different business types before final delivery.', 'bi bi-display'),
                            $this->feature('Maintenance support', 'Regular updates, backups, small content changes, and technical support plans.', 'bi bi-tools'),
                        ]],
                        'sort_order' => 20,
                    ],
                    [
                        'block_key' => 'sales-services',
                        'type' => 'features',
                        'title' => 'Services you can sell from one CMS',
                        'subtitle' => 'Service packages',
                        'content' => '<p>Offer practical website and software packages to local shops, schools, clinics, restaurants, and service providers.</p>',
                        'background_color' => '#ffffff',
                        'settings' => ['items' => [
                            $this->feature('Business Website', 'Professional website with admin panel to manage your content.', 'bi bi-building'),
                            $this->feature('Ecommerce Website', 'Product showcase and enquiry-based ecommerce solution.', 'bi bi-bag-check'),
                            $this->feature('Billing Software', 'Simple billing and inventory software for retail and wholesale.', 'bi bi-receipt'),
                            $this->feature('Custom CMS', 'Fully dynamic admin panel for your business website.', 'bi bi-layout-text-window-reverse'),
                            $this->feature('Admin Panel Website', 'Secure dashboard for managing business content and records.', 'bi bi-speedometer2'),
                            $this->feature('Website Maintenance', 'Regular update, backup, and support for your website.', 'bi bi-shield-check'),
                        ]],
                        'sort_order' => 30,
                    ],
                    [
                        'block_key' => 'sales-why',
                        'type' => 'text',
                        'title' => 'Why choose this CMS approach',
                        'subtitle' => 'Affordable, clear and practical',
                        'content' => '<p>You get a professional website that can grow with your business. Start with essential pages, then add gallery, testimonials, blogs, newsletter, SEO, demo setup, and lead tracking when needed. The focus is simple: clear content, fast communication, and a website your team can actually manage.</p>',
                        'sort_order' => 40,
                    ],
                    [
                        'block_key' => 'sales-cms-features',
                        'type' => 'features',
                        'title' => 'CMS features included',
                        'subtitle' => 'Admin panel capabilities',
                        'settings' => ['items' => [
                            $this->feature('Pages and page builder', 'Create landing pages and reusable content sections.', 'bi bi-file-earmark-richtext'),
                            $this->feature('Menu and footer builder', 'Control navigation, footer sections, links, and social profiles.', 'bi bi-list-columns'),
                            $this->feature('Media library', 'Manage images and reusable public assets from admin.', 'bi bi-images'),
                            $this->feature('Theme customizer', 'Update colors, logos, typography, and public branding.', 'bi bi-palette'),
                            $this->feature('Newsletter and email tools', 'Capture subscribers and use existing email automation settings.', 'bi bi-envelope-paper'),
                            $this->feature('Backup and restore', 'Keep safer content backups and restore records when needed.', 'bi bi-cloud-arrow-up'),
                        ]],
                        'sort_order' => 50,
                    ],
                    [
                        'block_key' => 'sales-demo-preview',
                        'type' => 'features',
                        'title' => 'Demo previews for faster decisions',
                        'subtitle' => 'Show before you sell',
                        'content' => '<p>Use ready demo styles to help clients understand how their own business website can look and work.</p>',
                        'settings' => [
                            'card_variant' => 'demo_showcase',
                            'items' => array_slice($this->demoItems(), 0, 3),
                        ],
                        'background_color' => '#f8f9fa',
                        'sort_order' => 60,
                    ],
                    [
                        'block_key' => 'sales-pricing-preview',
                        'type' => 'pricing',
                        'title' => 'Simple starting packages',
                        'subtitle' => 'Pricing preview',
                        'content' => '<p>Choose a starting package and adjust scope after the free demo discussion.</p>',
                        'settings' => ['plans' => array_slice($this->websitePackages(), 0, 3)],
                        'sort_order' => 70,
                    ],
                    [
                        'block_key' => 'sales-testimonials',
                        'type' => 'testimonials',
                        'title' => 'Client-friendly, approval-friendly',
                        'subtitle' => 'Testimonials',
                        'content' => '<p>Use your CMS testimonials here, or replace this block with client-specific proof later.</p>',
                        'sort_order' => 80,
                    ],
                    [
                        'block_key' => 'sales-faq',
                        'type' => 'custom_html',
                        'title' => 'Frequently asked questions',
                        'content' => $this->faqHtml('sales-faq'),
                        'background_color' => '#f8f9fa',
                        'sort_order' => 90,
                    ],
                    [
                        'block_key' => 'sales-final-cta',
                        'type' => 'cta',
                        'title' => 'Ready to see a demo for your business?',
                        'subtitle' => 'Free demo consultation',
                        'content' => '<p>Share your requirement and get a practical website or software demo plan.</p>',
                        'button_text' => 'Book Free Demo',
                        'button_url' => '/book-demo',
                        'secondary_button_text' => 'View Pricing',
                        'secondary_button_url' => '/pricing',
                        'settings' => ['show_contact_ctas' => true],
                        'sort_order' => 100,
                    ],
                ],
            ],
            [
                'page' => [
                    'title' => 'Website Development Pricing',
                    'slug' => 'pricing',
                    'meta_title' => 'Website Development Pricing',
                    'meta_description' => 'Starter, business, CMS, admin panel, and website maintenance pricing for small businesses.',
                    'content' => '<p>Editable website development and maintenance pricing packages.</p>',
                    'page_type' => 'pricing',
                    'template' => 'default',
                    'status' => true,
                    'show_in_menu' => true,
                    'sort_order' => 20,
                ],
                'seo' => [
                    'meta_title' => 'Website Development Pricing',
                    'meta_description' => 'Compare Starter Website, Business Website, CMS + Admin Panel, and monthly maintenance packages.',
                    'meta_keywords' => 'website pricing, cms package, business website cost, website maintenance',
                    'priority' => 0.9,
                ],
                'blocks' => [
                    [
                        'block_key' => 'pricing-hero',
                        'type' => 'hero',
                        'title' => 'Website and CMS pricing that is easy to understand',
                        'subtitle' => 'Affordable packages',
                        'content' => '<p>Start with a clear package, review the demo, then finalize the exact scope before delivery.</p>',
                        'button_text' => 'Book Free Demo',
                        'button_url' => '/book-demo',
                        'secondary_button_text' => 'View Demos',
                        'secondary_button_url' => '/demos',
                        'background_color' => '#102a43',
                        'sort_order' => 10,
                    ],
                    [
                        'block_key' => 'pricing-packages',
                        'type' => 'pricing',
                        'title' => 'Website development packages',
                        'subtitle' => 'One-time project pricing',
                        'content' => '<p>Prices are editable from this page block settings. Final quote depends on exact pages, integrations, and content readiness.</p>',
                        'settings' => ['plans' => $this->websitePackages()],
                        'sort_order' => 20,
                    ],
                    [
                        'block_key' => 'maintenance-packages',
                        'type' => 'pricing',
                        'title' => 'Monthly maintenance',
                        'subtitle' => 'Optional support plans',
                        'content' => '<p>Keep your website updated, backed up, and supported after launch.</p>',
                        'settings' => ['plans' => $this->maintenancePackages()],
                        'background_color' => '#f8f9fa',
                        'sort_order' => 30,
                    ],
                    [
                        'block_key' => 'proposal-section',
                        'type' => 'custom_html',
                        'title' => 'Proposal details',
                        'content' => $this->proposalHtml(),
                        'sort_order' => 40,
                    ],
                    [
                        'block_key' => 'pricing-final-cta',
                        'type' => 'cta',
                        'title' => 'Need a custom quote?',
                        'subtitle' => 'Discuss your exact requirement',
                        'content' => '<p>Send your business type, requirement, budget, and preferred demo style. We will suggest the right package.</p>',
                        'button_text' => 'Request Demo',
                        'button_url' => '/book-demo',
                        'secondary_button_text' => 'View Product Page',
                        'secondary_button_url' => '/product',
                        'settings' => ['show_contact_ctas' => true],
                        'sort_order' => 50,
                    ],
                ],
            ],
            [
                'page' => [
                    'title' => 'Website Demo Showcase',
                    'slug' => 'demos',
                    'meta_title' => 'Website Demo Showcase',
                    'meta_description' => 'Preview business, software company, restaurant, clinic, school, and portfolio website demo ideas.',
                    'content' => '<p>Demo showcase for different business website styles.</p>',
                    'page_type' => 'showcase',
                    'template' => 'default',
                    'status' => true,
                    'show_in_menu' => true,
                    'sort_order' => 30,
                ],
                'seo' => [
                    'meta_title' => 'Website Demo Showcase',
                    'meta_description' => 'Explore demo website layouts for business, software, restaurant, clinic, school, and portfolio clients.',
                    'meta_keywords' => 'website demos, business website demo, clinic website demo, school website demo',
                    'priority' => 0.8,
                ],
                'blocks' => [
                    [
                        'block_key' => 'demos-hero',
                        'type' => 'hero',
                        'title' => 'Demo showcase for local business websites',
                        'subtitle' => 'Preview before you decide',
                        'content' => '<p>Choose a demo style, request a walkthrough, and see how the CMS can be adapted for your business.</p>',
                        'button_text' => 'Book Demo',
                        'button_url' => '/book-demo',
                        'secondary_button_text' => 'View Pricing',
                        'secondary_button_url' => '/pricing',
                        'background_color' => '#1f2937',
                        'sort_order' => 10,
                    ],
                    [
                        'block_key' => 'demo-cards',
                        'type' => 'features',
                        'title' => 'Available demo styles',
                        'subtitle' => 'Demo cards',
                        'content' => '<p>Each demo can be adjusted with your business name, services, photos, contact details, and SEO content.</p>',
                        'settings' => [
                            'card_variant' => 'demo_showcase',
                            'items' => $this->demoItems(),
                        ],
                        'sort_order' => 20,
                    ],
                    [
                        'block_key' => 'demo-process',
                        'type' => 'text',
                        'title' => 'How demo approval works',
                        'subtitle' => 'Simple and clear',
                        'content' => '<p>First we understand your business type and requirement. Then we show a suitable demo, note changes, update content, and confirm the final delivery plan. This helps avoid confusion and makes approval faster.</p>',
                        'background_color' => '#f8f9fa',
                        'sort_order' => 30,
                    ],
                    [
                        'block_key' => 'demos-final-cta',
                        'type' => 'cta',
                        'title' => 'Want a demo for your own business?',
                        'subtitle' => 'Free demo request',
                        'content' => '<p>Tell us your business type and preferred demo. We will guide you to the best starting layout.</p>',
                        'button_text' => 'Book Free Demo',
                        'button_url' => '/book-demo',
                        'secondary_button_text' => 'View Packages',
                        'secondary_button_url' => '/pricing',
                        'settings' => ['show_contact_ctas' => true],
                        'sort_order' => 40,
                    ],
                ],
            ],
            [
                'page' => [
                    'title' => 'Book a Free Website Demo',
                    'slug' => 'book-demo',
                    'meta_title' => 'Book a Free Website Demo',
                    'meta_description' => 'Request a free website, CMS, billing software, ecommerce, or maintenance demo for your business.',
                    'content' => '<p>Request a free demo for your business website or software requirement.</p>',
                    'page_type' => 'lead',
                    'template' => 'default',
                    'status' => true,
                    'show_in_menu' => true,
                    'sort_order' => 40,
                ],
                'seo' => [
                    'meta_title' => 'Book a Free Website Demo',
                    'meta_description' => 'Submit your business details and request a free website, CMS, billing software, or maintenance demo.',
                    'meta_keywords' => 'book website demo, request cms demo, website enquiry, free demo',
                    'priority' => 0.9,
                ],
                'blocks' => [
                    [
                        'block_key' => 'book-demo-hero',
                        'type' => 'hero',
                        'title' => 'Book a free demo for your website or software',
                        'subtitle' => 'Request demo',
                        'content' => '<p>Share your requirement and we will show a practical demo option for your business.</p>',
                        'button_text' => 'View Pricing',
                        'button_url' => '/pricing',
                        'secondary_button_text' => 'View Demos',
                        'secondary_button_url' => '/demos',
                        'background_color' => '#123524',
                        'sort_order' => 10,
                    ],
                    [
                        'block_key' => 'book-demo-form',
                        'type' => 'contact_form',
                        'title' => 'Request your free demo',
                        'subtitle' => 'Tell us what you need',
                        'content' => '<p>Fill the form and your request will be saved in the lead system. We will contact you with a suitable demo and next steps.</p>',
                        'settings' => [
                            'form_type' => 'demo_request',
                            'submit_text' => 'Submit Demo Request',
                            'requirements' => $this->requirements(),
                            'business_types' => $this->businessTypes(),
                            'demo_types' => $this->demoTypeLabels(),
                        ],
                        'sort_order' => 20,
                    ],
                    [
                        'block_key' => 'book-demo-terms',
                        'type' => 'custom_html',
                        'title' => 'Terms',
                        'content' => $this->demoTermsHtml(),
                        'background_color' => '#f8f9fa',
                        'sort_order' => 30,
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function upsertPage(array $data): Page
    {
        $page = Page::withTrashed()->firstOrNew(['slug' => $data['slug']]);
        $page->fill($data);
        $page->deleted_at = null;
        $page->save();

        return $page;
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     */
    private function upsertBlocks(Page $page, array $blocks): void
    {
        foreach ($blocks as $index => $data) {
            $block = PageBlock::withTrashed()->firstOrNew([
                'page_id' => $page->id,
                'block_key' => $data['block_key'],
            ]);

            $block->fill([
                'page_id' => $page->id,
                'title' => $data['title'] ?? null,
                'subtitle' => $data['subtitle'] ?? null,
                'block_key' => $data['block_key'],
                'type' => $data['type'],
                'content' => $data['content'] ?? null,
                'image' => $data['image'] ?? null,
                'background_image' => $data['background_image'] ?? null,
                'button_text' => $data['button_text'] ?? null,
                'button_url' => $data['button_url'] ?? null,
                'secondary_button_text' => $data['secondary_button_text'] ?? null,
                'secondary_button_url' => $data['secondary_button_url'] ?? null,
                'background_color' => $data['background_color'] ?? null,
                'text_color' => $data['text_color'] ?? null,
                'settings' => $data['settings'] ?? null,
                'status' => $data['status'] ?? true,
                'sort_order' => $data['sort_order'] ?? (($index + 1) * 10),
            ]);
            $block->deleted_at = null;
            $block->save();
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function upsertSeo(Page $page, array $data): void
    {
        if (! Schema::hasTable('seo_pages')) {
            return;
        }

        $seo = SeoPage::withTrashed()->firstOrNew(['route_path' => '/'.$page->slug]);
        $seo->fill([
            'page_key' => 'sales_'.$page->slug,
            'page_type' => 'page',
            'related_id' => $page->id,
            'route_path' => '/'.$page->slug,
            'title' => $page->title,
            'meta_title' => $data['meta_title'],
            'meta_description' => $data['meta_description'],
            'meta_keywords' => $data['meta_keywords'] ?? null,
            'canonical_url' => null,
            'og_title' => $data['meta_title'],
            'og_description' => $data['meta_description'],
            'robots_index' => true,
            'robots_follow' => true,
            'priority' => $data['priority'] ?? 0.8,
            'change_frequency' => 'weekly',
            'status' => true,
        ]);
        $seo->deleted_at = null;
        $seo->save();
    }

    /**
     * @param array<string, Page> $pages
     */
    private function seedMenuItems(array $pages): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $coreLinks = [
            ['title' => 'Home', 'type' => 'custom_url', 'url' => '/', 'sort_order' => 10],
            ['title' => 'About', 'type' => 'custom_url', 'url' => '/about', 'sort_order' => 20],
            ['title' => 'Services', 'type' => 'custom_url', 'url' => '/services', 'sort_order' => 30],
            ['title' => 'Gallery', 'type' => 'custom_url', 'url' => '/gallery', 'sort_order' => 40],
            ['title' => 'Blog', 'type' => 'custom_url', 'url' => '/blog', 'sort_order' => 50],
            ['title' => 'Contact', 'type' => 'custom_url', 'url' => '/contact', 'sort_order' => 60],
        ];
        $salesLinks = [
            ['title' => 'Website Services', 'type' => 'page', 'page' => 'product', 'sort_order' => 70],
            ['title' => 'Pricing', 'type' => 'page', 'page' => 'pricing', 'sort_order' => 80],
            ['title' => 'Demos', 'type' => 'page', 'page' => 'demos', 'sort_order' => 90],
            ['title' => 'Book Demo', 'type' => 'page', 'page' => 'book-demo', 'sort_order' => 100],
        ];

        foreach (['header', 'footer'] as $location) {
            $createdMenu = false;
            $menu = Menu::query()
                ->where('location', $location)
                ->active()
                ->latest('updated_at')
                ->latest('id')
                ->first();

            if (! $menu) {
                $menu = Menu::create([
                    'name' => $location === 'header' ? 'Sales Header Menu' : 'Sales Footer Menu',
                    'location' => $location,
                    'status' => true,
                ]);
                $createdMenu = true;
            }

            $links = $createdMenu || str_starts_with((string) $menu->name, 'Sales ')
                ? [...$coreLinks, ...$salesLinks]
                : $salesLinks;

            foreach ($links as $link) {
                $isPageLink = $link['type'] === 'page';
                $page = $isPageLink ? ($pages[$link['page']] ?? null) : null;
                if ($isPageLink && ! $page) {
                    continue;
                }

                $item = $isPageLink
                    ? MenuItem::withTrashed()->firstOrNew([
                        'menu_id' => $menu->id,
                        'page_id' => $page->id,
                        'type' => 'page',
                    ])
                    : MenuItem::withTrashed()->firstOrNew([
                        'menu_id' => $menu->id,
                        'type' => 'custom_url',
                        'url' => $link['url'],
                    ]);

                $item->fill([
                    'menu_id' => $menu->id,
                    'parent_id' => null,
                    'title' => $link['title'],
                    'type' => $link['type'],
                    'page_id' => $page?->id,
                    'url' => $isPageLink ? null : $link['url'],
                    'target' => '_self',
                    'sort_order' => $link['sort_order'],
                    'status' => true,
                ]);
                $item->deleted_at = null;
                $item->save();
            }

            app(MenuCacheService::class)->forget($location);
        }
    }

    /**
     * @return array<string, string>
     */
    private function feature(string $title, string $description, string $icon): array
    {
        return compact('title', 'description', 'icon');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function websitePackages(): array
    {
        return [
            [
                'name' => 'Starter Website Package',
                'price' => 'Rs. 4,999 - Rs. 7,999',
                'features' => [
                    '5 pages website',
                    'Mobile responsive design',
                    'Contact form',
                    'Basic SEO',
                    'Admin panel basic content edit',
                    '7 days support',
                ],
                'button_text' => 'Book Starter Demo',
                'button_url' => '/book-demo',
            ],
            [
                'name' => 'Business Website Package',
                'price' => 'Rs. 9,999 - Rs. 14,999',
                'features' => [
                    '10 pages website',
                    'Dynamic admin panel',
                    'Services, gallery, testimonials, FAQ',
                    'Lead enquiry system',
                    'SEO setup',
                    'WhatsApp/contact CTA',
                    '15 days support',
                ],
                'button_text' => 'Book Business Demo',
                'button_url' => '/book-demo',
            ],
            [
                'name' => 'CMS + Admin Panel Package',
                'price' => 'Rs. 19,999 - Rs. 49,999',
                'features' => [
                    'Full dynamic CMS',
                    'Menu/footer/page builder',
                    'Media library',
                    'SEO tools',
                    'Lead management',
                    'Newsletter',
                    'Backup/export/import',
                    'Client demo system',
                    '30 days support',
                ],
                'button_text' => 'Discuss CMS Package',
                'button_url' => '/book-demo',
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function maintenancePackages(): array
    {
        return [
            [
                'name' => 'Basic Maintenance',
                'price' => 'Rs. 499/month',
                'features' => ['Small content updates', 'Basic uptime checks', 'Monthly backup', 'Email support'],
                'button_text' => 'Request Basic Plan',
                'button_url' => '/book-demo',
            ],
            [
                'name' => 'Standard Maintenance',
                'price' => 'Rs. 999/month',
                'features' => ['Content updates', 'Plugin/security review', 'Backup support', 'Priority phone/WhatsApp support'],
                'button_text' => 'Request Standard Plan',
                'button_url' => '/book-demo',
            ],
            [
                'name' => 'Premium Maintenance',
                'price' => 'Rs. 1,999/month',
                'features' => ['Regular improvements', 'Backup and restore help', 'SEO/content assistance', 'Priority support'],
                'button_text' => 'Request Premium Plan',
                'button_url' => '/book-demo',
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function demoItems(): array
    {
        return [
            $this->demoItem('business', 'Business Website Demo', 'A clear service website for shops, consultants, agencies, and local companies.'),
            $this->demoItem('software', 'Software Company Demo', 'A product and service website for software, billing, SaaS, and IT service businesses.'),
            $this->demoItem('restaurant', 'Restaurant Demo', 'Menu highlights, gallery, catering details, reservation CTA, and local SEO content.'),
            $this->demoItem('clinic', 'Clinic Demo', 'Doctor, services, appointment enquiry, healthcare FAQ, and patient-friendly content.'),
            $this->demoItem('school', 'School Demo', 'Admissions, classes, facilities, notices, teachers, and parent enquiry sections.'),
            $this->demoItem('portfolio', 'Portfolio Demo', 'Personal brand, projects, skills, testimonials, services, and contact CTA.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function demoItem(string $slug, string $title, string $description): array
    {
        $meta = [
            'business' => [
                'badge' => 'Local business',
                'accent' => '#2563eb',
                'icon' => 'bi bi-building',
                'highlights' => ['Service pages', 'Lead enquiry form', 'WhatsApp CTA'],
            ],
            'software' => [
                'badge' => 'Software',
                'accent' => '#0f766e',
                'icon' => 'bi bi-window-sidebar',
                'highlights' => ['Product sections', 'Pricing CTA', 'Admin dashboard feel'],
            ],
            'restaurant' => [
                'badge' => 'Restaurant',
                'accent' => '#b45309',
                'icon' => 'bi bi-cup-hot',
                'highlights' => ['Menu highlights', 'Food gallery', 'Reservation enquiry'],
            ],
            'clinic' => [
                'badge' => 'Healthcare',
                'accent' => '#0891b2',
                'icon' => 'bi bi-heart-pulse',
                'highlights' => ['Doctor services', 'Appointment CTA', 'Patient FAQ'],
            ],
            'school' => [
                'badge' => 'Education',
                'accent' => '#1d4ed8',
                'icon' => 'bi bi-mortarboard',
                'highlights' => ['Admissions flow', 'Classes and facilities', 'Parent enquiries'],
            ],
            'portfolio' => [
                'badge' => 'Portfolio',
                'accent' => '#7c3aed',
                'icon' => 'bi bi-person-workspace',
                'highlights' => ['Projects', 'Skills and services', 'Personal contact CTA'],
            ],
        ][$slug] ?? [
            'badge' => 'Demo',
            'accent' => '#0d6efd',
            'icon' => 'bi bi-window-sidebar',
            'highlights' => ['Editable content', 'Responsive layout', 'Lead enquiry'],
        ];

        return [
            'slug' => $slug,
            'title' => $title,
            'description' => $description,
            'image' => "/assets/demo-placeholders/{$slug}.svg",
            ...$meta,
            'button_text' => 'View Demo',
            'button_url' => $this->demoUrl($slug),
            'secondary_button_text' => 'Book demo',
            'secondary_button_url' => '/book-demo',
        ];
    }

    private function demoUrl(string $slug): string
    {
        if (! Schema::hasTable('tenants')) {
            return '/book-demo?demo='.$slug;
        }

        $tenant = Tenant::query()
            ->where('slug', $slug)
            ->where('is_demo', true)
            ->where('status', Tenant::STATUS_ACTIVE)
            ->first();

        return $tenant?->publicUrl() ?: '/book-demo?demo='.$slug;
    }

    /**
     * @return array<int, string>
     */
    private function requirements(): array
    {
        return [
            'Business Website',
            'Ecommerce Website',
            'Billing Software',
            'Custom CMS',
            'Website Maintenance',
            'Other',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function businessTypes(): array
    {
        return [
            'Local shop',
            'Small business',
            'School',
            'Clinic',
            'Restaurant',
            'Service provider',
            'Software / billing user',
            'Other',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function demoTypeLabels(): array
    {
        return [
            'Business Website Demo',
            'Software Company Demo',
            'Restaurant Demo',
            'Clinic Demo',
            'School Demo',
            'Portfolio Demo',
        ];
    }

    private function faqHtml(string $id): string
    {
        return <<<HTML
<div class="section-heading text-center mx-auto mb-5">
    <p class="text-primary text-uppercase fw-semibold mb-2">FAQ</p>
    <h2 class="display-6 fw-bold mb-3">Common questions before starting</h2>
</div>
<div class="accordion accordion-flush rounded overflow-hidden shadow-sm" id="{$id}">
    <div class="accordion-item">
        <h3 class="accordion-header"><button class="accordion-button fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#{$id}-one">Can I edit website content myself?</button></h3>
        <div id="{$id}-one" class="accordion-collapse collapse show" data-bs-parent="#{$id}"><div class="accordion-body text-secondary">Yes. Pages, blocks, services, gallery, testimonials, FAQ, blogs, menus, footer, and SEO content can be managed from admin based on the selected package.</div></div>
    </div>
    <div class="accordion-item">
        <h3 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#{$id}-two">Do you provide a demo before final delivery?</button></h3>
        <div id="{$id}-two" class="accordion-collapse collapse" data-bs-parent="#{$id}"><div class="accordion-body text-secondary">Yes. A demo helps confirm layout, sections, content flow, and required changes before final handover.</div></div>
    </div>
    <div class="accordion-item">
        <h3 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#{$id}-three">Can WhatsApp and enquiry forms be added?</button></h3>
        <div id="{$id}-three" class="accordion-collapse collapse" data-bs-parent="#{$id}"><div class="accordion-body text-secondary">Yes. WhatsApp, call buttons, contact forms, and lead enquiry tracking are supported through existing CMS modules.</div></div>
    </div>
    <div class="accordion-item">
        <h3 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#{$id}-four">Can I start small and upgrade later?</button></h3>
        <div id="{$id}-four" class="accordion-collapse collapse" data-bs-parent="#{$id}"><div class="accordion-body text-secondary">Yes. You can begin with a starter website and add CMS features, SEO, blog, gallery, demo setup, or maintenance later.</div></div>
    </div>
</div>
HTML;
    }

    private function proposalHtml(): string
    {
        return <<<'HTML'
<div class="section-heading text-center mx-auto mb-5">
    <p class="text-primary text-uppercase fw-semibold mb-2">Proposal</p>
    <h2 class="display-6 fw-bold mb-3">What you will get</h2>
    <p class="text-secondary fs-5">A clear development process with demo approval, payment milestones, and optional maintenance.</p>
</div>
<div class="row g-4">
    <div class="col-md-6 col-lg-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Deliverables</h3><p class="text-secondary mb-0">Responsive website, admin panel, editable content, contact/enquiry flow, basic SEO setup, and launch support based on package scope.</p></div></div>
    <div class="col-md-6 col-lg-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Development process</h3><p class="text-secondary mb-0">Requirement discussion, demo selection, content setup, review, changes, final approval, and delivery.</p></div></div>
    <div class="col-md-6 col-lg-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Timeline</h3><p class="text-secondary mb-0">Starter Website: 3-5 days. Business Website: 7-10 days. CMS Package: 15-30 days.</p></div></div>
    <div class="col-md-6 col-lg-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Payment terms</h3><p class="text-secondary mb-0">50% advance and 50% after demo approval before final delivery.</p></div></div>
    <div class="col-md-6 col-lg-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Support terms</h3><p class="text-secondary mb-0">Package support is included after launch. Extra changes and custom features can be quoted separately.</p></div></div>
    <div class="col-md-6 col-lg-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Maintenance plan</h3><p class="text-secondary mb-0">Maintenance is optional monthly and can include updates, backups, small changes, and support.</p></div></div>
</div>
HTML;
    }

    private function demoTermsHtml(): string
    {
        return <<<'HTML'
<div class="row g-4">
    <div class="col-md-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Fast response</h3><p class="text-secondary mb-0">New demo requests are saved as leads so follow-up can be tracked from admin.</p></div></div>
    <div class="col-md-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">No pressure</h3><p class="text-secondary mb-0">The first demo discussion is for understanding your requirement and suggesting the right package.</p></div></div>
    <div class="col-md-4"><div class="border rounded p-4 h-100"><h3 class="h5 fw-bold">Clear next step</h3><p class="text-secondary mb-0">After the demo, you get a practical scope, timeline, and payment plan before work starts.</p></div></div>
</div>
HTML;
    }
}
