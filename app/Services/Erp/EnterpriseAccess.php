<?php

namespace App\Services\Erp;

use App\Enums\BusinessRole;
use App\Services\Accounting\AccountingAccess;
use App\Services\Billing\BillingAccess;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\Crm\CrmAccess;
use App\Services\Ecommerce\StoreAccess;
use App\Services\Hr\HrAccess;
use App\Services\Inventory\InventoryAccess;
use App\Services\ModuleEntitlements;
use App\Services\Payroll\PayrollAccess;
use App\Services\Pos\PosAccess;
use App\Services\Quotations\QuotationAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class EnterpriseAccess
{
    public function __construct(
        private readonly BusinessWorkspace $workspace,
        private readonly ModuleEntitlements $entitlements,
        private readonly BillingAccess $billing,
        private readonly AccountingAccess $accounting,
        private readonly InventoryAccess $inventory,
        private readonly QuotationAccess $quotations,
        private readonly CrmAccess $crm,
        private readonly StoreAccess $store,
        private readonly PosAccess $pos,
        private readonly HrAccess $hr,
        private readonly PayrollAccess $payroll,
        private readonly OperationsAccess $operations,
    ) {}

    public function allows(?BusinessDataContext $context, ?array $modules = null): bool
    {
        $modules ??= $this->entitlements->forContext($context);

        return $context
            && ($modules[ModuleEntitlements::ERP]['enabled'] ?? false)
            && ($context->membership->hasBusinessWideAccess()
                || ($context->branch && in_array($context->membership->role, [BusinessRole::Manager, BusinessRole::Accountant], true)));
    }

    public function navigation(?BusinessDataContext $context, array $modules): array
    {
        $newWorkspaces = $this->operations->granted($context, $modules) && Schema::hasTable('erp_settings');
        $projects = $newWorkspaces && $this->operations->allows($context, 'projects', $modules)
            && ($this->operations->allows($context, 'operate', $modules) || app(Projects::class)->records($context)->exists());
        if (! $this->allows($context, $modules)) {
            return $projects ? ['projects' => 'Projects and Tasks', 'reminders' => 'ERP Reminders'] : [];
        }
        $sources = $this->sources($context, $modules);

        return array_filter([
            'dashboard' => 'Enterprise Dashboard',
            'approvals' => $this->approvalsAvailable($context, $sources) ? 'Approval Inbox' : null,
            'health' => $this->healthAvailable($sources) || ($newWorkspaces && $this->operations->allows($context, 'finance', $modules)
                && ($sources['billing'] || $sources['quotations'] || $sources['expenses'])) ? 'Integration Health' : null,
            'procurement' => $this->procurementAvailable($sources) ? 'Procurement Planning' : null,
            'requisitions' => $this->procurementAvailable($sources) && Schema::hasTable('erp_purchase_requisitions') ? 'Purchase Requisitions' : null,
            'budgets' => $newWorkspaces ? 'Budgets and Cost Centers' : null,
            'projects' => $projects ? 'Projects and Tasks' : null,
            'assets' => $newWorkspaces ? 'Fixed Assets' : null,
            'reports' => $newWorkspaces ? 'Enterprise Reports' : null,
            'settings' => $newWorkspaces && $this->operations->allows($context, 'configure', $modules) ? 'ERP Settings' : null,
            'reminders' => $newWorkspaces ? 'ERP Reminders' : null,
        ]);
    }

    public function context(Request $request): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context), 403);

        return $context;
    }

    public function write(Request $request, Closure $action): mixed
    {
        $context = $this->context($request);
        $scope = (int) $request->validate(['scope_id' => 'required|integer|min:0'])['scope_id'];
        abort_unless($scope === ($context->branch?->id ?? 0), 403);

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($scope, $action) {
            abort_unless($scope === ($fresh->branch?->id ?? 0), 403);
            return $action($fresh, $this->sources($fresh));
        });
    }

    /** Source permissions are checked in addition to the effective grants, including on direct data requests. */
    public function sources(BusinessDataContext $context, ?array $modules = null): array
    {
        $modules ??= $this->entitlements->forContext($context);
        abort_unless($this->allows($context, $modules), 403);
        $enabled = fn (string $key): bool => $modules[$key]['enabled'] ?? false;

        return [
            'billing' => $enabled('billing') && $this->billing->allows($context, 'reports'),
            'accounting' => $this->accounting->allows($context, 'read', $modules),
            'expenses' => $this->accounting->allows($context, 'documents', $modules),
            'inventory' => $enabled('inventory') && $this->inventory->allows($context, 'stock'),
            'inventory_costs' => $enabled('inventory') && $this->inventory->allows($context, 'finance'),
            'purchases' => $enabled('purchases') && $this->inventory->allows($context, 'history'),
            'purchase_costs' => $enabled('purchases') && $this->inventory->allows($context, 'finance'),
            'quotations' => $this->quotations->allows($context, 'reports', $enabled('quotations')),
            'crm' => $enabled('crm') && $this->crm->visible($context, true),
            'ecommerce' => $enabled('ecommerce') && $this->store->visible($context, true),
            'pos' => $enabled('pos') && $this->pos->allows($context, 'reports'),
            'hr' => $enabled(ModuleEntitlements::HR) && $this->hr->allows($context, 'directory'),
            'payroll' => $this->payroll->allows($context, 'operate', $modules),
        ];
    }

    public function approvalsAvailable(BusinessDataContext $context, array $sources): bool
    {
        return $sources['inventory'] || (bool) app(ApprovalInbox::class)->available($context, $sources);
    }

    public function healthAvailable(array $sources): bool
    {
        return $sources['accounting'] || $sources['purchase_costs'] || $this->procurementAvailable($sources)
            || ($sources['billing'] && ($sources['inventory'] || $sources['pos'] || $sources['ecommerce'] || ($sources['crm'] && $sources['quotations'])));
    }

    public function procurementAvailable(array $sources): bool
    {
        return $sources['inventory'] && $sources['purchases'];
    }

    public function canOrder(BusinessDataContext $context, array $sources): bool
    {
        return $this->procurementAvailable($sources) && $context->branch && $this->inventory->allows($context, 'orders');
    }
}
