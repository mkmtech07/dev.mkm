<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\ModuleEntitlements;
use Illuminate\View\View;

class BusinessPlanController extends Controller
{
    public function __invoke(Tenant $tenant, ModuleEntitlements $entitlements): View
    {
        return view('admin.business.plan', [
            'tenant' => $tenant, 'access' => $entitlements->forBusiness($tenant), 'registry' => $entitlements->registry(),
        ]);
    }
}
