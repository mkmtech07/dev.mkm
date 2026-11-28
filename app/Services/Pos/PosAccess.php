<?php

namespace App\Services\Pos;

use App\Enums\BusinessRole;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function allows(?BusinessDataContext $context, string $ability): bool
    {
        if (! $context) {
            return false;
        }

        $role = $context->membership->role;
        $wide = $context->membership->hasBusinessWideAccess();

        return match ($ability) {
            'manage' => $wide || $role === BusinessRole::Manager,
            'settings' => $wide,
            'operate', 'close' => $wide || in_array($role, [BusinessRole::Manager, BusinessRole::Cashier], true),
            'reports' => $wide || in_array($role, [BusinessRole::Manager, BusinessRole::Accountant], true),
            'read' => $role !== BusinessRole::Staff,
            default => false,
        };
    }

    public function context(Request $request, string $ability, bool $recovery = false): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability) && ($recovery || $this->enabled($context)), 403);

        return $context;
    }

    public function write(Request $request, string $ability, Closure $action, bool $recovery = false): mixed
    {
        $context = $this->context($request, $ability, $recovery);
        $branchId = $context->requireBranch()->id;
        abort_unless((int) $request->validate(['branch_id' => ['required', 'integer', 'min:1']])['branch_id'] === $branchId,
            403, 'The form belongs to a different branch.');

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($ability, $action, $recovery, $branchId) {
            abort_unless($fresh->requireBranch()->id === $branchId && $this->allows($fresh, $ability)
                && ($recovery || $this->enabled($fresh)), 403);

            return $action($fresh);
        });
    }

    public function enabled(BusinessDataContext $context): bool
    {
        return $this->modules->forContext($context)['pos']['enabled'] ?? false;
    }

    public function records(BusinessDataContext $context, string $table): Builder
    {
        return DB::table($table)->where($table.'.tenant_id', $context->tenant()->id)
            ->when($context->branch, fn (Builder $rows) => $rows->where($table.'.branch_id', $context->branch->id));
    }

    public function cashierRecords(BusinessDataContext $context, string $table): Builder
    {
        return $this->records($context, $table)->when($context->membership->role === BusinessRole::Cashier,
            fn (Builder $rows) => $rows->where($table.'.cashier_id', $context->membership->user_id));
    }
}
