<?php

namespace App\Services\Accounting;

use App\Enums\BusinessRole;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountingAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function allows(?BusinessDataContext $context, string $ability, ?array $modules = null): bool
    {
        if (! $context) {
            return false;
        }
        $modules ??= $this->modules->forContext($context);
        $role = $context->membership->role;
        $owner = $context->membership->hasBusinessWideAccess();
        $finance = $owner || $role === BusinessRole::Accountant;

        return match ($ability) {
            'settings' => ($modules['accounting']['enabled'] ?? false) && $owner,
            'read', 'post' => ($modules['accounting']['enabled'] ?? false) && $finance,
            'documents' => ($modules['expenses']['enabled'] ?? false) && ($finance || $role === BusinessRole::Manager),
            default => false,
        };
    }

    public function context(Request $request, string $ability): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability), 403);

        return $context;
    }

    public function write(Request $request, string $ability, Closure $action, bool $validateScope = true): mixed
    {
        $context = $this->context($request, $ability);
        $scope = $context->branch?->id;
        if ($validateScope) {
            $posted = (int) $request->validate(['scope_id' => 'required|integer|min:0'])['scope_id'];
            abort_unless($posted === ($scope ?? 0), 403, 'This form belongs to another branch or business scope.');
        }

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($ability, $action, $scope) {
            abort_unless($this->allows($fresh, $ability) && $fresh->branch?->id === $scope, 403);

            return $action($fresh);
        });
    }

    public function records(BusinessDataContext $context, string $table, bool $scoped = true): Builder
    {
        return DB::table($table)->where($table.'.tenant_id', $context->tenant()->id)
            ->when($scoped && $context->branch, fn (Builder $rows) => $rows->where($table.'.branch_id', $context->branch->id));
    }

    public function exactScope(BusinessDataContext $context, string $table): Builder
    {
        return $this->records($context, $table, false)->where($table.'.branch_id', $context->branch?->id);
    }
}
