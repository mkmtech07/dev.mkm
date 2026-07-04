<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RolePermissionSeeder extends Seeder
{
    /** @var array<string, array<int, string>> */
    private const MODULES = [
        'Dashboard' => ['dashboard.view'],
        'Admin Help' => ['admin_help.view'],
        'System Health' => ['system_health.view', 'system_health.run', 'system_health.fix'],
        'Maintenance Tools' => ['maintenance_tools.view', 'maintenance_tools.run', 'maintenance_tools.logs'],
        'Custom Error Pages' => ['custom_error_pages.view', 'custom_error_pages.edit', 'custom_error_pages.preview', 'custom_error_pages.reset'],
        'Analytics' => ['analytics.view', 'analytics.visitors', 'analytics.page_views'],
        'Subscriptions' => ['subscriptions.dashboard'],
        'Subscription Plans' => ['subscription_plans.view', 'subscription_plans.create', 'subscription_plans.edit', 'subscription_plans.delete'],
        'Tenant Subscriptions' => ['tenant_subscriptions.view', 'tenant_subscriptions.create', 'tenant_subscriptions.edit', 'tenant_subscriptions.delete', 'tenant_subscriptions.renew'],
        'Tenant Payments' => ['tenant_payments.view', 'tenant_payments.create', 'tenant_payments.edit', 'tenant_payments.delete'],
        'Tenant Invoices' => ['tenant_invoices.view', 'tenant_invoices.create', 'tenant_invoices.edit', 'tenant_invoices.delete', 'tenant_invoices.print'],
        'Tenants' => ['tenants.view', 'tenants.create', 'tenants.edit', 'tenants.delete', 'tenants.settings', 'tenants.switch'],
        'Tenant Templates' => ['tenant_templates.view', 'tenant_templates.create', 'tenant_templates.edit', 'tenant_templates.delete'],
        'Tenant Cloner' => ['tenant_cloner.view', 'tenant_cloner.clone'],
        'Tenant Clone Logs' => ['tenant_clone_logs.view'],
        'Demo Setup' => ['demo_setup.view', 'demo_setup.run', 'demo_setup.logs'],
        'Pages' => ['pages.view', 'pages.create', 'pages.edit', 'pages.delete'],
        'Legal Pages' => ['legal_pages.view', 'legal_pages.create', 'legal_pages.edit', 'legal_pages.delete', 'legal_pages.publish'],
        'Redirects' => ['redirects.view', 'redirects.create', 'redirects.edit', 'redirects.delete', 'redirects.status'],
        'Broken Links' => ['broken_links.view', 'broken_links.edit', 'broken_links.delete'],
        'Blog' => ['blog.view', 'blog.create', 'blog.edit', 'blog.delete'],
        'Blog Categories' => ['blog_categories.view', 'blog_categories.create', 'blog_categories.edit', 'blog_categories.delete'],
        'Services' => ['services.view', 'services.create', 'services.edit', 'services.delete'],
        'Service Packages' => ['service_packages.view', 'service_packages.create', 'service_packages.edit', 'service_packages.delete', 'service_packages.status'],
        'About' => ['about.view', 'about.create', 'about.edit', 'about.delete'],
        'Testimonials' => ['testimonials.view', 'testimonials.create', 'testimonials.edit', 'testimonials.delete'],
        'Team Members' => ['team_members.view', 'team_members.create', 'team_members.edit', 'team_members.delete'],
        'Gallery' => ['gallery.view', 'gallery.create', 'gallery.edit', 'gallery.delete'],
        'FAQ' => ['faq.view', 'faq.create', 'faq.edit', 'faq.delete'],
        'Menus' => ['menus.view', 'menus.create', 'menus.edit', 'menus.delete'],
        'Footer' => ['footer.view', 'footer.edit'],
        'Website Settings' => ['website_settings.view', 'website_settings.edit'],
        'Theme Settings' => ['theme_settings.view', 'theme_settings.edit'],
        'Maintenance' => ['maintenance.view', 'maintenance.edit'],
        'Homepage Sections' => ['homepage_sections.view', 'homepage_sections.create', 'homepage_sections.edit', 'homepage_sections.delete'],
        'Page Blocks' => ['page_blocks.view', 'page_blocks.create', 'page_blocks.edit', 'page_blocks.delete'],
        'Hero Sliders' => ['hero_sliders.view', 'hero_sliders.create', 'hero_sliders.edit', 'hero_sliders.delete'],
        'Media Library' => ['media_library.view', 'media_library.create', 'media_library.edit', 'media_library.delete'],
        'Media Picker' => ['media_picker.use'],
        'SEO' => ['seo.view', 'seo.create', 'seo.edit', 'seo.delete'],
        'Leads' => ['leads.view', 'leads.create', 'leads.edit', 'leads.delete'],
        'Proposals' => ['proposals.view', 'proposals.create', 'proposals.edit', 'proposals.delete', 'proposals.print', 'proposals.status'],
        'Client Requirements' => ['client_requirements.view', 'client_requirements.create', 'client_requirements.edit', 'client_requirements.delete', 'client_requirements.status', 'client_requirements.files'],
        'Client Projects' => ['client_projects.view', 'client_projects.create', 'client_projects.edit', 'client_projects.delete', 'client_projects.status', 'client_projects.tasks', 'client_projects.notes', 'client_projects.print'],
        'Client Handover Notes' => ['client_handover_notes.view', 'client_handover_notes.create', 'client_handover_notes.edit', 'client_handover_notes.delete', 'client_handover_notes.print', 'client_handover_notes.status', 'client_handover_notes.public_link'],
        'QA Templates' => ['qa_templates.view', 'qa_templates.create', 'qa_templates.edit', 'qa_templates.delete'],
        'QA Runs' => ['qa_runs.view', 'qa_runs.create', 'qa_runs.edit', 'qa_runs.delete', 'qa_runs.status', 'qa_runs.approve', 'qa_runs.print'],
        'Portfolios' => ['portfolios.view', 'portfolios.create', 'portfolios.edit', 'portfolios.delete', 'portfolios.status'],
        'Portfolio Categories' => ['portfolio_categories.view', 'portfolio_categories.create', 'portfolio_categories.edit', 'portfolio_categories.delete'],
        'Newsletter' => ['newsletter.view', 'newsletter.create', 'newsletter.edit', 'newsletter.delete'],
        'Contact Messages' => ['contact_messages.view', 'contact_messages.delete'],
        'Backups' => ['backups.view', 'backups.create', 'backups.download', 'backups.delete'],
        'Restore' => ['restore.view', 'restore.create', 'restore.process', 'restore.logs'],
        'Notifications' => ['notifications.view', 'notifications.mark_read', 'notifications.delete'],
        'Email Templates' => ['email_templates.view', 'email_templates.create', 'email_templates.edit', 'email_templates.delete', 'email_templates.preview'],
        'Follow-up Templates' => ['follow_up_templates.view', 'follow_up_templates.create', 'follow_up_templates.edit', 'follow_up_templates.delete', 'follow_up_templates.preview', 'follow_up_templates.use'],
        'Email Automation' => ['email_automation.view', 'email_automation.edit'],
        'Mail Settings' => ['mail_settings.view', 'mail_settings.edit', 'mail_settings.test'],
        'Mail Logs' => ['mail_logs.view', 'mail_logs.delete'],
        'Activity Logs' => ['activity_logs.view'],
        'Roles' => ['roles.view', 'roles.create', 'roles.edit', 'roles.delete'],
        'Permissions' => ['permissions.view', 'permissions.create', 'permissions.edit', 'permissions.delete'],
        'User Roles' => ['users.roles.manage'],
    ];

    public function run(): void
    {
        $permissions = collect();
        foreach (self::MODULES as $module => $slugs) {
            foreach ($slugs as $slug) {
                $permission = Permission::withTrashed()->firstOrNew(['slug' => $slug]);
                $permission->fill([
                    'name' => Str::headline(str_replace('.', ' ', $slug)),
                    'module' => $module,
                    'description' => 'Allows '.strtolower(Str::headline(str_replace('.', ' ', $slug))).'.',
                    'status' => true,
                ]);
                $permission->deleted_at = null;
                $permission->save();
                $permissions->push($permission);
            }
        }

        $roles = [
            Role::SUPER_ADMIN => ['name' => 'Super Admin', 'description' => 'Unrestricted CMS access.'],
            'admin' => ['name' => 'Admin', 'description' => 'Full operational CMS access without access-control administration.'],
            'editor' => ['name' => 'Editor', 'description' => 'Website content and publishing access.'],
            'manager' => ['name' => 'Manager', 'description' => 'Customer enquiries, newsletters, and reporting access.'],
            'staff' => ['name' => 'Staff', 'description' => 'Limited day-to-day CMS access.'],
        ];

        foreach ($roles as $slug => $attributes) {
            $role = Role::withTrashed()->firstOrNew(['slug' => $slug]);
            $role->fill([...$attributes, 'status' => true]);
            $role->deleted_at = null;
            $role->save();

            $allowed = match ($slug) {
                Role::SUPER_ADMIN => $permissions,
                'admin' => $permissions->reject(fn (Permission $permission) => in_array($permission->module, ['Roles', 'Permissions', 'User Roles'], true)),
                'editor' => $permissions->filter(fn (Permission $permission) => in_array($permission->module, [
                    'Dashboard', 'Pages', 'Blog', 'Blog Categories', 'Services', 'About', 'Testimonials',
                    'Team Members', 'Gallery', 'FAQ', 'Menus', 'Footer', 'Legal Pages', 'Redirects', 'Broken Links', 'Homepage Sections',
                    'Page Blocks', 'Hero Sliders', 'Media Library', 'Media Picker', 'SEO', 'Maintenance', 'Email Templates',
                    'Admin Help',
                ], true)),
                'manager' => $permissions->filter(fn (Permission $permission) => in_array($permission->module, [
                    'Dashboard', 'System Health', 'Leads', 'Newsletter', 'Contact Messages', 'Notifications', 'Activity Logs',
                    'Follow-up Templates', 'Client Requirements', 'Client Projects', 'Client Handover Notes', 'QA Templates', 'QA Runs', 'Portfolios', 'Portfolio Categories',
                    'Admin Help',
                ], true)),
                default => $permissions->filter(fn (Permission $permission) => in_array($permission->slug, [
                    'dashboard.view', 'admin_help.view', 'leads.view', 'leads.create', 'leads.edit', 'contact_messages.view',
                ], true)),
            };

            $role->permissions()->sync($allowed->pluck('id')->all());
        }

        $mainAdmin = User::query()->oldest('id')->first();
        $superAdminRole = Role::query()->where('slug', Role::SUPER_ADMIN)->first();
        if ($mainAdmin && $superAdminRole) {
            $mainAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);
        }
    }
}
