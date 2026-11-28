<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Services\BusinessWorkspace;
use App\Services\Billing\BillingAccess;
use App\Services\Billing\SalesReports;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\InventoryReports;
use App\Services\ModuleEntitlements;
use App\Services\Pos\PosAccess;
use App\Services\Pos\PosReports;
use App\Services\Quotations\QuotationAccess;
use App\Services\Quotations\QuotationReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BusinessWorkspaceController extends Controller
{
    public function home(Request $request, BusinessWorkspace $workspace): RedirectResponse
    {
        if ($workspace->selected($request, selectDefault: false) || ! $request->user()->hasPermission('dashboard.view')) {
            return to_route('admin.business.dashboard');
        }

        return to_route('admin.dashboard');
    }

    public function dashboard(Request $request, BusinessWorkspace $workspace, ModuleEntitlements $entitlements, BillingAccess $billing,
        SalesReports $reports, InventoryAccess $inventory, InventoryReports $inventoryReports, PosAccess $pos, PosReports $posReports,
        QuotationAccess $quotations, QuotationReports $quotationReports): View|RedirectResponse
    {
        $membership = $workspace->selected($request);
        if (! $membership && $request->user()->isSuperAdmin()) {
            return to_route('admin.dashboard');
        }

        $business = $membership?->tenant;
        $business?->loadCount(['memberships as active_members_count' => fn ($query) => $query->active()]);
        $branch = $workspace->selectedBranch($request, $membership);
        $branchCount = $activeBranchCount = $assignedMemberCount = 0;
        if ($membership) {
            $branchCount = $workspace->visibleBranches($membership)->count();
            $activeBranchCount = $workspace->availableBranches($request, $membership)->count();
            if ($branch) {
                $assignedMemberCount = $branch->memberships()->active()->count();
            } elseif ($membership->hasBusinessWideAccess()) {
                $assignedMemberCount = $business->memberships()->active()
                    ->whereHas('branches', fn ($query) => $query->active())->count();
            }
        }

        $customerCounts = null;
        $context = $workspace->dataContext($request);
        $modules = $entitlements->forContext($context);
        $branchModuleEnabled = $modules[ModuleEntitlements::BRANCHES]['enabled'] ?? false;
        $salesSummary = ($modules['billing']['enabled'] ?? false) && $billing->allows($context, 'summary')
            ? $reports->dashboard($context) : null;
        $inventorySummary = ($modules['inventory']['enabled'] ?? false) && $inventory->allows($context, 'stock')
            ? $inventoryReports->dashboard($context, ($modules['purchases']['enabled'] ?? false) && $inventory->allows($context, 'suppliers'),
                $inventory->allows($context, 'finance')) : null;
        $posSummary = ($modules['pos']['enabled'] ?? false) && $pos->allows($context, 'reports') ? $posReports->dashboard($context) : null;
        $quotationSummary = $quotations->allows($context, 'reports', $modules['quotations']['enabled'] ?? false)
            ? $quotationReports->totals($quotationReports->opportunities($quotationReports->records($context, []))) : null;
        if (($modules[ModuleEntitlements::CUSTOMERS]['enabled'] ?? false) && Gate::allows('viewAny', [TenantCustomer::class, $context])) {
            $customers = $context->businessRecords(TenantCustomer::class);
            $customerCounts = [
                'total' => $customers->count(),
                'active' => $customers->where('status', TenantCustomer::ACTIVE)->count(),
            ];
        }

        return view('admin.business.dashboard', compact(
            'business', 'membership', 'branch', 'branchCount', 'activeBranchCount', 'assignedMemberCount', 'customerCounts', 'branchModuleEnabled',
            'salesSummary', 'inventorySummary', 'posSummary', 'quotationSummary',
        ));
    }

    public function switch(Request $request, BusinessWorkspace $workspace): RedirectResponse
    {
        if ($request->input('workspace') === 'platform') {
            abort_unless($request->user()->isSuperAdmin(), 403);
            $workspace->selectBusiness($request, null);

            return to_route('admin.dashboard');
        }

        $id = (int) $request->validate(['workspace' => ['required', 'integer', 'min:1']])['workspace'];
        $membership = $workspace->available($request)->firstWhere('tenant_id', $id);
        abort_unless($membership, 403, 'This business is currently unavailable to your account.');

        $workspace->selectBusiness($request, $membership);

        return to_route('admin.business.dashboard');
    }

    public function switchBranch(Request $request, Tenant $tenant, BusinessWorkspace $workspace): RedirectResponse
    {
        $selection = $request->input('branch') === BusinessWorkspace::ALL_BRANCHES
            ? BusinessWorkspace::ALL_BRANCHES
            : (int) $request->validate(['branch' => ['required', 'integer', 'min:1']])['branch'];
        $workspace->selectBranch($request, $workspace->selected($request, selectDefault: false), $selection);

        return to_route('admin.business.dashboard');
    }
}
