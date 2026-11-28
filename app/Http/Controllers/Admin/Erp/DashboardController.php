<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Erp\EnterpriseAccess;
use App\Services\Erp\EnterpriseDashboard;
use App\Services\Erp\EnterpriseSettings;
use App\Services\Billing\Gst;
use App\Services\Erp\ReportingWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

final class DashboardController extends Controller
{
    public function __construct(private readonly EnterpriseAccess $access, private readonly EnterpriseDashboard $dashboard,
        private readonly EnterpriseSettings $settings) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        return response()->view('admin.business.erp.dashboard', [
            ...$this->report($request),
            'tenant' => $tenant,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function data(Request $request, Tenant $tenant): JsonResponse
    {
        return response()->json($this->report($request))->header('Cache-Control', 'private, no-store');
    }

    private function report(Request $request): array
    {
        $context = $this->access->context($request);
        $fiscalStartMonth = $this->dashboard->fiscalStartMonth($context);
        if (! array_intersect_key($request->query(), array_flip(['from', 'to', 'year']))
            && Schema::hasTable('erp_settings') && $this->settings->get($context)['dashboard_period'] === 'financial_year') {
            $today = today(Gst::TIMEZONE);
            $request->query->set('year', $today->year - (int) ($today->month < $fiscalStartMonth));
        }
        $window = ReportingWindow::fromRequest($request, $fiscalStartMonth);

        return [
            'scope' => ['tenant_id' => $context->tenant()->id, 'branch_id' => $context->branch?->id, 'branch' => $context->branch?->name],
            'fiscal_start_month' => $fiscalStartMonth,
            'window' => $window,
            'sections' => $this->dashboard->sections($context, $window),
        ];
    }
}
