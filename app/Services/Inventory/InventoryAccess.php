<?php

namespace App\Services\Inventory;

use App\Enums\BusinessRole;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function allows(?BusinessDataContext $context, string $ability): bool
    {
        if (! $context || $context->membership->role === BusinessRole::Staff) {
            return false;
        }
        if ($context->membership->hasBusinessWideAccess()) {
            return true;
        }

        return match ($ability) {
            'stock' => true,
            'operate', 'orders' => $context->membership->role === BusinessRole::Manager,
            'history', 'suppliers' => in_array($context->membership->role, [BusinessRole::Manager, BusinessRole::Accountant], true),
            'finance' => $context->membership->role === BusinessRole::Accountant,
            default => false,
        };
    }

    public function enabled(?BusinessDataContext $context, string $module = 'inventory'): bool
    {
        return $this->modules->forContext($context)[$module]['enabled'] ?? false;
    }

    public function context(Request $request, string $ability, string $module = 'inventory'): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability) && $this->enabled($context, $module), 403);

        return $context;
    }

    public function write(Request $request, string $ability, Closure $write, string $module = 'inventory', bool $branch = true): mixed
    {
        $context = $this->context($request, $ability, $module);
        $branchId = $branch ? $context->requireBranch()->id : null;

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($ability, $module, $branchId, $write) {
            abort_unless($this->allows($fresh, $ability) && $this->enabled($fresh, $module), 403);
            abort_unless($branchId === null || $fresh->requireBranch()->id === $branchId, 403);

            return $write($fresh);
        });
    }

    public function branches(BusinessDataContext $context): \Illuminate\Database\Eloquent\Builder
    {
        return $this->workspace->visibleBranches($context->membership)->active();
    }

    public function records(BusinessDataContext $context, string $table, bool $scoped = true): Builder
    {
        $query = DB::table($table)->where($table.'.tenant_id', $context->tenant()->id);
        if ($scoped) {
            $query->whereIn($table.'.branch_id', $this->selectedBranches($context));
        }

        return $query;
    }

    public function transfers(BusinessDataContext $context): Builder
    {
        return $this->records($context, 'inventory_transfers', false)->where(function (Builder $query) use ($context) {
            $query->whereIn('inventory_transfers.branch_id', $this->selectedBranches($context))
                ->orWhereIn('inventory_transfers.destination_branch_id', $this->selectedBranches($context));
        });
    }

    public function selectedBranches(BusinessDataContext $context): \Illuminate\Database\Eloquent\Builder
    {
        return $this->branches($context)->when($context->branch, fn ($query) => $query->whereKey($context->branch->id))->select('tenant_branches.id');
    }
}
