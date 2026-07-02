<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<string, array<int, string>> */
    private array $modules = [
        'Portfolios' => [
            'portfolios.view',
            'portfolios.create',
            'portfolios.edit',
            'portfolios.delete',
            'portfolios.status',
        ],
        'Portfolio Categories' => [
            'portfolio_categories.view',
            'portfolio_categories.create',
            'portfolio_categories.edit',
            'portfolio_categories.delete',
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

        foreach (['super-admin', 'admin', 'manager'] as $roleSlug) {
            $this->syncRole($roleSlug);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $slugs = $this->slugs();
        $permissionIds = DB::table('permissions')->whereIn('slug', $slugs)->pluck('id');
        if (Schema::hasTable('permission_role') && $permissionIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->whereIn('slug', $slugs)->delete();
    }

    private function syncRole(string $roleSlug): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
        if (! $roleId) {
            return;
        }

        $now = now();
        $permissionIds = DB::table('permissions')->whereIn('slug', $this->slugs())->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table('permission_role')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    /**
     * @return array<int, string>
     */
    private function slugs(): array
    {
        return collect($this->modules)->flatten()->values()->all();
    }
};
