<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PlatformAdministratorGuard
{
    /** Serialize every administrator removal with the same database row. */
    public function synchronized(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback): mixed {
            DB::table('platform_admin_lock')->where('id', 1)->lockForUpdate()->firstOrFail();

            return $callback();
        });
    }

    /** Call only while holding the coordination row lock. */
    public function canRemove(User $user): bool
    {
        return ! $user->isSuperAdmin() || User::query()->where('is_platform_admin', true)->count() > 1;
    }
}
