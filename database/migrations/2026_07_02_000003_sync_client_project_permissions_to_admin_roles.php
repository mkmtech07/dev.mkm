<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<int, string> */
    private array $slugs = [
        'client_projects.view',
        'client_projects.create',
        'client_projects.edit',
        'client_projects.delete',
        'client_projects.status',
        'client_projects.tasks',
        'client_projects.notes',
        'client_projects.print',
    ];

    /** @var array<int, string> */
    private array $roleSlugs = ['super-admin', 'admin', 'manager'];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        foreach ($this->slugs as $slug) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                [
                    'name' => Str::headline(str_replace('.', ' ', $slug)),
                    'module' => 'Client Projects',
                    'description' => 'Allows '.strtolower(Str::headline(str_replace('.', ' ', $slug))).'.',
                    'status' => true,
                    'deleted_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }

        foreach ($this->roleSlugs as $roleSlug) {
            $this->syncRole($roleSlug);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $roleIds = DB::table('roles')->whereIn('slug', ['admin', 'manager'])->pluck('id');
        $permissionIds = DB::table('permissions')->whereIn('slug', $this->slugs)->pluck('id');

        if ($roleIds->isNotEmpty() && $permissionIds->isNotEmpty()) {
            DB::table('permission_role')
                ->whereIn('role_id', $roleIds)
                ->whereIn('permission_id', $permissionIds)
                ->delete();
        }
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
        $permissionIds = DB::table('permissions')->whereIn('slug', $this->slugs)->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table('permission_role')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }
};
