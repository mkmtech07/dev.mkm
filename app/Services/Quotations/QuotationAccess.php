<?php

namespace App\Services\Quotations;

use App\Enums\BusinessRole;
use App\Services\Billing\BillingAccess;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Http\Request;

class QuotationAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules,
        private readonly BillingAccess $billing) {}

    public function allows(?BusinessDataContext $context, string $ability, ?bool $enabled = null): bool
    {
        if (! $context || ! ($enabled ?? ($this->modules->forContext($context)['quotations']['enabled'] ?? false))) {
            return false;
        }
        $role = $context->membership->role;
        $wide = $context->membership->hasBusinessWideAccess();
        $manage = $wide || $role === BusinessRole::Manager;

        return match ($ability) {
            'read', 'reports' => $manage || $role === BusinessRole::Accountant,
            'manage' => $manage,
            'convert' => $manage && $this->billing->allows($context, 'write_invoice'),
            'settings' => $wide,
            default => false,
        };
    }

    public function context(Request $request, string $ability): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability), 403);

        return $context;
    }

    public function write(Request $request, string $ability, Closure $action, bool $branchWrite = true): mixed
    {
        $context = $this->context($request, $ability);
        $branchId = $branchWrite ? $context->requireBranch()->id : null;
        if ($branchId !== null) {
            abort_unless((int) $request->validate(['branch_id' => 'required|integer|min:1'])['branch_id'] === $branchId, 403);
        }

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($ability, $action, $branchId) {
            abort_unless($this->allows($fresh, $ability) && ($branchId === null || $fresh->requireBranch()->id === $branchId), 403);

            return $action($fresh);
        });
    }
}
