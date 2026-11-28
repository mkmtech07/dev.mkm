<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('module_overrides')->nullable();
            $table->json('legacy_modules')->nullable();
        });
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->json('module_entitlements')->nullable();
        });
        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->string('access_type', 24)->nullable();
            $table->boolean('access_paused')->default(false);
        });

        DB::table('tenants')->whereNull('deleted_at')->where(function ($tenants): void {
            foreach (['tenant_memberships', 'tenant_branches', 'tenant_customers'] as $table) {
                $tenants->orWhereExists(fn ($rows) => $rows->selectRaw('1')->from($table)->whereColumn($table.'.tenant_id', 'tenants.id'));
            }
        })->update(['legacy_modules' => json_encode(['branches', 'customers'])]);
    }

    public function down(): void
    {
        Schema::table('tenant_subscriptions', fn (Blueprint $table) => $table->dropColumn(['access_type', 'access_paused']));
        Schema::table('subscription_plans', fn (Blueprint $table) => $table->dropColumn('module_entitlements'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['module_overrides', 'legacy_modules']));
    }
};
