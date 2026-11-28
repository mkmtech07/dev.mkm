<?php

namespace App\Http\Middleware;

use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireBusinessModule
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $modules = $this->entitlements->forContext($this->workspace->dataContext($request));
        abort_unless($modules[$module]['enabled'] ?? false, 403, 'This module is unavailable in the current business workspace.');

        return $next($request);
    }
}
