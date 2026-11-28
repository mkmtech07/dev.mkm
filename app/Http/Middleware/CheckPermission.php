<?php

namespace App\Http\Middleware;

use App\Support\PlatformPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        foreach ($permissions as $permission) {
            if (PlatformPermissions::isProtected($permission)) {
                abort_unless($user?->isSuperAdmin(), 403, 'Platform administrator access is required.');
            }
        }

        abort_unless($user && $user->hasAnyPermission($permissions), 403, 'You do not have permission to access this area.');

        return $next($request);
    }
}
