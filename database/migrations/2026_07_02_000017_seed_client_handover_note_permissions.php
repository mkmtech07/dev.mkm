<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<int, string> */
    private array $slugs = [
        'client_handover_notes.view',
        'client_handover_notes.create',
        'client_handover_notes.edit',
        'client_handover_notes.delete',
        'client_handover_notes.print',
        'client_handover_notes.status',
        'client_handover_notes.public_link',
    ];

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
                    'module' => 'Client Handover Notes',
                    'description' => 'Allows '.strtolower(Str::headline(str_replace('.', ' ', $slug))).'.',
                    'status' => true,
                    'deleted_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }

        $this->syncRole('super-admin');
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')->whereIn('slug', $this->slugs)->pluck('id');
        if (Schema::hasTable('permission_role') && $permissionIds->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->whereIn('slug', $this->slugs)->delete();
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
