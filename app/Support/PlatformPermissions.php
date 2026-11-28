<?php

namespace App\Support;

class PlatformPermissions
{
    /** Permission namespaces for global administration, data, or configuration. */
    public const PROTECTED_PREFIXES = [
        'roles.', 'permissions.', 'users.roles.',
        'tenants.', 'tenant_templates.', 'tenant_cloner.', 'tenant_clone_logs.',
        'subscriptions.', 'subscription_plans.', 'tenant_subscriptions.', 'tenant_payments.', 'tenant_invoices.', 'module_manager.',
        'backups.', 'restore.', 'system_health.', 'maintenance_tools.', 'maintenance.',
        'demo_setup.', 'mail_settings.', 'mail_logs.', 'email_automation.', 'activity_logs.', 'custom_error_pages.',
        'email_templates.', 'redirects.', 'broken_links.',
        'qa_runs.', 'qa_templates.', 'portfolio_categories.',
    ];

    /** Mutations of other shared records; read/use permissions remain available. */
    public const PROTECTED_PERMISSIONS = [
        'follow_up_templates.create', 'follow_up_templates.edit', 'follow_up_templates.delete',
        'service_packages.create', 'service_packages.edit', 'service_packages.delete', 'service_packages.status',
        'notifications.mark_read', 'notifications.delete',
    ];

    public static function isProtected(string $permission): bool
    {
        $permission = strtolower($permission);
        if (in_array($permission, self::PROTECTED_PERMISSIONS, true)) {
            return true;
        }
        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (str_starts_with($permission, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
