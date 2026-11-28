<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Erp\EnterpriseAccess;
use App\Services\Erp\IntegrationHealth;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class IntegrationHealthController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, EnterpriseAccess $access, IntegrationHealth $health): Response
    {
        $context = $access->context($request);
        $checks = array_map(fn (array $metrics) => array_map('intval', $metrics), $health->checks($context));

        return ($request->expectsJson() ? response()->json(['checks' => $checks])
            : response()->view('admin.business.erp.health', compact('tenant', 'context', 'checks')))
            ->header('Cache-Control', 'private, no-store');
    }
}
