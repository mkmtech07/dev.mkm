<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<string, array<int, string>> */
    private array $modules = [
        'Redirects' => [
            'redirects.view',
            'redirects.create',
            'redirects.edit',
            'redirects.delete',
            'redirects.status',
        ],
        'Broken Links' => [
            'broken_links.view',
            'broken_links.edit',
            'broken_links.delete',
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

        foreach (['super-admin', 'admin', 'editor'] as $roleSlug) {
            $this->syncRole($roleSlug);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')->whereIn('slug', $this->slugs())->pluck('id');
        if (Schema::hasTable('permission_role') && $permissionIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->whereIn('slug', $this->slugs())->delete();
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

    /** @return array<int, string> */
    private function slugs(): array
    {
        return collect($this->modules)->flatten()->all();
    }
};
