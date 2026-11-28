<?php

return [
    'quick_start' => [
        'title' => 'First 30 minutes in the CMS',
        'steps' => [
            'Open the dashboard and check recent leads, system health, and module status.',
            'Update Website Settings with the site name, logo, favicon, phone, email, and social links.',
            'Review Theme Settings, menu links, footer content, homepage sections, and hero sliders.',
            'Add or update pages, services, gallery items, blog posts, FAQs, and testimonials.',
            'Submit a test contact form, check the lead/contact inbox, and confirm email settings.',
            'Set SEO metadata, take a backup, then run the final QA checklist before delivery.',
        ],
    ],
    'warnings' => [
        'Take a backup before bulk edits, restore operations, imports, or delivery handover.',
        'Changing slugs, menu URLs, or replace-mode imports can break public links if not reviewed.',
        'Do not share backups, installer access, private URLs, passwords, API keys, or server paths publicly.',
        'Use System Health and Cache Tools only for the safe actions shown in the admin panel.',
    ],
    'popular' => [
        'getting-started',
        'website-settings',
        'pages',
        'media-library',
        'leads',
        'backup-export',
        'import-restore',
        'system-health-cache-tools',
    ],
    'docs' => [
        [
            'title' => 'Getting Started',
            'slug' => 'getting-started',
            'icon' => 'bi-compass',
            'description' => 'The recommended first-pass workflow for a new CMS handover.',
            'keywords' => ['start', 'dashboard', 'handover', 'first setup'],
            'sections' => [
                [
                    'heading' => 'Setup order',
                    'steps' => [
                        'Log in to the admin panel and confirm you can open the dashboard.',
                        'Update Website Settings first, including logo, favicon, phone, email, and social links.',
                        'Configure the main menu and footer so visitors can navigate the site.',
                        'Add pages, services, gallery items, blogs, FAQs, and testimonials.',
                        'Test the contact form and verify leads or contact messages appear in admin.',
                        'Review SEO settings, then take a backup before major client review or delivery.',
                    ],
                ],
                [
                    'heading' => 'Before handover',
                    'steps' => [
                        'Run System Health and resolve warnings that affect storage, cache, mail, or configuration.',
                        'Run a final QA checklist and print or save the report for delivery records.',
                        'Preview public pages on mobile and desktop before marking the project complete.',
                    ],
                ],
            ],
            'tips' => ['Use the dashboard quick actions for common modules.'],
            'related' => [
                ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'permission' => 'dashboard.view'],
                ['label' => 'Website Settings', 'route' => 'admin.website.settings.edit', 'permission' => 'website_settings.view'],
                ['label' => 'System Health', 'route' => 'admin.system-health.dashboard', 'permission' => 'system_health.view'],
            ],
        ],
        [
            'title' => 'Website Settings',
            'slug' => 'website-settings',
            'icon' => 'bi-sliders',
            'description' => 'Update branding, contact details, social links, and theme basics.',
            'keywords' => ['logo', 'favicon', 'contact', 'theme', 'colors'],
            'sections' => [
                [
                    'heading' => 'Branding and contact',
                    'steps' => [
                        'Open Website Settings and update the site name, tagline, phone, email, address, and social links.',
                        'Upload the main logo, white logo if used, favicon, and default Open Graph image.',
                        'Save changes and refresh the public site to confirm the brand appears correctly.',
                    ],
                ],
                [
                    'heading' => 'Theme customizer',
                    'steps' => [
                        'Open Theme Customizer to update public colors, fonts, layout style, and button radius.',
                        'Use brand colors with enough contrast for readable text.',
                        'Avoid leaving required branding or contact fields blank before delivery.',
                    ],
                ],
            ],
            'warnings' => ['Do not paste scripts, secrets, or tracking keys into fields that are not intended for them.'],
            'related' => [
                ['label' => 'Website Settings', 'route' => 'admin.website.settings.edit', 'permission' => 'website_settings.view'],
                ['label' => 'Theme Customizer', 'route' => 'admin.website.theme-settings.edit', 'permission' => 'theme_settings.view'],
            ],
        ],
        [
            'title' => 'Media Library',
            'slug' => 'media-library',
            'icon' => 'bi-folder2-open',
            'description' => 'Upload and reuse images safely across pages, galleries, services, and blocks.',
            'keywords' => ['images', 'upload', 'media', 'webp', 'jpg', 'png'],
            'sections' => [
                [
                    'heading' => 'Upload and use media',
                    'steps' => [
                        'Open Media Library and upload JPG, PNG, WEBP, or supported document files.',
                        'Use descriptive file names and alt text where the form supports it.',
                        'Select uploaded media from page, service, gallery, hero, or block image fields.',
                    ],
                ],
                [
                    'heading' => 'Image recommendations',
                    'steps' => [
                        'Use WEBP or optimized JPG for large photos.',
                        'Keep hero images wide and clear, usually around 1600px wide.',
                        'Use smaller images for thumbnails and gallery previews to keep pages fast.',
                        'Delete unused media carefully only after checking where the file is used.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Media Library', 'route' => 'admin.website.media-library.index', 'permission' => 'media_library.view'],
                ['label' => 'Gallery', 'route' => 'admin.gallery.index', 'permission' => 'gallery.view'],
            ],
        ],
        [
            'title' => 'Menu Builder',
            'slug' => 'menu-builder',
            'icon' => 'bi-menu-button-wide',
            'description' => 'Create menus, add links, sort items, and avoid broken navigation.',
            'keywords' => ['menu', 'navigation', 'links', 'nested'],
            'sections' => [
                [
                    'heading' => 'Manage menus',
                    'steps' => [
                        'Create or open a menu from the Menu Builder.',
                        'Add menu items using an internal route, page URL, or custom URL.',
                        'Use nested items only when the design supports dropdown navigation.',
                        'Change sort order and toggle status to control what visitors see.',
                    ],
                ],
            ],
            'warnings' => ['A wrong custom URL can create a broken public menu link. Test navigation after changes.'],
            'related' => [
                ['label' => 'Menus', 'route' => 'admin.menus.index', 'permission' => 'menus.view'],
            ],
        ],
        [
            'title' => 'Footer Builder',
            'slug' => 'footer-builder',
            'icon' => 'bi-layout-text-window-reverse',
            'description' => 'Update footer branding, link groups, social links, and copyright text.',
            'keywords' => ['footer', 'social', 'copyright', 'links'],
            'sections' => [
                [
                    'heading' => 'Footer content',
                    'steps' => [
                        'Update footer settings with logo, short description, copyright, and contact details.',
                        'Create footer sections for grouped links such as Company, Services, Support, or Legal.',
                        'Add links and social links, then verify every link opens correctly.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Footer Settings', 'route' => 'admin.website.footer.settings.edit', 'permission' => 'footer.view'],
                ['label' => 'Footer Sections', 'route' => 'admin.website.footer.sections.index', 'permission' => 'footer.view'],
                ['label' => 'Footer Links', 'route' => 'admin.website.footer.links.index', 'permission' => 'footer.view'],
                ['label' => 'Social Links', 'route' => 'admin.website.footer.social.index', 'permission' => 'footer.view'],
            ],
        ],
        [
            'title' => 'Pages & Page Builder',
            'slug' => 'pages',
            'icon' => 'bi-file-earmark-text',
            'description' => 'Create pages, edit content blocks, publish content, and manage SEO metadata.',
            'keywords' => ['pages', 'blocks', 'page builder', 'slug', 'seo'],
            'sections' => [
                [
                    'heading' => 'Create or edit pages',
                    'steps' => [
                        'Create a page with a clear title and short slug.',
                        'Add page content and featured image if needed.',
                        'Use Page Blocks or Homepage Sections for structured layouts when available.',
                        'Set meta title and meta description before publishing.',
                        'Toggle status to publish or hide the page.',
                    ],
                ],
            ],
            'warnings' => ['Changing a page slug may break old links, menu links, and search results.'],
            'related' => [
                ['label' => 'Pages', 'route' => 'admin.pages.index', 'permission' => 'pages.view'],
                ['label' => 'Page Blocks', 'route' => 'admin.website.page-blocks.index', 'permission' => 'page_blocks.view'],
            ],
        ],
        [
            'title' => 'Homepage / Hero Slider',
            'slug' => 'homepage-hero-slider',
            'aliases' => ['homepage', 'hero-slider'],
            'icon' => 'bi-images',
            'description' => 'Control homepage sections, hero slides, banners, and call-to-action buttons.',
            'keywords' => ['homepage', 'hero', 'slider', 'banner', 'cta'],
            'sections' => [
                [
                    'heading' => 'Hero slider',
                    'steps' => [
                        'Add a hero slide with heading, subtitle, button text, and button URL.',
                        'Upload a clear banner image that works on mobile and desktop.',
                        'Use sort order to control slide sequence.',
                        'Toggle status to hide seasonal or temporary slides.',
                    ],
                ],
                [
                    'heading' => 'Homepage sections',
                    'steps' => [
                        'Open Homepage Sections to edit content blocks shown on the homepage.',
                        'Keep headings short and make CTA buttons point to active pages.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Hero Sliders', 'route' => 'admin.hero-sliders.index', 'permission' => 'hero_sliders.view'],
                ['label' => 'Homepage Sections', 'route' => 'admin.website.homepage-sections.index', 'permission' => 'homepage_sections.view'],
            ],
        ],
        [
            'title' => 'Services / Gallery / Blog / FAQ / Testimonials',
            'slug' => 'content-modules',
            'aliases' => ['services', 'gallery', 'blog', 'faq', 'testimonials'],
            'icon' => 'bi-collection',
            'description' => 'Manage common website content modules and publishing status.',
            'keywords' => ['services', 'gallery', 'blog', 'faq', 'testimonials'],
            'sections' => [
                [
                    'heading' => 'Content workflow',
                    'steps' => [
                        'Add services with clear titles, short descriptions, icons, images, and sort order.',
                        'Add gallery items with optimized images and useful titles.',
                        'Create blog posts with category, slug, featured image, content, and SEO metadata.',
                        'Add FAQs with direct questions and helpful answers.',
                        'Add testimonials with client details, rating, and optional photo.',
                        'Use status and sort order to control public visibility and display order.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Services', 'route' => 'admin.services.index', 'permission' => 'services.view'],
                ['label' => 'Gallery', 'route' => 'admin.gallery.index', 'permission' => 'gallery.view'],
                ['label' => 'Blogs', 'route' => 'admin.blogs.index', 'permission' => 'blog.view'],
                ['label' => 'FAQs', 'route' => 'admin.faqs.index', 'permission' => 'faq.view'],
                ['label' => 'Testimonials', 'route' => 'admin.testimonials.index', 'permission' => 'testimonials.view'],
            ],
        ],
        [
            'title' => 'SEO Tools',
            'slug' => 'seo',
            'icon' => 'bi-search',
            'description' => 'Set meta titles, descriptions, schema, robots, sitemap, and page-specific SEO.',
            'keywords' => ['seo', 'meta', 'sitemap', 'robots', 'open graph', 'schema'],
            'sections' => [
                [
                    'heading' => 'SEO basics',
                    'steps' => [
                        'Use a unique meta title and meta description for important pages.',
                        'Set a default Open Graph image in Website Settings.',
                        'Review SEO Pages for route-specific metadata.',
                        'Check robots.txt and sitemap after publishing major pages.',
                        'Use Schema Markup only for valid structured data.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'SEO Pages', 'route' => 'admin.website.seo.pages.index', 'permission' => 'seo.view'],
                ['label' => 'SEO Settings', 'route' => 'admin.website.seo.settings.edit', 'permission' => 'seo.view'],
                ['label' => 'Schema Markup', 'route' => 'admin.website.seo.schema.index', 'permission' => 'seo.view'],
            ],
        ],
        [
            'title' => 'Leads / Contact Messages / Newsletter',
            'slug' => 'leads-contact-newsletter',
            'aliases' => ['leads', 'contact-messages', 'newsletter'],
            'icon' => 'bi-inbox',
            'description' => 'Handle enquiries, lead statuses, client follow-up, and newsletter subscribers.',
            'keywords' => ['leads', 'contact', 'messages', 'newsletter'],
            'sections' => [
                [
                    'heading' => 'Daily enquiry workflow',
                    'steps' => [
                        'Open Contact Messages and Leads regularly.',
                        'Review new submissions, update lead status, and add notes where supported.',
                        'Follow up using phone, email, or follow-up templates.',
                        'Review newsletter subscribers and avoid exporting or sharing subscriber lists publicly.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Leads', 'route' => 'admin.leads.index', 'permission' => 'leads.view'],
                ['label' => 'Contact Messages', 'route' => 'admin.contact-messages.index', 'permission' => 'contact_messages.view'],
                ['label' => 'Newsletter', 'route' => 'admin.newsletter-subscribers.index', 'permission' => 'newsletter.view'],
            ],
        ],
        [
            'title' => 'Proposal / Packages / Follow-up Templates',
            'slug' => 'proposals',
            'aliases' => ['packages', 'follow-up', 'follow-up-templates'],
            'icon' => 'bi-file-earmark-richtext',
            'description' => 'Prepare service packages, proposals, and manual follow-up messages.',
            'keywords' => ['proposal', 'packages', 'follow up', 'whatsapp'],
            'sections' => [
                [
                    'heading' => 'Sales workflow',
                    'steps' => [
                        'Create service packages with clear pricing, features, and status.',
                        'Create proposals using client details, package references, and proposal items.',
                        'Print or save proposals using the browser print or available print action.',
                        'Use follow-up templates to prepare consistent messages.',
                        'Open WhatsApp links manually when available; this CMS does not automate WhatsApp API messages.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Service Packages', 'route' => 'admin.service-packages.index', 'permission' => 'service_packages.view'],
                ['label' => 'Proposals', 'route' => 'admin.proposals.index', 'permission' => 'proposals.view'],
                ['label' => 'Follow-up Templates', 'route' => 'admin.follow-up-templates.index', 'permission' => 'follow_up_templates.view'],
            ],
        ],
        [
            'title' => 'Client Requirements / Project Tracker',
            'slug' => 'project-tracker',
            'aliases' => ['client-requirements', 'client-requirement', 'client-requirement-project-tracker'],
            'icon' => 'bi-kanban',
            'description' => 'Collect requirements, track delivery stages, tasks, notes, payments, and completion.',
            'keywords' => ['client requirements', 'project tracker', 'tasks', 'delivery'],
            'sections' => [
                [
                    'heading' => 'From requirement to delivery',
                    'steps' => [
                        'Create a requirement form and share the secure requirement link with the client.',
                        'Review submitted requirement details and uploaded files.',
                        'Create or link a project from the requirement when work starts.',
                        'Track project stage, expected delivery date, tasks, internal notes, and payment status.',
                        'Mark tasks complete and mark the project completed only after final approval.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Client Requirements', 'route' => 'admin.client-requirements.index', 'permission' => 'client_requirements.view'],
                ['label' => 'Project Tracker', 'route' => 'admin.client-projects.index', 'permission' => 'client_projects.view'],
            ],
        ],
        [
            'title' => 'Portfolio / Case Studies',
            'slug' => 'portfolio-case-studies',
            'aliases' => ['portfolio', 'case-study', 'case-studies'],
            'icon' => 'bi-window-stack',
            'description' => 'Publish completed work with screenshots, project story, features, and results.',
            'keywords' => ['portfolio', 'case study', 'completed project'],
            'sections' => [
                [
                    'heading' => 'Publish a case study',
                    'steps' => [
                        'Create a portfolio item for completed work.',
                        'Upload screenshots or thumbnail images that show the final result clearly.',
                        'Describe the problem, solution, key features, tech stack, and results.',
                        'Select a category and publish when the client approves public display.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Portfolio', 'route' => 'admin.portfolios.index', 'permission' => 'portfolios.view'],
                ['label' => 'Portfolio Categories', 'route' => 'admin.portfolio-categories.index', 'permission' => 'portfolio_categories.view'],
            ],
        ],
        [
            'title' => 'Backup / Export',
            'slug' => 'backup-export',
            'icon' => 'bi-database-down',
            'description' => 'Create safe backups before major changes and store exports responsibly.',
            'keywords' => ['backup', 'export', 'download'],
            'sections' => [
                [
                    'heading' => 'Backup rules',
                    'steps' => [
                        'Take a backup before imports, restore operations, bulk edits, deployment, or handover.',
                        'Download and store backup files in a private, access-controlled location.',
                        'Do not share private backups through public URLs or client-facing pages.',
                        'Delete old backups only after confirming a newer safe copy exists.',
                    ],
                ],
            ],
            'warnings' => ['Backups may contain private content. Treat them as sensitive data.'],
            'related' => [
                ['label' => 'Backups', 'route' => 'admin.backups.index', 'permission' => 'backups.view'],
                ['label' => 'Create Backup', 'route' => 'admin.backups.create', 'permission' => 'backups.create'],
            ],
        ],
        [
            'title' => 'Safe Import / Restore',
            'slug' => 'import-restore',
            'icon' => 'bi-arrow-counterclockwise',
            'description' => 'Preview content imports, choose safe modules, and review restore logs.',
            'keywords' => ['restore', 'import', 'preview', 'append', 'replace'],
            'sections' => [
                [
                    'heading' => 'Safe restore workflow',
                    'steps' => [
                        'Use preview mode first and review exactly what will be imported.',
                        'Select only the modules you intend to restore.',
                        'Prefer append mode for safer content addition.',
                        'Use replace mode only after taking a backup and confirming it will not remove needed records.',
                        'Do not import users, roles, permissions, passwords, or private server data.',
                        'Review restore logs after every import.',
                    ],
                ],
            ],
            'warnings' => ['Replace mode can overwrite content. Always preview and back up first.'],
            'related' => [
                ['label' => 'Import / Restore', 'route' => 'admin.restore.index', 'permission' => 'restore.view'],
                ['label' => 'Restore Logs', 'route' => 'admin.restore.logs', 'permission' => 'restore.logs'],
            ],
        ],
        [
            'title' => 'Demo Setup / Tenant Demo',
            'slug' => 'demo-setup',
            'icon' => 'bi-magic',
            'description' => 'Generate sample content and prepare client or tenant demo environments carefully.',
            'keywords' => ['demo', 'tenant', 'sample content', 'clone'],
            'sections' => [
                [
                    'heading' => 'Demo workflow',
                    'steps' => [
                        'Use Demo Setup to generate sample content only when demo data is needed.',
                        'If tenant demo tools are available, create or clone demos carefully and review generated URLs.',
                        'Check the public demo on mobile and desktop before sharing it with a client.',
                        'Reset demo content only when you are sure the current demo data can be replaced.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'Demo Setup', 'route' => 'admin.demo-setup.index', 'permission' => 'demo_setup.view'],
                ['label' => 'Tenant Templates', 'route' => 'admin.tenant-templates.index', 'permission' => 'tenant_templates.view'],
                ['label' => 'Site Cloner', 'route' => 'admin.tenant-cloner.create', 'permission' => 'tenant_cloner.clone'],
            ],
        ],
        [
            'title' => 'System Health / Cache Tools',
            'slug' => 'system-health-cache-tools',
            'aliases' => ['system-health', 'cache-tools'],
            'icon' => 'bi-shield-check',
            'description' => 'Run safe health checks, clear whitelisted caches, and verify storage links.',
            'keywords' => ['health', 'cache', 'storage link', 'optimize clear'],
            'sections' => [
                [
                    'heading' => 'Health and cache workflow',
                    'steps' => [
                        'Open System Health and review readiness checks before delivery.',
                        'Check storage link status if uploaded images do not appear.',
                        'Use Cache Tools to clear application, config, route, and view cache.',
                        'Use optimize clear when changes do not appear after deployment.',
                        'Use rebuild actions only when routes and config are stable.',
                    ],
                ],
            ],
            'warnings' => ['Do not run arbitrary server commands. Use only the safe buttons shown in admin.'],
            'related' => [
                ['label' => 'System Health', 'route' => 'admin.system-health.dashboard', 'permission' => 'system_health.view'],
                ['label' => 'Cache Tools', 'route' => 'admin.maintenance-tools.index', 'permission' => 'maintenance_tools.view'],
            ],
        ],
        [
            'title' => 'QA Checklist',
            'slug' => 'qa-checklist',
            'icon' => 'bi-ui-checks-grid',
            'description' => 'Run final checks for frontend, admin panel, forms, SEO, and delivery readiness.',
            'keywords' => ['qa', 'checklist', 'testing', 'delivery'],
            'sections' => [
                [
                    'heading' => 'Final QA workflow',
                    'steps' => [
                        'Create a QA run from a template or project if available.',
                        'Test homepage, pages, navigation, forms, galleries, blogs, and responsive layout.',
                        'Test admin login, create/edit flows, uploads, and permissions.',
                        'Check SEO metadata, sitemap, robots.txt, and error pages.',
                        'Mark each item pass, fail, or needs fix with notes.',
                        'Print the QA report for delivery records.',
                    ],
                ],
            ],
            'related' => [
                ['label' => 'QA Runs', 'route' => 'admin.qa-checklist-runs.index', 'permission' => 'qa_runs.view'],
                ['label' => 'QA Templates', 'route' => 'admin.qa-checklist-templates.index', 'permission' => 'qa_templates.view'],
            ],
        ],
        [
            'title' => 'Error Pages',
            'slug' => 'error-pages',
            'icon' => 'bi-file-earmark-break',
            'description' => 'Edit safe branded 404, 403, 500, 419, and 503 error page content.',
            'keywords' => ['404', '403', '500', '419', '503', 'error pages'],
            'sections' => [
                [
                    'heading' => 'Manage public error pages',
                    'steps' => [
                        'Open Error Pages and edit friendly titles, messages, and button links.',
                        'Preview each page from admin before delivery.',
                        'Test 404 by visiting a missing URL.',
                        'Keep public 500 pages generic and never include technical details.',
                    ],
                ],
            ],
            'warnings' => ['Do not show exception messages, stack traces, server paths, database errors, or secrets publicly.'],
            'related' => [
                ['label' => 'Error Pages', 'route' => 'admin.custom-error-pages.index', 'permission' => 'custom_error_pages.view'],
            ],
        ],
        [
            'title' => 'Deployment / Installer',
            'slug' => 'deployment-installer',
            'aliases' => ['deployment', 'installer'],
            'icon' => 'bi-rocket-takeoff',
            'description' => 'Review server readiness, installer lock, first admin user, and post-install checks.',
            'keywords' => ['deployment', 'installer', 'server', 'storage link', 'install lock'],
            'sections' => [
                [
                    'heading' => 'Deployment checklist',
                    'steps' => [
                        'Confirm server requirements, PHP extensions, database credentials, and writable storage.',
                        'Run the installer only during first setup. Grant platform access separately from the server CLI.',
                        'Confirm the install lock exists after installation.',
                        'Create the storage link and run System Health.',
                        'Disable debug mode for production and take a backup after successful setup.',
                    ],
                ],
            ],
            'warnings' => ['Do not expose the installer after installation. Do not share database credentials or app keys.'],
            'related' => [
                ['label' => 'System Health', 'route' => 'admin.system-health.dashboard', 'permission' => 'system_health.view'],
                ['label' => 'Cache Tools', 'route' => 'admin.maintenance-tools.index', 'permission' => 'maintenance_tools.view'],
            ],
        ],
        [
            'title' => 'Troubleshooting',
            'slug' => 'troubleshooting',
            'icon' => 'bi-tools',
            'description' => 'Common fixes for missing pages, images, mail, cache, permissions, and build issues.',
            'keywords' => ['troubleshooting', 'issue', 'broken', 'mail', 'permission', 'cache'],
            'sections' => [
                [
                    'heading' => 'Common issues',
                    'steps' => [
                        'Page not found: check page status, slug, menu URL, and route spelling.',
                        'Image not showing: check Media Library path, file existence, and storage link.',
                        'Menu link broken: verify custom URL starts with / for internal pages and points to an existing page.',
                        'Contact form not submitting: check validation messages, mail settings, and contact message records.',
                        'Mail not sending: review Mail Settings and send a safe test email.',
                        'Changes not appearing: clear application/view/config cache from Cache Tools.',
                        'Permission denied: confirm the user role has the required permission.',
                        'Route list or migration errors: read the error, take a backup, and avoid running destructive commands.',
                        'npm build error: check frontend syntax and dependencies in a local/dev environment.',
                    ],
                ],
            ],
            'tips' => ['Start with System Health when unsure; it gives a quick overview without exposing secrets.'],
            'related' => [
                ['label' => 'System Health', 'route' => 'admin.system-health.dashboard', 'permission' => 'system_health.view'],
                ['label' => 'Cache Tools', 'route' => 'admin.maintenance-tools.index', 'permission' => 'maintenance_tools.view'],
                ['label' => 'Activity Logs', 'route' => 'admin.activity-logs.index', 'permission' => 'activity_logs.view'],
            ],
        ],
    ],
];
