<?php

namespace App\Services;

use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\DemoSetupLog;
use App\Models\Faq;
use App\Models\FooterSetting;
use App\Models\Gallery;
use App\Models\HeroSlider;
use App\Models\HomepageSection;
use App\Models\MediaFile;
use App\Models\Menu;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\SchemaMarkup;
use App\Models\SeoPage;
use App\Models\SeoSetting;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\Testimonial;
use App\Models\ThemeSetting;
use App\Models\WebsiteSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DemoContentService
{
    /** @var array<string, array{label: string, description: string, tables: array<int, string>, method: string}> */
    private const MODULES = [
        'website_settings' => [
            'label' => 'Website Settings',
            'description' => 'Branding, contact details, and base SEO fields.',
            'tables' => ['website_settings'],
            'method' => 'seedWebsiteSettings',
        ],
        'theme_settings' => [
            'label' => 'Theme Settings',
            'description' => 'Demo colors, typography, and theme style.',
            'tables' => ['theme_settings'],
            'method' => 'seedThemeSettings',
        ],
        'menus' => [
            'label' => 'Menus',
            'description' => 'Header and footer navigation.',
            'tables' => ['menus', 'menu_items'],
            'method' => 'seedMenus',
        ],
        'footer' => [
            'label' => 'Footer',
            'description' => 'Footer settings, sections, links, and social links.',
            'tables' => ['footer_settings', 'footer_sections', 'footer_links', 'footer_social_links'],
            'method' => 'seedFooter',
        ],
        'homepage_sections' => [
            'label' => 'Homepage Sections',
            'description' => 'Ready-made homepage content sections.',
            'tables' => ['homepage_sections'],
            'method' => 'seedHomepageSections',
        ],
        'hero_sliders' => [
            'label' => 'Hero Sliders',
            'description' => 'Demo hero slides with local placeholder images.',
            'tables' => ['hero_sliders'],
            'method' => 'seedHeroSliders',
        ],
        'pages' => [
            'label' => 'Pages',
            'description' => 'Core demo pages.',
            'tables' => ['pages'],
            'method' => 'seedPages',
        ],
        'page_blocks' => [
            'label' => 'Page Blocks',
            'description' => 'Advanced page builder blocks for the home page.',
            'tables' => ['page_blocks', 'pages'],
            'method' => 'seedPageBlocks',
        ],
        'services' => [
            'label' => 'Services',
            'description' => 'Demo service cards and detail content.',
            'tables' => ['services'],
            'method' => 'seedServices',
        ],
        'gallery' => [
            'label' => 'Gallery',
            'description' => 'Gallery records using local placeholder images.',
            'tables' => ['galleries'],
            'method' => 'seedGallery',
        ],
        'testimonials' => [
            'label' => 'Testimonials',
            'description' => 'Three realistic demo testimonials.',
            'tables' => ['testimonials'],
            'method' => 'seedTestimonials',
        ],
        'faq' => [
            'label' => 'FAQ',
            'description' => 'Frequently asked questions for the selected demo.',
            'tables' => ['faqs'],
            'method' => 'seedFaqs',
        ],
        'blog' => [
            'label' => 'Blog',
            'description' => 'Demo blog categories and posts.',
            'tables' => ['blog_categories', 'blogs'],
            'method' => 'seedBlog',
        ],
        'seo' => [
            'label' => 'SEO',
            'description' => 'SEO pages and schema markup.',
            'tables' => ['seo_pages', 'schema_markups', 'seo_settings'],
            'method' => 'seedSeo',
        ],
        'media_placeholders' => [
            'label' => 'Media Placeholders',
            'description' => 'Safe placeholder records for the media library.',
            'tables' => ['media_files'],
            'method' => 'seedMediaPlaceholders',
        ],
    ];

    /** @var array<int, string> */
    private const SEED_ORDER = [
        'website_settings',
        'theme_settings',
        'media_placeholders',
        'pages',
        'page_blocks',
        'homepage_sections',
        'hero_sliders',
        'services',
        'gallery',
        'testimonials',
        'faq',
        'blog',
        'menus',
        'footer',
        'seo',
    ];

    /** @var array<string, array<int, string>> */
    private const CLEAR_TABLES = [
        'menus' => ['menu_items', 'menus'],
        'footer' => ['footer_links', 'footer_social_links', 'footer_sections'],
        'homepage_sections' => ['homepage_sections'],
        'hero_sliders' => ['hero_sliders'],
        'pages' => ['page_blocks', 'pages'],
        'page_blocks' => ['page_blocks'],
        'services' => ['services'],
        'gallery' => ['galleries'],
        'testimonials' => ['testimonials'],
        'faq' => ['faqs'],
        'blog' => ['blogs', 'blog_categories'],
        'seo' => ['schema_markups', 'seo_pages'],
    ];

    /** @var array<string, mixed> */
    private array $context = [];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly AdminNotificationService $notifications,
    ) {
    }

    /**
     * @return array<string, array{key: string, label: string, description: string}>
     */
    public function getDemoTypes(): array
    {
        return collect($this->demoProfiles())
            ->map(fn (array $profile, string $key) => [
                'key' => $key,
                'label' => $profile['label'],
                'description' => $profile['tagline'],
            ])
            ->all();
    }

    /**
     * @return array<string, array{key: string, label: string, description: string, tables: array<int, string>}>
     */
    public function getSeedableModules(): array
    {
        $modules = [];

        foreach (self::MODULES as $key => $module) {
            $tablesReady = collect($module['tables'])->every(fn (string $table) => $this->tableExists($table));

            if (! $tablesReady) {
                continue;
            }

            $modules[$key] = [
                'key' => $key,
                'label' => $module['label'],
                'description' => $module['description'],
                'tables' => $module['tables'],
            ];
        }

        return $modules;
    }

    /**
     * @param array<int, string> $modules
     */
    public function setupDemo(
        string $type,
        Tenant|int|string|null $tenantId = null,
        string $mode = DemoSetupLog::MODE_APPEND,
        array $modules = [],
    ): DemoSetupLog {
        $type = $this->normalizeType($type);
        $mode = $this->normalizeMode($mode);
        $tenant = $this->resolveTenant($tenantId);
        [$selectedModules, $skippedModules] = $this->normalizeModules($modules);

        $log = $this->createDemoSetupLog([
            'demo_type' => $type,
            'target_tenant_id' => $tenant?->id,
            'mode' => $mode,
            'selected_modules' => $selectedModules,
            'skipped_modules' => $skippedModules,
            'status' => DemoSetupLog::STATUS_PROCESSING,
            'message' => 'Demo setup started.',
            'started_at' => now(),
            'created_by' => Auth::id(),
        ]);

        if ($selectedModules === []) {
            return $this->failLog($log, 'No seedable modules are available for this installation.', $skippedModules);
        }

        $profile = $this->demoProfiles()[$type];
        $this->context = [
            'type' => $type,
            'profile' => $profile,
            'tenant_id' => $tenant?->id,
            'tenant_slug' => $tenant?->slug ?: 'global',
            'mode' => $mode,
            'skipped' => $skippedModules,
            'messages' => [],
            'page_ids' => [],
            'category_ids' => [],
        ];

        $this->logger->log(
            'demo_setup_started',
            'demo_setup',
            "Started {$profile['label']} demo setup.",
            $log,
            null,
            ['modules' => $selectedModules, 'mode' => $mode, 'target_tenant_id' => $tenant?->id],
        );

        try {
            $this->ensurePlaceholderAssets();

            [$counts, $skipped] = DB::transaction(function () use ($selectedModules, $mode, $tenant): array {
                if ($mode === DemoSetupLog::MODE_REPLACE) {
                    $this->clearSelectedModules($selectedModules, $tenant?->id);
                }

                $counts = [];
                foreach ($selectedModules as $module) {
                    $method = self::MODULES[$module]['method'];
                    $counts[$module] = $this->{$method}();
                }

                return [$counts, $this->context['skipped']];
            });

            $message = 'Demo setup completed successfully.';
            if ($this->context['messages'] !== []) {
                $message .= ' '.implode(' ', array_unique($this->context['messages']));
            }

            $this->updateDemoSetupLog($log, [
                'status' => DemoSetupLog::STATUS_COMPLETED,
                'seeded_counts' => $counts,
                'skipped_modules' => $skipped,
                'message' => Str::limit($message, 1000, ''),
                'completed_at' => now(),
            ]);

            $this->forgetCaches($selectedModules, $tenant?->id);
            $this->logger->log(
                'demo_setup_completed',
                'demo_setup',
                "Completed {$profile['label']} demo setup.",
                $log->fresh(),
                null,
                ['counts' => $counts],
            );
            $this->notifications->notifyAllAdmins(
                'Demo setup completed',
                "{$profile['label']} demo content was generated.",
                'success',
                'demo_setup',
                $this->logUrl($log),
                ['demo_setup_log_id' => $log->id, 'target_tenant_id' => $tenant?->id],
            );
        } catch (Throwable $exception) {
            $message = Str::limit(strip_tags($exception->getMessage()), 1000, '');
            $this->updateDemoSetupLog($log, [
                'status' => DemoSetupLog::STATUS_FAILED,
                'message' => $message ?: 'Demo setup failed.',
                'skipped_modules' => $this->context['skipped'] ?? $skippedModules,
                'completed_at' => now(),
            ]);

            $this->logger->log(
                'demo_setup_failed',
                'demo_setup',
                "Failed {$profile['label']} demo setup.",
                $log->fresh(),
                null,
                ['error' => $message],
                'failed',
            );
            $this->notifications->notifyAllAdmins(
                'Demo setup failed',
                "{$profile['label']} demo setup failed.",
                'danger',
                'demo_setup',
                $this->logUrl($log),
                ['demo_setup_log_id' => $log->id, 'target_tenant_id' => $tenant?->id],
            );
        }

        return $log->fresh(['targetTenant', 'creator']);
    }

    /** @return array<string, int> */
    public function seedWebsiteSettings(): array
    {
        if (! $this->modelExists(WebsiteSetting::class)) {
            return $this->skip('website_settings', 'Website settings table is not available.');
        }

        $profile = $this->profile();

        return [
            'website_settings' => $this->safeCreateOrUpdate(WebsiteSetting::class, [], [
                'site_name' => $profile['site_name'],
                'site_tagline' => $profile['tagline'],
                'logo' => null,
                'white_logo' => null,
                'favicon' => null,
                'og_image' => $this->placeholderAssetPath($this->type()),
                'primary_color' => $profile['primary_color'],
                'secondary_color' => $profile['secondary_color'],
                'phone' => $profile['phone'],
                'email' => $profile['email'],
                'whatsapp' => $profile['phone'],
                'address' => $profile['address'],
                'facebook_url' => 'https://facebook.com/demo',
                'instagram_url' => 'https://instagram.com/demo',
                'linkedin_url' => 'https://linkedin.com/company/demo',
                'youtube_url' => 'https://youtube.com/@demo',
                'twitter_url' => 'https://twitter.com/demo',
                'meta_title' => $profile['meta_title'],
                'meta_description' => $profile['meta_description'],
                'meta_keywords' => implode(', ', $profile['keywords']),
                'status' => true,
            ]),
        ];
    }

    /** @return array<string, int> */
    public function seedThemeSettings(): array
    {
        if (! $this->modelExists(ThemeSetting::class)) {
            return $this->skip('theme_settings', 'Theme settings table is not available.');
        }

        $profile = $this->profile();

        return [
            'theme_settings' => $this->safeCreateOrUpdate(ThemeSetting::class, [], [
                'theme_name' => $profile['label'].' Theme',
                'primary_color' => $profile['primary_color'],
                'secondary_color' => $profile['secondary_color'],
                'accent_color' => $profile['accent_color'],
                'body_bg_color' => '#ffffff',
                'text_color' => '#243042',
                'heading_color' => '#101828',
                'link_color' => $profile['primary_color'],
                'link_hover_color' => $profile['secondary_color'],
                'button_bg_color' => $profile['primary_color'],
                'button_text_color' => '#ffffff',
                'button_hover_bg_color' => $profile['secondary_color'],
                'button_hover_text_color' => '#ffffff',
                'header_bg_color' => '#ffffff',
                'header_text_color' => '#101828',
                'header_link_color' => '#243042',
                'header_link_hover_color' => $profile['primary_color'],
                'footer_bg_color' => '#101828',
                'footer_text_color' => '#f8fafc',
                'footer_link_color' => '#dbe4f0',
                'footer_link_hover_color' => '#ffffff',
                'font_family' => 'system-ui, -apple-system, "Segoe UI", sans-serif',
                'heading_font_family' => 'system-ui, -apple-system, "Segoe UI", sans-serif',
                'font_size' => '16px',
                'container_width' => '1140px',
                'border_radius' => '8px',
                'button_radius' => '6px',
                'layout_style' => 'full_width',
                'header_style' => 'light',
                'footer_style' => 'dark',
                'theme_mode' => 'light',
                'status' => true,
            ]),
        ];
    }

    /** @return array<string, int> */
    public function seedMenus(): array
    {
        if (! $this->tableExists('menus') || ! $this->tableExists('menu_items')) {
            return $this->skip('menus', 'Menu tables are not available.');
        }

        $header = $this->insertIfMissingBy('menus', [
            'name' => 'Demo Header Menu',
            'location' => 'header',
        ], [
            'name' => 'Demo Header Menu',
            'location' => 'header',
            'status' => true,
        ]);
        $footer = $this->insertIfMissingBy('menus', [
            'name' => 'Demo Footer Menu',
            'location' => 'footer',
        ], [
            'name' => 'Demo Footer Menu',
            'location' => 'footer',
            'status' => true,
        ]);

        $itemCount = 0;
        foreach ($this->profile()['pages'] as $index => $page) {
            $itemCount += $this->createMenuItem((int) $header['id'], $page, $index);
            if (in_array($page['slug'], ['about-us', 'services', 'gallery', 'blog', 'contact'], true)) {
                $itemCount += $this->createMenuItem((int) $footer['id'], $page, $index);
            }
        }

        return [
            'menus' => (int) $header['created'] + (int) $footer['created'],
            'menu_items' => $itemCount,
        ];
    }

    /** @return array<string, int> */
    public function seedFooter(): array
    {
        if (! $this->modelExists(FooterSetting::class)) {
            return $this->skip('footer', 'Footer tables are not available.');
        }

        $profile = $this->profile();
        $settings = $this->safeCreateOrUpdate(FooterSetting::class, [], [
            'footer_logo' => null,
            'footer_description' => $profile['footer_description'],
            'phone' => $profile['phone'],
            'email' => $profile['email'],
            'whatsapp' => $profile['phone'],
            'address' => $profile['address'],
            'copyright_text' => 'Copyright '.date('Y').' '.$profile['site_name'].'. All rights reserved.',
            'newsletter_status' => true,
            'status' => true,
        ]);

        $sections = 0;
        $links = 0;
        $social = 0;
        $quickLinks = $this->insertIfMissingBy('footer_sections', ['title' => 'Quick Links', 'type' => 'links'], [
            'title' => 'Quick Links',
            'type' => 'links',
            'content' => null,
            'status' => true,
            'sort_order' => 10,
        ]);
        $sections += (int) $quickLinks['created'];

        foreach ($profile['pages'] as $index => $page) {
            if (! in_array($page['slug'], ['home', 'about-us', 'services', 'gallery', 'blog', 'contact'], true)) {
                continue;
            }
            $links += $this->insertFooterLink((int) $quickLinks['id'], $page['title'], '/'.$this->knownPageSlug($page));
        }

        $contact = $this->insertIfMissingBy('footer_sections', ['title' => 'Contact', 'type' => 'contact'], [
            'title' => 'Contact',
            'type' => 'contact',
            'content' => $profile['email'].'<br>'.$profile['phone'].'<br>'.$profile['address'],
            'status' => true,
            'sort_order' => 20,
        ]);
        $sections += (int) $contact['created'];

        foreach (['Facebook', 'Instagram', 'LinkedIn'] as $index => $platform) {
            $result = $this->insertIfMissingBy('footer_social_links', ['platform' => $platform], [
                'platform' => $platform,
                'url' => 'https://'.strtolower($platform).'.com/demo',
                'icon' => 'bi bi-'.strtolower($platform),
                'target' => '_blank',
                'status' => true,
                'sort_order' => $index + 1,
            ]);
            $social += (int) $result['created'];
        }

        return [
            'footer_settings' => $settings,
            'footer_sections' => $sections,
            'footer_links' => $links,
            'footer_social_links' => $social,
        ];
    }

    /** @return array<string, int> */
    public function seedHomepageSections(): array
    {
        if (! $this->modelExists(HomepageSection::class)) {
            return $this->skip('homepage_sections', 'Homepage sections table is not available.');
        }

        $profile = $this->profile();
        $sections = [
            ['hero', 'Welcome to '.$profile['site_name'], $profile['tagline'], $profile['intro'], 'Get Started', '/contact'],
            ['about', 'About '.$profile['short_name'], 'Built for fast client previews', $profile['about'], 'Learn More', '/about-us'],
            ['services', 'Featured Services', 'What this demo can showcase', $this->serviceSummary(), 'View Services', '/services'],
            ['gallery', 'Project Gallery', 'A visual sample section with local placeholders', 'Use this area to show work, facilities, dishes, products, or portfolio pieces.', 'View Gallery', '/gallery'],
            ['testimonials', 'Client Feedback', 'Social proof for the demo website', 'Showcase customer confidence with ready-made testimonials.', null, null],
            ['faq', 'Common Questions', 'Useful answers for first-time visitors', 'Answer common customer questions before they contact you.', null, null],
            ['cta', 'Ready to discuss your project?', 'Turn the demo into a client-ready proposal', 'Use this section to push visitors toward a call, enquiry, booking, or consultation.', 'Contact Now', '/contact'],
        ];

        $count = 0;
        foreach ($sections as $index => [$type, $title, $subtitle, $content, $buttonText, $buttonUrl]) {
            $result = $this->insertIfMissingBy('homepage_sections', ['section_key' => 'demo_'.$type, 'type' => $type], [
                'title' => $title,
                'subtitle' => $subtitle,
                'section_key' => 'demo_'.$type,
                'type' => $type,
                'content' => '<p>'.$content.'</p>',
                'button_text' => $buttonText,
                'button_url' => $buttonUrl,
                'image' => $this->placeholderAssetPath($this->type()),
                'background_image' => null,
                'background_color' => $index % 2 === 0 ? '#f8fafc' : '#ffffff',
                'text_color' => '#101828',
                'status' => true,
                'sort_order' => ($index + 1) * 10,
                'settings' => $this->json(['demo_type' => $this->type()]),
            ]);
            $count += (int) $result['created'];
        }

        return ['homepage_sections' => $count];
    }

    /** @return array<string, int> */
    public function seedHeroSliders(): array
    {
        if (! $this->modelExists(HeroSlider::class)) {
            return $this->skip('hero_sliders', 'Hero slider table is not available.');
        }

        $profile = $this->profile();
        $slides = [
            [
                'title' => $profile['site_name'],
                'subtitle' => $profile['tagline'],
                'button_text' => 'Explore Demo',
                'button_url' => '/services',
            ],
            [
                'title' => $profile['hero_alt_title'],
                'subtitle' => $profile['hero_alt_subtitle'],
                'button_text' => 'Contact Us',
                'button_url' => '/contact',
            ],
        ];

        $count = 0;
        foreach ($slides as $index => $slide) {
            $result = $this->insertIfMissingBy('hero_sliders', ['title' => $slide['title']], [
                ...$slide,
                'image' => $this->placeholderAssetPath($this->type()),
                'status' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
            $count += (int) $result['created'];
        }

        return ['hero_sliders' => $count];
    }

    /** @return array<string, int> */
    public function seedPagesAndBlocks(): array
    {
        return [
            ...$this->seedPages(),
            ...$this->seedPageBlocks(),
        ];
    }

    /** @return array<string, int> */
    public function seedPages(): array
    {
        if (! $this->modelExists(Page::class)) {
            return $this->skip('pages', 'Pages table is not available.');
        }

        $count = 0;
        foreach ($this->profile()['pages'] as $index => $page) {
            $existing = $this->findTenantRowBy('pages', ['title' => $page['title']]);
            if ($existing) {
                $this->context['page_ids'][$page['slug']] = (int) $existing->id;
                continue;
            }

            $slug = $this->uniqueSlug('pages', $page['slug']);
            $id = $this->insertRecord('pages', [
                'title' => $page['title'],
                'slug' => $slug,
                'meta_title' => $page['meta_title'] ?? $page['title'].' | '.$this->profile()['site_name'],
                'meta_description' => $page['meta_description'] ?? $this->profile()['meta_description'],
                'featured_image' => $this->placeholderAssetPath($this->type()),
                'content' => $page['content'],
                'page_type' => $page['page_type'] ?? 'default',
                'template' => $page['template'] ?? 'default',
                'status' => true,
                'show_in_menu' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
            $this->context['page_ids'][$page['slug']] = $id;
            $this->context['page_slugs'][$page['slug']] = $slug;
            $count++;
        }

        return ['pages' => $count];
    }

    /** @return array<string, int> */
    public function seedPageBlocks(): array
    {
        if (! $this->modelExists(PageBlock::class)) {
            return $this->skip('page_blocks', 'Page blocks table is not available.');
        }

        $homePageId = $this->resolveHomePageId();
        if (! $homePageId) {
            return $this->skip('page_blocks', 'A home page could not be resolved for page blocks.');
        }

        $profile = $this->profile();
        $blocks = [
            ['hero', 'demo_home_hero', $profile['site_name'], $profile['tagline'], $profile['intro'], 'Start Demo', '/contact'],
            ['services', 'demo_home_services', 'Services Snapshot', 'A compact section for the main offerings', $this->serviceSummary(), 'View Services', '/services'],
            ['text_image', 'demo_home_about', 'Why Choose '.$profile['short_name'], 'Client-ready content in minutes', $profile['about'], 'About Us', '/about-us'],
            ['testimonials', 'demo_home_testimonials', 'Trusted by Clients', 'A polished proof section', 'Use this block to present customer confidence.', null, null],
            ['cta', 'demo_home_cta', 'Ready for a live walkthrough?', 'Invite visitors to enquire', 'This call-to-action can become the lead capture point for client demos.', 'Contact Now', '/contact'],
        ];

        $count = 0;
        foreach ($blocks as $index => [$type, $key, $title, $subtitle, $content, $buttonText, $buttonUrl]) {
            $existing = $this->findTenantRowBy('page_blocks', ['page_id' => $homePageId, 'block_key' => $key]);
            if ($existing) {
                continue;
            }

            $this->insertRecord('page_blocks', [
                'page_id' => $homePageId,
                'title' => $title,
                'subtitle' => $subtitle,
                'block_key' => $key,
                'type' => $type,
                'content' => '<p>'.$content.'</p>',
                'image' => $this->placeholderAssetPath($this->type()),
                'background_image' => null,
                'button_text' => $buttonText,
                'button_url' => $buttonUrl,
                'secondary_button_text' => null,
                'secondary_button_url' => null,
                'background_color' => $index % 2 === 0 ? '#ffffff' : '#f8fafc',
                'text_color' => '#101828',
                'settings' => $this->json(['demo_type' => $this->type(), 'columns' => $type === 'services' ? 3 : null]),
                'status' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
            $count++;
        }

        return ['page_blocks' => $count];
    }

    /** @return array<string, int> */
    public function seedServices(): array
    {
        if (! $this->modelExists(Service::class)) {
            return $this->skip('services', 'Services table is not available.');
        }

        $count = 0;
        foreach ($this->profile()['services'] as $index => $service) {
            if ($this->findTenantRowBy('services', ['title' => $service['title']])) {
                continue;
            }

            $this->insertRecord('services', [
                'title' => $service['title'],
                'slug' => $this->uniqueSlug('services', $service['title']),
                'short_description' => $service['short_description'],
                'description' => '<p>'.$service['description'].'</p>',
                'icon' => $service['icon'] ?? 'bi bi-check-circle',
                'image' => $this->placeholderAssetPath($this->type()),
                'status' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
            $count++;
        }

        return ['services' => $count];
    }

    /** @return array<string, int> */
    public function seedGallery(): array
    {
        if (! $this->modelExists(Gallery::class)) {
            return $this->skip('gallery', 'Gallery table is not available.');
        }

        $count = 0;
        foreach ($this->profile()['gallery'] as $index => $item) {
            $result = $this->insertIfMissingBy('galleries', ['title' => $item['title']], [
                'title' => $item['title'],
                'category' => $item['category'],
                'image' => $this->placeholderAssetPath($this->type()),
                'alt_text' => $item['title'],
                'status' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
            $count += (int) $result['created'];
        }

        return ['galleries' => $count];
    }

    /** @return array<string, int> */
    public function seedTestimonials(): array
    {
        if (! $this->modelExists(Testimonial::class)) {
            return $this->skip('testimonials', 'Testimonials table is not available.');
        }

        $count = 0;
        foreach ($this->profile()['testimonials'] as $index => $testimonial) {
            $result = $this->insertIfMissingBy('testimonials', ['client_name' => $testimonial['client_name']], [
                ...$testimonial,
                'image' => null,
                'status' => true,
                'featured' => $index === 0,
                'sort_order' => ($index + 1) * 10,
            ]);
            $count += (int) $result['created'];
        }

        return ['testimonials' => $count];
    }

    /** @return array<string, int> */
    public function seedFaqs(): array
    {
        if (! $this->modelExists(Faq::class)) {
            return $this->skip('faq', 'FAQ table is not available.');
        }

        $count = 0;
        foreach ($this->profile()['faqs'] as $index => $faq) {
            $result = $this->insertIfMissingBy('faqs', ['question' => $faq['question']], [
                'question' => $faq['question'],
                'answer' => $faq['answer'],
                'category' => $faq['category'] ?? 'Demo',
                'status' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
            $count += (int) $result['created'];
        }

        return ['faqs' => $count];
    }

    /** @return array<string, int> */
    public function seedBlog(): array
    {
        if (! $this->modelExists(BlogCategory::class) || ! $this->modelExists(Blog::class)) {
            return $this->skip('blog', 'Blog tables are not available.');
        }

        $category = $this->insertIfMissingBy('blog_categories', ['name' => 'Demo Insights'], [
            'name' => 'Demo Insights',
            'slug' => $this->uniqueSlug('blog_categories', $this->type().'-demo-insights'),
            'description' => 'Sample articles for the '.$this->profile()['label'].' website.',
            'meta_title' => 'Demo Insights | '.$this->profile()['site_name'],
            'meta_description' => 'Sample blog content for client demos.',
            'status' => true,
            'sort_order' => 10,
        ]);

        $posts = 0;
        foreach ($this->profile()['blog_posts'] as $index => $post) {
            if ($this->findTenantRowBy('blogs', ['title' => $post['title']])) {
                continue;
            }

            $this->insertRecord('blogs', [
                'blog_category_id' => (int) $category['id'],
                'title' => $post['title'],
                'slug' => $this->uniqueSlug('blogs', $post['title']),
                'excerpt' => $post['excerpt'],
                'content' => $post['content'],
                'featured_image' => $this->placeholderAssetPath($this->type()),
                'author' => 'Demo Admin',
                'publish_at' => now()->subDays($index),
                'is_featured' => $index === 0,
                'status' => true,
                'views' => 0,
                'meta_title' => $post['title'].' | '.$this->profile()['site_name'],
                'meta_description' => $post['excerpt'],
                'canonical_url' => null,
                'og_image' => $this->placeholderAssetPath($this->type()),
            ]);
            $posts++;
        }

        return [
            'blog_categories' => (int) $category['created'],
            'blogs' => $posts,
        ];
    }

    /** @return array<string, int> */
    public function seedSeo(): array
    {
        if (! $this->modelExists(SeoPage::class) || ! $this->modelExists(SchemaMarkup::class)) {
            return $this->skip('seo', 'SEO page or schema tables are not available.');
        }

        $profile = $this->profile();
        $seoPages = 0;
        foreach ($profile['pages'] as $page) {
            $routePath = '/'.$this->knownPageSlug($page);
            $result = $this->insertIfMissingBy('seo_pages', ['page_key' => $page['slug'], 'page_type' => 'static'], [
                'page_key' => $page['slug'],
                'page_type' => 'static',
                'related_id' => $this->context['page_ids'][$page['slug']] ?? null,
                'route_path' => $routePath === '/home' ? '/' : $routePath,
                'title' => $page['title'],
                'meta_title' => ($page['meta_title'] ?? $page['title']).' | '.$profile['site_name'],
                'meta_description' => $page['meta_description'] ?? $profile['meta_description'],
                'meta_keywords' => implode(', ', $profile['keywords']),
                'canonical_url' => null,
                'og_title' => ($page['meta_title'] ?? $page['title']).' | '.$profile['site_name'],
                'og_description' => $page['meta_description'] ?? $profile['meta_description'],
                'og_image' => $this->placeholderAssetPath($this->type()),
                'twitter_title' => ($page['meta_title'] ?? $page['title']).' | '.$profile['site_name'],
                'twitter_description' => $page['meta_description'] ?? $profile['meta_description'],
                'twitter_image' => $this->placeholderAssetPath($this->type()),
                'robots_index' => true,
                'robots_follow' => true,
                'priority' => $page['slug'] === 'home' ? 1.0 : 0.8,
                'change_frequency' => 'weekly',
                'status' => true,
            ]);
            $seoPages += (int) $result['created'];
        }

        $schema = $this->insertIfMissingBy('schema_markups', ['name' => $profile['site_name'].' Organization'], [
            'name' => $profile['site_name'].' Organization',
            'type' => 'Organization',
            'schema_json' => $this->json([
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $profile['site_name'],
                'description' => $profile['meta_description'],
                'email' => $profile['email'],
                'telephone' => $profile['phone'],
                'address' => $profile['address'],
            ], pretty: true),
            'status' => true,
            'sort_order' => 10,
        ]);

        $seoSettings = 0;
        if ($this->modelExists(SeoSetting::class) && ! DB::table('seo_settings')->exists()) {
            $seoSettings = $this->safeCreateOrUpdate(SeoSetting::class, [], [
                ...SeoSetting::defaults(),
                'robots_content' => "User-agent: *\nAllow: /\nSitemap: ".url('/sitemap.xml'),
            ]);
        } elseif ($this->modelExists(SeoSetting::class)) {
            $this->context['skipped']['seo_settings'] = 'Existing global SEO settings were preserved.';
        }

        return [
            'seo_settings' => $seoSettings,
            'seo_pages' => $seoPages,
            'schema_markups' => (int) $schema['created'],
        ];
    }

    /** @return array<string, int> */
    public function seedMediaPlaceholders(): array
    {
        if (! $this->modelExists(MediaFile::class)) {
            return $this->skip('media_placeholders', 'Media library table is not available.');
        }

        $count = 0;
        foreach ([$this->type(), 'gallery', 'hero'] as $index => $name) {
            $fileName = $name.'.svg';
            $storagePath = 'demo-placeholders/'.$fileName;
            $absolutePath = public_path('storage/'.$storagePath);
            $result = $this->insertIfMissingBy('media_files', ['file_path' => $storagePath], [
                'title' => 'Demo Placeholder: '.Str::headline($name),
                'file_name' => $fileName,
                'original_name' => $fileName,
                'file_path' => $storagePath,
                'file_url' => asset('storage/'.$storagePath),
                'mime_type' => 'image/svg+xml',
                'file_type' => 'image',
                'file_size' => File::exists($absolutePath) ? File::size($absolutePath) : 0,
                'alt_text' => Str::headline($name).' placeholder',
                'caption' => 'Local demo placeholder. No external image download required.',
                'uploaded_by' => Auth::id(),
                'status' => true,
            ]);
            $count += (int) $result['created'];
        }

        return ['media_files' => $count];
    }

    /**
     * @param array<int, string> $modules
     * @return array<string, int>
     */
    public function clearSelectedModules(array $modules = [], ?int $tenantId = null): array
    {
        [$selectedModules] = $this->normalizeModules($modules);
        $counts = [];

        foreach (array_reverse($selectedModules) as $module) {
            if ($module === 'media_placeholders') {
                $counts['media_files'] = ($counts['media_files'] ?? 0) + $this->clearMediaPlaceholders($tenantId);
                continue;
            }

            foreach (self::CLEAR_TABLES[$module] ?? [] as $table) {
                $counts[$table] = ($counts[$table] ?? 0) + $this->clearTable($table, $tenantId);
            }
        }

        if (array_sum($counts) > 0) {
            $this->context['messages'][] = 'Replace mode cleared '.array_sum($counts).' existing safe content records.';
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function createDemoSetupLog(array $attributes): DemoSetupLog
    {
        if (! Schema::hasTable('demo_setup_logs')) {
            throw new RuntimeException('Run migrations before using demo setup logs.');
        }

        return DemoSetupLog::create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function updateDemoSetupLog(DemoSetupLog $log, array $attributes): DemoSetupLog
    {
        $log->update($attributes);

        return $log->fresh();
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, mixed> $lookup
     * @param array<string, mixed> $attributes
     */
    public function safeCreateOrUpdate(string $modelClass, array $lookup, array $attributes): int
    {
        if (! $this->modelExists($modelClass)) {
            return 0;
        }

        $table = (new $modelClass())->getTable();
        $query = $this->tenantQuery($table, includeDeleted: false);
        foreach ($lookup as $key => $value) {
            $query->where($key, $value);
        }

        $existing = $query->oldest('id')->first();
        $attributes = $this->withTenant($table, $attributes);
        $attributes = $this->withTimestamps($table, $attributes, updating: (bool) $existing);

        if (! $existing) {
            DB::table($table)->insert($attributes);

            return 1;
        }

        $updates = $this->mode() === DemoSetupLog::MODE_REPLACE
            ? $attributes
            : $this->missingValueUpdates((array) $existing, $attributes);

        if ($updates === []) {
            return 0;
        }

        DB::table($table)->where('id', $existing->id)->update($updates);

        return 1;
    }

    public function tableExists(string $table): bool
    {
        return Schema::hasTable($table);
    }

    /**
     * @param class-string<Model>|string $modelClass
     */
    public function modelExists(string $modelClass): bool
    {
        return class_exists($modelClass)
            && is_a($modelClass, Model::class, true)
            && Schema::hasTable((new $modelClass())->getTable());
    }

    public function resolveTenant(Tenant|int|string|null $tenant = null): ?Tenant
    {
        if (! Schema::hasTable('tenants')) {
            return null;
        }

        if ($tenant instanceof Tenant) {
            return $tenant->exists && ! $tenant->trashed() ? $tenant : null;
        }

        if ($tenant !== null && $tenant !== '') {
            $query = Tenant::query();
            $resolved = is_numeric($tenant)
                ? $query->whereKey((int) $tenant)->first()
                : $query->where('slug', (string) $tenant)->first();

            if (! $resolved) {
                throw new RuntimeException('The selected target tenant could not be found.');
            }

            return $resolved;
        }

        return app(TenantManager::class)->selectedTenant();
    }

    /**
     * @return array{0: array<int, string>, 1: array<string, string>}
     */
    private function normalizeModules(array $modules): array
    {
        $available = array_keys($this->getSeedableModules());
        $requested = $modules === [] ? $available : array_values(array_unique(array_map('strval', $modules)));
        $selected = [];
        $skipped = [];

        foreach ($requested as $module) {
            if (in_array($module, $available, true)) {
                $selected[] = $module;
            } else {
                $skipped[$module] = 'Module is unavailable or not seedable in this installation.';
            }
        }

        $order = array_flip(self::SEED_ORDER);
        usort($selected, fn (string $a, string $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999));

        return [array_values(array_unique($selected)), $skipped];
    }

    private function normalizeType(string $type): string
    {
        $type = Str::slug($type, '_');
        if (! array_key_exists($type, $this->demoProfiles())) {
            throw new RuntimeException('Unsupported demo type selected.');
        }

        return $type;
    }

    private function normalizeMode(string $mode): string
    {
        return in_array($mode, DemoSetupLog::MODES, true) ? $mode : DemoSetupLog::MODE_APPEND;
    }

    /** @return array<string, int> */
    private function skip(string $module, string $message): array
    {
        $this->context['skipped'][$module] = $message;

        return [];
    }

    /**
     * @param array<string, string> $skipped
     */
    private function failLog(DemoSetupLog $log, string $message, array $skipped = []): DemoSetupLog
    {
        $this->updateDemoSetupLog($log, [
            'status' => DemoSetupLog::STATUS_FAILED,
            'message' => $message,
            'skipped_modules' => $skipped,
            'completed_at' => now(),
        ]);

        return $log->fresh(['targetTenant', 'creator']);
    }

    private function clearTable(string $table, ?int $tenantId): int
    {
        if (! $this->tableExists($table)) {
            return 0;
        }

        if (Schema::hasColumn($table, 'tenant_id') && $tenantId === null) {
            $this->context['skipped'][$table] = 'Table is tenant-aware but no target tenant was resolved.';

            return 0;
        }

        $query = DB::table($table);
        if (Schema::hasColumn($table, 'tenant_id')) {
            $query->where('tenant_id', $tenantId);
        } elseif (Schema::hasTable('tenants')) {
            $this->context['skipped'][$table] = 'Global table was preserved in replace mode.';

            return 0;
        }

        if (Schema::hasColumn($table, 'deleted_at')) {
            $updates = ['deleted_at' => now()];
            if (Schema::hasColumn($table, 'updated_at')) {
                $updates['updated_at'] = now();
            }

            return (clone $query)->whereNull('deleted_at')->update($updates);
        }

        return $query->delete();
    }

    private function clearMediaPlaceholders(?int $tenantId): int
    {
        if (! $this->tableExists('media_files')) {
            return 0;
        }

        $query = DB::table('media_files')
            ->where(function ($query): void {
                $query->where('file_path', 'like', 'demo-placeholders/%')
                    ->orWhere('file_path', 'like', 'assets/demo-placeholders/%')
                    ->orWhere('title', 'like', 'Demo Placeholder:%');
            });

        if (Schema::hasColumn('media_files', 'tenant_id') && $tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        if (Schema::hasColumn('media_files', 'deleted_at')) {
            return $query->whereNull('deleted_at')->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $query->delete();
    }

    private function createMenuItem(int $menuId, array $page, int $index): int
    {
        $pageRow = $this->findTenantRowBy('pages', ['title' => $page['title']]);
        $type = $pageRow ? 'page' : 'custom_url';
        $url = $pageRow ? null : '/'.$this->knownPageSlug($page);

        $lookup = [
            'menu_id' => $menuId,
            'title' => $page['title'],
        ];

        if ($this->findTenantRowBy('menu_items', $lookup)) {
            return 0;
        }

        $this->insertRecord('menu_items', [
            'menu_id' => $menuId,
            'parent_id' => null,
            'title' => $page['title'],
            'type' => $type,
            'page_id' => $pageRow?->id,
            'blog_id' => null,
            'blog_category_id' => null,
            'url' => $url,
            'icon' => null,
            'target' => '_self',
            'sort_order' => ($index + 1) * 10,
            'status' => true,
        ]);

        return 1;
    }

    private function insertFooterLink(int $sectionId, string $title, string $url): int
    {
        $result = $this->insertIfMissingBy('footer_links', [
            'footer_section_id' => $sectionId,
            'title' => $title,
        ], [
            'footer_section_id' => $sectionId,
            'title' => $title,
            'url' => $url,
            'icon' => null,
            'target' => '_self',
            'status' => true,
            'sort_order' => 10,
        ]);

        return (int) $result['created'];
    }

    /**
     * @param array<string, mixed> $lookup
     * @param array<string, mixed> $attributes
     * @return array{id: int, created: bool}
     */
    private function insertIfMissingBy(string $table, array $lookup, array $attributes): array
    {
        $existing = $this->findTenantRowBy($table, $lookup);
        if ($existing) {
            return ['id' => (int) $existing->id, 'created' => false];
        }

        return ['id' => $this->insertRecord($table, $attributes), 'created' => true];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function insertRecord(string $table, array $attributes): int
    {
        if (! $this->tableExists($table)) {
            throw new RuntimeException("Table {$table} is not available.");
        }

        $attributes = $this->withTenant($table, $attributes);
        $attributes = $this->withTimestamps($table, $attributes);

        if (Schema::hasColumn($table, 'deleted_at')) {
            $attributes['deleted_at'] = null;
        }

        return (int) DB::table($table)->insertGetId($attributes);
    }

    /**
     * @param array<string, mixed> $lookup
     */
    private function findTenantRowBy(string $table, array $lookup): ?object
    {
        if (! $this->tableExists($table)) {
            return null;
        }

        $query = $this->tenantQuery($table, includeDeleted: false);
        foreach ($lookup as $column => $value) {
            $query->where($column, $value);
        }

        return $query->oldest('id')->first();
    }

    private function tenantQuery(string $table, bool $includeDeleted = false): \Illuminate\Database\Query\Builder
    {
        $query = DB::table($table);

        if (Schema::hasColumn($table, 'tenant_id') && $this->tenantId() !== null) {
            $query->where('tenant_id', $this->tenantId());
        }

        if (! $includeDeleted && Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function withTenant(string $table, array $attributes): array
    {
        if (Schema::hasColumn($table, 'tenant_id')) {
            $attributes['tenant_id'] = $this->tenantId();
        }

        return $attributes;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function withTimestamps(string $table, array $attributes, bool $updating = false): array
    {
        if (Schema::hasColumn($table, 'created_at') && ! $updating) {
            $attributes['created_at'] = now();
        }
        if (Schema::hasColumn($table, 'updated_at')) {
            $attributes['updated_at'] = now();
        }

        return $attributes;
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function missingValueUpdates(array $existing, array $attributes): array
    {
        $updates = [];
        foreach ($attributes as $key => $value) {
            if (in_array($key, ['id', 'tenant_id', 'created_at'], true)) {
                continue;
            }

            $current = $existing[$key] ?? null;
            if ($current === null || $current === '') {
                $updates[$key] = $value;
            }
        }

        if ($updates !== [] && array_key_exists('updated_at', $attributes)) {
            $updates['updated_at'] = $attributes['updated_at'];
        }

        return $updates;
    }

    private function uniqueSlug(string $table, string $value): string
    {
        $base = Str::slug($value) ?: 'demo-item';
        if (! $this->slugExists($table, $base)) {
            return $base;
        }

        $suffixBase = Str::slug($this->tenantSlug().'-'.$this->type());
        for ($i = 1; $i < 1000; $i++) {
            $suffix = $i === 1 ? $suffixBase : $suffixBase.'-'.$i;
            $candidate = Str::limit($base, max(1, 255 - strlen($suffix) - 1), '').'-'.$suffix;

            if (! $this->slugExists($table, $candidate)) {
                return $candidate;
            }
        }

        return (string) Str::uuid();
    }

    private function slugExists(string $table, string $slug): bool
    {
        return $this->tableExists($table)
            && Schema::hasColumn($table, 'slug')
            && DB::table($table)->where('slug', $slug)->exists();
    }

    private function resolveHomePageId(): ?int
    {
        if (isset($this->context['page_ids']['home'])) {
            return (int) $this->context['page_ids']['home'];
        }

        $home = $this->findTenantRowBy('pages', ['title' => 'Home']);
        if ($home) {
            return (int) $home->id;
        }

        if (! $this->modelExists(Page::class)) {
            return null;
        }

        $slug = $this->uniqueSlug('pages', 'home');
        $id = $this->insertRecord('pages', [
            'title' => 'Home',
            'slug' => $slug,
            'meta_title' => 'Home | '.$this->profile()['site_name'],
            'meta_description' => $this->profile()['meta_description'],
            'featured_image' => $this->placeholderAssetPath($this->type()),
            'content' => '<p>'.$this->profile()['intro'].'</p>',
            'page_type' => 'home',
            'template' => 'default',
            'status' => true,
            'show_in_menu' => true,
            'sort_order' => 10,
        ]);
        $this->context['page_ids']['home'] = $id;
        $this->context['page_slugs']['home'] = $slug;

        return $id;
    }

    private function knownPageSlug(array $page): string
    {
        return $this->context['page_slugs'][$page['slug']]
            ?? $page['slug'];
    }

    private function ensurePlaceholderAssets(): void
    {
        $assetDirectory = public_path('assets/demo-placeholders');
        $storageDirectory = public_path('storage/demo-placeholders');
        File::ensureDirectoryExists($assetDirectory);
        File::ensureDirectoryExists($storageDirectory);

        foreach (['business', 'software', 'restaurant', 'clinic', 'school', 'portfolio', 'gallery', 'hero'] as $name) {
            $source = $assetDirectory.'/'.$name.'.svg';
            if (! File::exists($source)) {
                File::put($source, $this->placeholderSvg($name));
            }

            $target = $storageDirectory.'/'.$name.'.svg';
            if (! File::exists($target)) {
                File::copy($source, $target);
            }
        }
    }

    private function placeholderAssetPath(string $name): string
    {
        $safe = in_array($name, ['business', 'software', 'restaurant', 'clinic', 'school', 'portfolio', 'gallery', 'hero'], true)
            ? $name
            : 'hero';

        return 'assets/demo-placeholders/'.$safe.'.svg';
    }

    private function placeholderSvg(string $name): string
    {
        $label = Str::headline($name);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="675" viewBox="0 0 1200 675" role="img" aria-label="{$label} demo placeholder">
  <rect width="1200" height="675" fill="#f8fafc"/>
  <rect x="80" y="80" width="1040" height="515" rx="28" fill="#ffffff" stroke="#dbe4f0" stroke-width="4"/>
  <circle cx="190" cy="190" r="58" fill="#0d6efd" opacity=".16"/>
  <circle cx="1010" cy="490" r="82" fill="#198754" opacity=".14"/>
  <path d="M250 440h700M250 370h520M250 300h640" stroke="#94a3b8" stroke-width="26" stroke-linecap="round"/>
  <text x="600" y="230" text-anchor="middle" font-family="Arial, sans-serif" font-size="54" font-weight="700" fill="#101828">{$label} Demo</text>
</svg>
SVG;
    }

    private function forgetCaches(array $modules, ?int $tenantId): void
    {
        if (in_array('menus', $modules, true)) {
            foreach (['header', 'footer', 'sidebar'] as $location) {
                Cache::forget('frontend.menu.'.($tenantId ?: 'global').'.'.$location);
            }
        }

        if (array_intersect($modules, ['seo', 'pages', 'blog', 'services'])) {
            Cache::forget('seo.sitemap.xml.tenant.'.($tenantId ?: 'global'));
        }
    }

    private function logUrl(DemoSetupLog $log): ?string
    {
        try {
            return route('admin.demo-setup.logs.show', $log, false);
        } catch (Throwable) {
            return null;
        }
    }

    private function type(): string
    {
        return (string) $this->context['type'];
    }

    private function mode(): string
    {
        return (string) $this->context['mode'];
    }

    private function tenantId(): ?int
    {
        return $this->context['tenant_id'] ?? null;
    }

    private function tenantSlug(): string
    {
        return (string) ($this->context['tenant_slug'] ?? 'global');
    }

    /** @return array<string, mixed> */
    private function profile(): array
    {
        return $this->context['profile'];
    }

    private function serviceSummary(): string
    {
        return collect($this->profile()['services'])
            ->take(4)
            ->pluck('title')
            ->implode(', ');
    }

    private function json(array $data, bool $pretty = false): string
    {
        return json_encode($data, ($pretty ? JSON_PRETTY_PRINT : 0) | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function demoProfiles(): array
    {
        $businessFaqs = [
            ['question' => 'How long does a website take?', 'answer' => 'Most business websites can be prepared in two to four weeks once content and approvals are ready.', 'category' => 'Business'],
            ['question' => 'Do you provide support?', 'answer' => 'Yes. Support, maintenance, backups, and content updates can be added to the project plan.', 'category' => 'Business'],
            ['question' => 'Can I update content myself?', 'answer' => 'Yes. The CMS is built so approved staff can update pages, blogs, services, gallery items, and settings.', 'category' => 'Business'],
            ['question' => 'Do you provide SEO?', 'answer' => 'Yes. Basic SEO fields, sitemap support, and page-level metadata can be configured from the admin panel.', 'category' => 'Business'],
        ];

        $baseTestimonials = [
            ['client_name' => 'Priya Sharma', 'company' => 'Urban Retail Co.', 'designation' => 'Founder', 'review' => 'The demo made it easy to understand the final website structure and approve the project quickly.', 'rating' => 5],
            ['client_name' => 'Arun Mehta', 'company' => 'Mehta Associates', 'designation' => 'Director', 'review' => 'Clean design, useful admin controls, and a practical setup for presenting our services online.', 'rating' => 5],
            ['client_name' => 'Nisha Rao', 'company' => 'Rao Consulting', 'designation' => 'Marketing Lead', 'review' => 'The sample content helped our team visualize the launch website before real content was ready.', 'rating' => 4],
        ];

        return [
            'business' => [
                'label' => 'Business Website Demo',
                'site_name' => 'MKM Technologies Demo',
                'short_name' => 'MKM Technologies',
                'tagline' => 'Professional Business Website Solution',
                'intro' => 'A modern business website demo with service pages, enquiries, SEO content, and polished public sections.',
                'about' => 'MKM Technologies Demo presents a professional company website structure for agencies, consultants, and growing businesses.',
                'footer_description' => 'A professional business website demo for client presentations.',
                'hero_alt_title' => 'Grow your business online',
                'hero_alt_subtitle' => 'Showcase services, build trust, and collect enquiries from one CMS.',
                'primary_color' => '#0d6efd',
                'secondary_color' => '#198754',
                'accent_color' => '#f59f00',
                'phone' => '+91 98765 43210',
                'email' => 'hello@mkmtechnologies.demo',
                'address' => 'Demo Business Park, Chennai, Tamil Nadu',
                'meta_title' => 'MKM Technologies Demo | Professional Business Website Solution',
                'meta_description' => 'A ready-made business website demo with services, pages, gallery, testimonials, FAQ, blog, and SEO content.',
                'keywords' => ['business website', 'web development', 'cms demo', 'digital marketing'],
                'pages' => $this->pages(['Home', 'About Us', 'Services', 'Gallery', 'Blog', 'Contact']),
                'services' => [
                    $this->service('Website Development', 'Responsive business websites built for speed and clarity.'),
                    $this->service('Ecommerce Development', 'Online stores with product, cart, checkout, and payment-ready structure.'),
                    $this->service('Billing Software', 'Billing and invoicing workflows for growing local businesses.'),
                    $this->service('SEO Service', 'Search-friendly setup with metadata, sitemap, and content planning.'),
                    $this->service('Digital Marketing', 'Campaign-ready content sections for leads and conversions.'),
                    $this->service('IT Support', 'Reliable support for website updates, hosting, and technical issues.'),
                ],
                'faqs' => $businessFaqs,
                'testimonials' => $baseTestimonials,
                'gallery' => $this->galleryItems('Project'),
                'blog_posts' => $this->blogPosts('business website', 'business'),
            ],
            'software' => [
                'label' => 'Software Company Demo',
                'site_name' => 'Nexora Software Demo',
                'short_name' => 'Nexora Software',
                'tagline' => 'Custom Software, Web Apps, and Cloud Solutions',
                'intro' => 'A software company website demo for showcasing products, SaaS platforms, support, and delivery capability.',
                'about' => 'Nexora Software Demo is structured for teams that build custom software, billing platforms, CRM tools, and cloud deployments.',
                'footer_description' => 'A software company demo with services, blog content, and product-ready messaging.',
                'hero_alt_title' => 'Launch better software faster',
                'hero_alt_subtitle' => 'Present engineering capability, maintenance plans, and cloud deployment services.',
                'primary_color' => '#2563eb',
                'secondary_color' => '#14b8a6',
                'accent_color' => '#f97316',
                'phone' => '+91 91234 56780',
                'email' => 'hello@nexorasoftware.demo',
                'address' => 'Technology Avenue, Bengaluru, Karnataka',
                'meta_title' => 'Nexora Software Demo | Custom Software Development',
                'meta_description' => 'A ready-made software company demo with services, pages, testimonials, FAQ, blog posts, and SEO content.',
                'keywords' => ['software company', 'custom software', 'pos software', 'crm development'],
                'pages' => $this->pages(['Home', 'About Us', 'Services', 'Products', 'Blog', 'Contact']),
                'services' => [
                    $this->service('Custom Software Development', 'Tailored web and desktop solutions for business operations.'),
                    $this->service('POS Billing Software', 'Point-of-sale billing workflows for retail and service counters.'),
                    $this->service('Inventory Management', 'Stock, purchase, sales, and reporting systems for teams.'),
                    $this->service('CRM Development', 'Customer management tools for sales and support teams.'),
                    $this->service('Website Maintenance', 'Ongoing updates, fixes, monitoring, and improvements.'),
                    $this->service('Cloud Deployment', 'Deployment, backups, and scaling support for web applications.'),
                ],
                'faqs' => [
                    ['question' => 'Can you build custom software?', 'answer' => 'Yes. The demo can present discovery, development, testing, deployment, and support workflows.', 'category' => 'Software'],
                    ['question' => 'Do you support existing applications?', 'answer' => 'Yes. Maintenance, bug fixing, feature updates, and server support can be shown as service offerings.', 'category' => 'Software'],
                    ['question' => 'Can software be deployed on cloud servers?', 'answer' => 'Yes. Cloud deployment, backup, and monitoring services are included in this demo structure.', 'category' => 'Software'],
                    ['question' => 'Do you build billing or CRM tools?', 'answer' => 'Yes. POS billing, inventory, and CRM are represented as ready-made service examples.', 'category' => 'Software'],
                ],
                'testimonials' => $baseTestimonials,
                'gallery' => $this->galleryItems('Dashboard'),
                'blog_posts' => $this->blogPosts('software project', 'software'),
            ],
            'restaurant' => [
                'label' => 'Restaurant Demo',
                'site_name' => 'Spice Garden Demo',
                'short_name' => 'Spice Garden',
                'tagline' => 'Fresh Food, Family Dining, and Catering',
                'intro' => 'A restaurant website demo with menu highlights, reservation calls, catering sections, and gallery content.',
                'about' => 'Spice Garden Demo is ideal for restaurants, cafes, bakeries, and catering businesses that need a polished public website.',
                'footer_description' => 'A restaurant demo for menu, dining, reservation, and catering presentations.',
                'hero_alt_title' => 'Reserve a table for today',
                'hero_alt_subtitle' => 'Present signature dishes, family dining, and catering options.',
                'primary_color' => '#b91c1c',
                'secondary_color' => '#15803d',
                'accent_color' => '#f59e0b',
                'phone' => '+91 90000 12345',
                'email' => 'hello@spicegarden.demo',
                'address' => 'Food Street, Coimbatore, Tamil Nadu',
                'meta_title' => 'Spice Garden Demo | Restaurant Website',
                'meta_description' => 'A restaurant website demo with menu pages, food gallery, reservations, catering services, FAQ, and blog content.',
                'keywords' => ['restaurant website', 'food menu', 'reservation', 'catering'],
                'pages' => $this->pages(['Home', 'Menu', 'About Restaurant', 'Services', 'Gallery', 'Contact']),
                'services' => [
                    $this->service('Fresh Food', 'Seasonal ingredients and freshly prepared dishes for every meal.'),
                    $this->service('Online Reservation', 'Make it easy for visitors to book tables or request callbacks.'),
                    $this->service('Catering Service', 'Catering packages for family events, offices, and celebrations.'),
                    $this->service('Family Dining', 'Comfortable dining experiences for families and groups.'),
                ],
                'faqs' => [
                    ['question' => 'Do you accept table reservations?', 'answer' => 'Yes. The contact and call-to-action sections can be used for reservation enquiries.', 'category' => 'Restaurant'],
                    ['question' => 'Can the menu page be updated?', 'answer' => 'Yes. Pages and sections can be updated from the CMS admin panel.', 'category' => 'Restaurant'],
                    ['question' => 'Do you provide catering?', 'answer' => 'Yes. Catering service content is included as a demo service.', 'category' => 'Restaurant'],
                    ['question' => 'Can photos be added?', 'answer' => 'Yes. The gallery and media library support food and venue images.', 'category' => 'Restaurant'],
                ],
                'testimonials' => [
                    ['client_name' => 'Kavya Menon', 'company' => 'Local Guide', 'designation' => 'Customer', 'review' => 'The restaurant demo makes the menu, ambience, and reservation flow clear in one visit.', 'rating' => 5],
                    ['client_name' => 'Rahul Nair', 'company' => 'Event Planner', 'designation' => 'Partner', 'review' => 'Catering details and gallery sections are easy to present to clients.', 'rating' => 5],
                    ['client_name' => 'Anita Joseph', 'company' => 'Family Dining Guest', 'designation' => 'Customer', 'review' => 'The website layout feels warm, practical, and easy to navigate.', 'rating' => 4],
                ],
                'gallery' => $this->galleryItems('Dish'),
                'blog_posts' => $this->blogPosts('restaurant menu', 'restaurant'),
            ],
            'clinic' => [
                'label' => 'Clinic Demo',
                'site_name' => 'CityCare Clinic Demo',
                'short_name' => 'CityCare Clinic',
                'tagline' => 'Trusted Healthcare and Appointment Support',
                'intro' => 'A clinic website demo for doctors, consultation services, health checks, and appointment enquiries.',
                'about' => 'CityCare Clinic Demo provides a clean, informative structure for clinics, doctors, and healthcare practices.',
                'footer_description' => 'A clinic demo for consultations, appointments, and healthcare services.',
                'hero_alt_title' => 'Book a consultation',
                'hero_alt_subtitle' => 'Guide patients to services, FAQs, and appointment requests.',
                'primary_color' => '#0f766e',
                'secondary_color' => '#2563eb',
                'accent_color' => '#f59e0b',
                'phone' => '+91 95555 22110',
                'email' => 'care@citycareclinic.demo',
                'address' => 'Health Plaza, Kochi, Kerala',
                'meta_title' => 'CityCare Clinic Demo | Healthcare Website',
                'meta_description' => 'A clinic website demo with services, appointment calls, FAQ, testimonials, pages, gallery, and SEO content.',
                'keywords' => ['clinic website', 'doctor appointment', 'health checkup', 'consultation'],
                'pages' => $this->pages(['Home', 'About Clinic', 'Services', 'Doctors', 'FAQ', 'Contact']),
                'services' => [
                    $this->service('General Consultation', 'Everyday medical consultation for families and individuals.'),
                    $this->service('Child Care', 'Friendly pediatric care and regular wellness guidance.'),
                    $this->service('Health Checkup', 'Preventive health checkup packages and reports.'),
                    $this->service('Online Appointment', 'Appointment enquiry flow for faster patient communication.'),
                ],
                'faqs' => [
                    ['question' => 'Can patients book appointments online?', 'answer' => 'Yes. The contact and CTA sections can be adapted for appointment requests.', 'category' => 'Clinic'],
                    ['question' => 'Do you offer child care services?', 'answer' => 'Yes. Child care is included as a demo service for clinic presentations.', 'category' => 'Clinic'],
                    ['question' => 'Are health checkups available?', 'answer' => 'Yes. Preventive health checkup content is included in the service section.', 'category' => 'Clinic'],
                    ['question' => 'Can doctors and departments be added?', 'answer' => 'Yes. Pages and content blocks can present doctors, departments, and facilities.', 'category' => 'Clinic'],
                ],
                'testimonials' => [
                    ['client_name' => 'Meera Thomas', 'company' => 'Patient Family', 'designation' => 'Patient', 'review' => 'The clinic demo explains services clearly and makes appointment enquiries easy.', 'rating' => 5],
                    ['client_name' => 'Suresh Kumar', 'company' => 'Local Resident', 'designation' => 'Patient', 'review' => 'FAQ and service sections answer common questions before calling the clinic.', 'rating' => 5],
                    ['client_name' => 'Dr. Anil Mathew', 'company' => 'Health Consultant', 'designation' => 'Advisor', 'review' => 'The content structure is practical for a small healthcare practice.', 'rating' => 4],
                ],
                'gallery' => $this->galleryItems('Facility'),
                'blog_posts' => $this->blogPosts('health checkup', 'clinic'),
            ],
            'school' => [
                'label' => 'School Demo',
                'site_name' => 'Bright Future School Demo',
                'short_name' => 'Bright Future School',
                'tagline' => 'Admissions, Classes, Teachers, and Facilities',
                'intro' => 'A school website demo with admissions, classes, teacher highlights, facilities, notice content, and enquiries.',
                'about' => 'Bright Future School Demo helps schools present admissions, classes, facilities, teachers, and parent information.',
                'footer_description' => 'A school demo for admissions, notices, classes, and facilities.',
                'hero_alt_title' => 'Admissions open for the new academic year',
                'hero_alt_subtitle' => 'Showcase academics, campus facilities, and parent communication.',
                'primary_color' => '#1d4ed8',
                'secondary_color' => '#16a34a',
                'accent_color' => '#f97316',
                'phone' => '+91 94444 77889',
                'email' => 'admissions@brightfuture.demo',
                'address' => 'Education Road, Madurai, Tamil Nadu',
                'meta_title' => 'Bright Future School Demo | School Website',
                'meta_description' => 'A school website demo with admissions, classes, teachers, facilities, notices, FAQ, testimonials, and SEO content.',
                'keywords' => ['school website', 'admissions', 'classes', 'teachers', 'facilities'],
                'pages' => $this->pages(['Home', 'Admissions', 'Classes', 'Teachers', 'Facilities', 'Contact']),
                'services' => [
                    $this->service('Admissions', 'Admission information, enquiry flow, and application guidance.'),
                    $this->service('Classes', 'Class-wise academic information and learning highlights.'),
                    $this->service('Teachers', 'Faculty profile sections for parents and students.'),
                    $this->service('Facilities', 'Campus, lab, library, sports, and transport facility highlights.'),
                    $this->service('Notice', 'A notice-friendly content structure for important updates.'),
                ],
                'faqs' => [
                    ['question' => 'Are admissions open?', 'answer' => 'Yes. The admissions section can show intake details, dates, and enquiry options.', 'category' => 'School'],
                    ['question' => 'Can class information be updated?', 'answer' => 'Yes. Pages and blocks can be edited from the admin panel.', 'category' => 'School'],
                    ['question' => 'Can teacher details be shown?', 'answer' => 'Yes. Teacher and facility sections can be added or edited for school demos.', 'category' => 'School'],
                    ['question' => 'Can notices be published?', 'answer' => 'Yes. Notices can be represented through pages, blogs, or custom sections.', 'category' => 'School'],
                ],
                'testimonials' => [
                    ['client_name' => 'Lakshmi Rajan', 'company' => 'Parent', 'designation' => 'Parent', 'review' => 'The school demo makes admissions, classes, and facilities easy for parents to understand.', 'rating' => 5],
                    ['client_name' => 'Vikram Das', 'company' => 'Parent Council', 'designation' => 'Member', 'review' => 'It gives a clear structure for notices, teacher information, and enquiries.', 'rating' => 5],
                    ['client_name' => 'Anu George', 'company' => 'Education Consultant', 'designation' => 'Advisor', 'review' => 'The layout is practical for small and mid-sized schools.', 'rating' => 4],
                ],
                'gallery' => $this->galleryItems('Campus'),
                'blog_posts' => $this->blogPosts('school admission', 'school'),
            ],
            'portfolio' => [
                'label' => 'Portfolio Demo',
                'site_name' => 'Alex Morgan Portfolio Demo',
                'short_name' => 'Alex Morgan',
                'tagline' => 'Creative Portfolio, Skills, Projects, and Services',
                'intro' => 'A portfolio website demo for freelancers, designers, developers, and consultants.',
                'about' => 'Alex Morgan Portfolio Demo presents personal branding, skills, projects, services, testimonials, and contact sections.',
                'footer_description' => 'A portfolio demo for personal brand and project showcases.',
                'hero_alt_title' => 'Show your best work',
                'hero_alt_subtitle' => 'Highlight skills, projects, services, and a clear contact path.',
                'primary_color' => '#7c3aed',
                'secondary_color' => '#0891b2',
                'accent_color' => '#f59e0b',
                'phone' => '+91 93333 44556',
                'email' => 'hello@alexportfolio.demo',
                'address' => 'Creative Studio, Pune, Maharashtra',
                'meta_title' => 'Alex Morgan Portfolio Demo | Creative Portfolio Website',
                'meta_description' => 'A portfolio website demo with about, skills, projects, services, testimonials, contact, blog, and SEO content.',
                'keywords' => ['portfolio website', 'freelancer', 'projects', 'skills', 'personal brand'],
                'pages' => $this->pages(['Home', 'About Me', 'Skills', 'Projects', 'Services', 'Contact']),
                'services' => [
                    $this->service('Portfolio Website Design', 'Personal websites that present work clearly and confidently.'),
                    $this->service('UI Design', 'Interface design for apps, dashboards, and product pages.'),
                    $this->service('Frontend Development', 'Responsive frontend implementation for modern websites.'),
                    $this->service('Consulting', 'Project planning, creative direction, and website improvement sessions.'),
                ],
                'faqs' => [
                    ['question' => 'Can projects be showcased?', 'answer' => 'Yes. The gallery, pages, and blocks can present project case studies.', 'category' => 'Portfolio'],
                    ['question' => 'Can skills be edited?', 'answer' => 'Yes. Skills can be represented through pages, blocks, or custom sections.', 'category' => 'Portfolio'],
                    ['question' => 'Can visitors contact me?', 'answer' => 'Yes. The contact page and CTA sections are ready for enquiry flows.', 'category' => 'Portfolio'],
                    ['question' => 'Can I add blog posts?', 'answer' => 'Yes. Blog categories and sample posts are included in the demo setup.', 'category' => 'Portfolio'],
                ],
                'testimonials' => [
                    ['client_name' => 'Rohan Sen', 'company' => 'Startup Founder', 'designation' => 'Client', 'review' => 'The portfolio demo helped us understand the project flow and evaluate past work quickly.', 'rating' => 5],
                    ['client_name' => 'Maya Iyer', 'company' => 'Brand Studio', 'designation' => 'Creative Lead', 'review' => 'The sections are clean, focused, and ready for a personal brand presentation.', 'rating' => 5],
                    ['client_name' => 'Dev Patel', 'company' => 'SaaS Team', 'designation' => 'Product Manager', 'review' => 'Project, skills, and services content is structured clearly for client review.', 'rating' => 4],
                ],
                'gallery' => $this->galleryItems('Project'),
                'blog_posts' => $this->blogPosts('portfolio project', 'portfolio'),
            ],
        ];
    }

    /**
     * @param array<int, string> $titles
     * @return array<int, array<string, string>>
     */
    private function pages(array $titles): array
    {
        return collect($titles)->map(function (string $title): array {
            $slug = Str::slug(str_replace('Us', 'Us', $title));
            if ($title === 'Home') {
                $slug = 'home';
            } elseif ($title === 'About Restaurant') {
                $slug = 'about-restaurant';
            } elseif ($title === 'About Clinic') {
                $slug = 'about-clinic';
            } elseif ($title === 'About Me') {
                $slug = 'about-me';
            } elseif ($title === 'About Us') {
                $slug = 'about-us';
            }

            return [
                'title' => $title,
                'slug' => $slug,
                'content' => '<p>This is a ready-made '.$title.' page for the selected demo website. Replace this sample content with client-specific copy before launch.</p>',
                'meta_title' => $title,
                'meta_description' => 'Demo '.$title.' page content ready for client presentation.',
                'page_type' => $title === 'Home' ? 'home' : 'default',
                'template' => 'default',
            ];
        })->all();
    }

    /** @return array<string, string> */
    private function service(string $title, string $description): array
    {
        return [
            'title' => $title,
            'short_description' => $description,
            'description' => $description.' This sample service can be edited from the admin panel for the final client website.',
            'icon' => 'bi bi-check-circle',
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function galleryItems(string $label): array
    {
        return [
            ['title' => $label.' Showcase 1', 'category' => 'Featured'],
            ['title' => $label.' Showcase 2', 'category' => 'Featured'],
            ['title' => $label.' Showcase 3', 'category' => 'Recent'],
            ['title' => $label.' Showcase 4', 'category' => 'Recent'],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function blogPosts(string $topic, string $type): array
    {
        return [
            [
                'title' => 'How a '.$topic.' helps customers decide faster',
                'excerpt' => 'A practical sample article for demonstrating blog layout, SEO fields, and public content.',
                'content' => '<p>This sample post explains how clear website content, useful sections, and a focused call-to-action help visitors make decisions faster.</p>',
            ],
            [
                'title' => 'What to include before launching a '.$type.' website',
                'excerpt' => 'A launch checklist style post that can be replaced with client-specific content.',
                'content' => '<p>Before launch, review pages, contact details, SEO metadata, gallery items, service descriptions, and enquiry flows.</p>',
            ],
            [
                'title' => 'Using a CMS demo to speed up approvals',
                'excerpt' => 'A short post about using realistic sample content during client presentations.',
                'content' => '<p>Demo content helps clients see page structure, navigation, and conversion paths before final copy and images are ready.</p>',
            ],
        ];
    }
}
