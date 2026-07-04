<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private string $slug = 'admin_help.view';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['slug' => $this->slug],
            [
                'name' => Str::headline(str_replace('.', ' ', $this->slug)),
                'module' => 'Admin Help',
                'description' => 'Allows viewing admin help and documentation.',
                'status' => true,
                'deleted_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        foreach (['super-admin', 'admin', 'editor', 'manager', 'staff'] as $roleSlug) {
            $this->syncRole($roleSlug);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')->where('slug', $this->slug)->value('id');
        if ($permissionId && Schema::hasTable('permission_role')) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
        }

        DB::table('permissions')->where('slug', $this->slug)->delete();
    }

    private function syncRole(string $roleSlug): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
        $permissionId = DB::table('permissions')->where('slug', $this->slug)->value('id');
        if (! $roleId || ! $permissionId) {
            return;
        }

        DB::table('permission_role')->updateOrInsert(
            ['role_id' => $roleId, 'permission_id' => $permissionId],
            ['created_at' => now(), 'updated_at' => now()],
        );
    }
};
