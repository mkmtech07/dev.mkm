<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Erp\EnterpriseSettings;
use App\Services\Erp\OperationsAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SettingsController extends Controller
{
    public function __construct(private readonly OperationsAccess $access, private readonly EnterpriseSettings $settings) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'configure');
        $preferences = $this->settings->get($context);

        return response()->view('admin.business.erp.settings', compact('tenant', 'context', 'preferences'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Tenant $tenant): Response
    {
        $this->access->write($request, 'configure', fn ($context) => $this->settings->update($context, $request->all()));

        return $request->expectsJson() ? response()->noContent() : to_route('admin.business.erp.settings', $tenant)->with('success', 'ERP settings saved.');
    }
}
