<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<string, array<int, string>> */
    private array $modules = [
        'Subscriptions' => ['subscriptions.dashboard'],
        'Subscription Plans' => [
            'subscription_plans.view',
            'subscription_plans.create',
            'subscription_plans.edit',
            'subscription_plans.delete',
        ],
        'Tenant Subscriptions' => [
            'tenant_subscriptions.view',
            'tenant_subscriptions.create',
            'tenant_subscriptions.edit',
            'tenant_subscriptions.delete',
            'tenant_subscriptions.renew',
        ],
        'Tenant Payments' => [
            'tenant_payments.view',
            'tenant_payments.create',
            'tenant_payments.edit',
            'tenant_payments.delete',
        ],
        'Tenant Invoices' => [
            'tenant_invoices.view',
            'tenant_invoices.create',
            'tenant_invoices.edit',
            'tenant_invoices.delete',
            'tenant_invoices.print',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        foreach ($this->modules as $module => $slugs) {
            foreach ($slugs as $slug) {
                DB::table('permissions')->updateOrInsert(
                    ['slug' => $slug],
                    [
                        'name' => Str::headline(str_replace('.', ' ', $slug)),
                        'module' => $module,
                        'description' => 'Allows '.strtolower(Str::headline(str_replace('.', ' ', $slug))).'.',
                        'status' => true,
                        'deleted_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                );
            }
        }

        $this->syncSuperAdmin();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $slugs = collect($this->modules)->flatten()->all();
        $permissionIds = DB::table('permissions')->whereIn('slug', $slugs)->pluck('id');

        if (Schema::hasTable('permission_role') && $permissionIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->whereIn('slug', $slugs)->delete();
    }

    private function syncSuperAdmin(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $roleId = DB::table('roles')->where('slug', 'super-admin')->value('id');
        if (! $roleId) {
            return;
        }

        $now = now();
        $slugs = collect($this->modules)->flatten()->all();
        $permissionIds = DB::table('permissions')->whereIn('slug', $slugs)->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table('permission_role')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }
};
