<?php

namespace App\Services\Ecommerce;

use App\Enums\BusinessRole;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StoreAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function allows(?BusinessDataContext $context, string $ability): bool
    {
        if (! $context) {
            return false;
        }
        if ($context->membership->hasBusinessWideAccess()) {
            return true;
        }

        return match ($context->membership->role) {
            BusinessRole::Manager => in_array($ability, ['read', 'fulfill', 'catalog'], true),
            BusinessRole::Accountant => in_array($ability, ['read', 'collect'], true),
            default => false,
        };
    }

    public function enabled(BusinessDataContext $context): bool
    {
        return $this->modules->forContext($context)['ecommerce']['enabled'] ?? false;
    }

    public function visible(?BusinessDataContext $context, bool $enabled): bool
    {
        return $this->allows($context, 'read') && Schema::hasTable('online_orders')
            && ($enabled || $this->orders($context)->exists());
    }

    public function context(Request $request, string $ability, bool $configuration = false): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability) && Schema::hasTable('online_orders'), 403);
        abort_unless($configuration ? $this->enabled($context) : $this->enabled($context) || $this->orders($context)->exists(), 403);

        return $context;
    }

    public function write(Request $request, string $ability, bool $configuration, Closure $action): mixed
    {
        $context = $this->context($request, $ability, $configuration);

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($context, $ability, $configuration, $action) {
            abort_unless($context->branch?->id === $fresh->branch?->id && $this->allows($fresh, $ability), 403);
            abort_unless(! $configuration || $this->enabled($fresh), 403);

            return $action($fresh);
        });
    }

    public function orders(BusinessDataContext $context): Builder
    {
        $branches = $this->workspace->visibleBranches($context->membership)
            ->when($context->branch, fn ($query) => $query->whereKey($context->branch->id))->select('tenant_branches.id');

        return DB::table('online_orders')->where('online_orders.tenant_id', $context->tenant()->id)
            ->whereIn('online_orders.branch_id', $branches);
    }
}
