<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\BusinessWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSelectedBusiness
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');
        $membership = app(BusinessWorkspace::class)->selected($request, selectDefault: false);

        abort_unless($tenant instanceof Tenant && $membership?->tenant_id === $tenant->id, 403, 'Select an active business before accessing this page.');

        return $next($request);
    }
}
