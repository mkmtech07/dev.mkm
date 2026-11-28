@php
    $sections = [
        'Overview' => [
            [null, 'house-door', [
                ['Dashboard', 'dashboard.view', 'admin.dashboard', ['admin.dashboard', 'dashboard']],
            ]],
            [null, 'bar-chart', [
                ['Analytics', 'analytics.view', 'admin.analytics.dashboard', ['admin.analytics.*']],
            ]],
        ],
        'Platform management' => [
            ['Business administration', 'buildings', [
                ['Businesses', 'tenants.view', 'admin.tenants.index', ['admin.tenants.*']],
                ['Module Manager', 'module_manager.manage', 'admin.modules.index', ['admin.modules.*', 'admin.subscription-plans.modules.*']],
            ]],
            ['Site provisioning', 'layers', [
                ['Tenant Templates', 'tenant_templates.view', 'admin.tenant-templates.index', ['admin.tenant-templates.*']],
                ['Site Cloner', 'tenant_cloner.view', 'admin.tenant-cloner.create', ['admin.tenant-cloner.create', 'admin.tenant-cloner.preview']],
                ['Demo Setup', 'demo_setup.view', 'admin.demo-setup.index', ['admin.demo-setup.*']],
                ['Clone Logs', 'tenant_clone_logs.view', 'admin.tenant-cloner.logs', ['admin.tenant-cloner.logs', 'admin.tenant-cloner.logs.*']],
            ]],
            ['Subscriptions', 'credit-card', [
                ['Dashboard', 'subscriptions.dashboard', 'admin.subscriptions.dashboard'],
                ['Plans', 'subscription_plans.view', 'admin.subscription-plans.index', ['admin.subscription-plans.index', 'admin.subscription-plans.show', 'admin.subscription-plans.create', 'admin.subscription-plans.edit']],
                ['Client Subscriptions', 'tenant_subscriptions.view', 'admin.tenant-subscriptions.index', ['admin.tenant-subscriptions.*']],
                ['Payments', 'tenant_payments.view', 'admin.tenant-payments.index', ['admin.tenant-payments.*']],
                ['Invoices', 'tenant_invoices.view', 'admin.tenant-invoices.index', ['admin.tenant-invoices.*']],
            ]],
        ],
        'Website' => [
            ['Site settings', 'sliders', [
                ['Website Settings', 'website_settings.view', 'admin.website.settings.edit', ['admin.settings.*', 'admin.website.settings.*']],
                ['Theme Customizer', 'theme_settings.view', 'admin.website.theme-settings.edit', ['admin.website.theme-settings.*']],
                ['Maintenance Mode', 'maintenance.view', 'admin.website.maintenance.edit', ['admin.website.maintenance.*']],
                ['Menus', 'menus.view', 'admin.menus.index', ['admin.menus.*']],
            ]],
            ['Content', 'file-earmark-text', [
                ['Pages', 'pages.view', 'admin.pages.index', ['admin.pages.*']],
                ['Homepage Sections', 'homepage_sections.view', 'admin.website.homepage-sections.index', ['admin.website.homepage-sections.*']],
                ['Page Blocks', 'page_blocks.view', 'admin.website.page-blocks.index', ['admin.website.page-blocks.*']],
                ['Hero Sliders', 'hero_sliders.view', 'admin.hero-sliders.index', ['admin.hero-sliders.*']],
                ['Services', 'services.view', 'admin.services.index', ['admin.services.*']],
                ['About Us', 'about.view', 'admin.about.index', ['admin.about.*']],
                ['Team Members', 'team_members.view', 'admin.team-members.index', ['admin.team-members.*']],
                ['Testimonials', 'testimonials.view', 'admin.testimonials.index', ['admin.testimonials.*']],
                ['FAQs', 'faq.view', 'admin.faqs.index', ['admin.faqs.*']],
                ['Legal Pages', 'legal_pages.view', 'admin.legal-pages.index', ['admin.legal-pages.*']],
            ]],
            ['Media & portfolio', 'images', [
                ['Media Library', 'media_library.view', 'admin.website.media-library.index', ['admin.website.media-library.*']],
                ['Gallery', 'gallery.view', 'admin.gallery.index', ['admin.gallery.*']],
                ['Portfolio', 'portfolios.view', 'admin.portfolios.index', ['admin.portfolios.*']],
                ['Portfolio Categories', 'portfolio_categories.view', 'admin.portfolio-categories.index', ['admin.portfolio-categories.*']],
            ]],
            ['Blog', 'journal-text', [
                ['Blog Posts', 'blog.view', 'admin.blogs.index', ['admin.blogs.*']],
                ['Blog Categories', 'blog_categories.view', 'admin.blog-categories.index', ['admin.blog-categories.*']],
            ]],
            ['Footer', 'layout-text-window-reverse', [
                ['Footer Settings', 'footer.view', 'admin.website.footer.settings.edit', ['admin.website.footer.settings.*']],
                ['Footer Sections', 'footer.view', 'admin.website.footer.sections.index', ['admin.website.footer.sections.*']],
                ['Footer Links', 'footer.view', 'admin.website.footer.links.index', ['admin.website.footer.links.*']],
                ['Footer Social Links', 'footer.view', 'admin.website.footer.social.index', ['admin.website.footer.social.*']],
            ]],
            ['SEO & links', 'search', [
                ['SEO Pages', 'seo.view', 'admin.website.seo.pages.index', ['admin.website.seo.pages.*']],
                ['SEO Settings', 'seo.view', 'admin.website.seo.settings.edit', ['admin.website.seo.settings.*']],
                ['Schema Markup', 'seo.view', 'admin.website.seo.schema.index', ['admin.website.seo.schema.*']],
                ['Redirects', 'redirects.view', 'admin.redirects.index', ['admin.redirects.*']],
                ['Broken Links', 'broken_links.view', 'admin.broken-links.index', ['admin.broken-links.*']],
            ]],
        ],
        'Client operations' => [
            ['Leads & proposals', 'person-lines-fill', [
                ['Leads / Enquiries', 'leads.view', 'admin.leads.index', ['admin.leads.*']],
                ['Proposals / Quotations', 'proposals.view', 'admin.proposals.index', ['admin.proposals.*']],
                ['Packages / Pricing', 'service_packages.view', 'admin.service-packages.index', ['admin.service-packages.*']],
                ['Follow-up Templates', 'follow_up_templates.view', 'admin.follow-up-templates.index', ['admin.follow-up-templates.*']],
            ]],
            ['Client delivery', 'clipboard-check', [
                ['Client Requirements', 'client_requirements.view', 'admin.client-requirements.index', ['admin.client-requirements.*']],
                ['Project Delivery', 'client_projects.view', 'admin.client-projects.index', ['admin.client-projects.*']],
                ['QA Runs', 'qa_runs.view', 'admin.qa-checklist-runs.index', ['admin.qa-checklist-runs.*']],
                ['QA Templates', 'qa_templates.view', 'admin.qa-checklist-templates.index', ['admin.qa-checklist-templates.*']],
                ['Handover Notes', 'client_handover_notes.view', 'admin.client-handover-notes.index', ['admin.client-handover-notes.*']],
            ]],
            ['Communication', 'envelope', [
                ['Notifications', 'notifications.view', 'admin.notifications.index', ['admin.notifications.*']],
                ['Contact Messages', 'contact_messages.view', 'admin.contact-messages.index', ['admin.contact-messages.*']],
                ['Newsletter Subscribers', 'newsletter.view', 'admin.newsletter-subscribers.index', ['admin.newsletter-subscribers.*']],
                ['Email Templates', 'email_templates.view', 'admin.email-templates.index', ['admin.email-templates.*']],
                ['Mail Settings', 'mail_settings.view', 'admin.mail-settings.edit', ['admin.mail-settings.*']],
                ['Email Automation', 'email_automation.view', 'admin.email-automation.edit', ['admin.email-automation.*']],
                ['Mail Logs', 'mail_logs.view', 'admin.mail-logs.index', ['admin.mail-logs.*']],
            ]],
        ],
        'Administration' => [
            ['System tools', 'gear', [
                ['System Health', 'system_health.view', 'admin.system-health.dashboard', ['admin.system-health.*']],
                ['Cache / Performance', 'maintenance_tools.view', 'admin.maintenance-tools.index', ['admin.maintenance-tools.*']],
                ['Error Pages', 'custom_error_pages.view', 'admin.custom-error-pages.index', ['admin.custom-error-pages.*']],
                ['Activity Logs', 'activity_logs.view', 'admin.activity-logs.index', ['admin.activity-logs.*']],
                ['Backups', 'backups.view', 'admin.backups.index', ['admin.backups.*']],
                ['Import / Restore', 'restore.view', 'admin.restore.index', ['admin.restore.*']],
            ]],
            ['Access control', 'shield-lock', [
                ['Roles', 'roles.view', 'admin.roles.index', ['admin.roles.*']],
                ['Permissions', 'permissions.view', 'admin.permissions.index', ['admin.permissions.*']],
                ['User Roles', 'users.roles.manage', 'admin.user-roles.index', ['admin.user-roles.*']],
            ]],
            [null, 'book', [
                ['Help / Documentation', 'admin_help.view', 'admin.help.index', ['admin.help.*']],
            ]],
        ],
    ];

    $permissions = [];
    foreach ($sections as $section => $groups) {
        $visibleGroups = [];
        foreach ($groups as [$label, $icon, $links]) {
            $visibleLinks = [];
            foreach ($links as $link) {
                [$linkLabel, $permission, $destination] = $link;
                if ($destination === 'admin.website.seo.settings.edit' && ! $adminUser->isSuperAdmin()) {
                    continue;
                }

                $permissions[$permission] ??= $adminUser->hasPermission($permission);
                if ($permissions[$permission]) {
                    $visibleLinks[] = [
                        'label' => $linkLabel,
                        'url' => route($destination),
                        'active' => request()->routeIs(...($link[3] ?? [$destination])),
                    ];
                }
            }

            if ($visibleLinks) {
                $visibleGroups[] = [$label, $icon, $visibleLinks];
            }
        }

        $sections[$section] = $visibleGroups;
    }
@endphp

@foreach($sections as $section => $groups)
    @if($groups)
        <div class="admin-nav-label">{{ $section }}</div>
        @foreach($groups as [$label, $icon, $links])
            @if($label)
                <x-admin.sidebar-group :label="$label" :icon="$icon" :active="in_array(true, array_column($links, 'active'), true)">
                    @foreach($links as $link)
                        <x-admin.sidebar-link :href="$link['url']" :active="$link['active']">{{ $link['label'] }}</x-admin.sidebar-link>
                    @endforeach
                </x-admin.sidebar-group>
            @else
                <x-admin.sidebar-link :href="$links[0]['url']" :icon="$icon" :active="$links[0]['active']">
                    {{ $links[0]['label'] }}
                </x-admin.sidebar-link>
            @endif
        @endforeach
    @endif
@endforeach
