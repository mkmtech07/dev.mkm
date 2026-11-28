<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Models\TenantMembership;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BusinessWorkspace
{
    public const SESSION_KEY = 'business_workspace_tenant_id';
    public const BRANCH_SESSION_KEY = 'business_workspace_branch';
    public const ALL_BRANCHES = 'all';

    public function hasEligibleBusiness(User $user): bool
    {
        return $this->eligibleMemberships($user)->exists();
    }

    /** @return Collection<int, TenantMembership> */
    public function available(Request $request): Collection
    {
        if (! $request->attributes->has(self::class)) {
            $memberships = $this->eligibleMemberships($request->user())
                ->with(['tenant' => fn ($query) => $query->active()])
                ->get()
                ->filter(fn (TenantMembership $membership) => $membership->tenant instanceof Tenant)
                ->sortBy([['tenant.name', 'asc'], ['tenant_id', 'asc']])
                ->values();

            $request->attributes->set(self::class, $memberships);
        }

        return $request->attributes->get(self::class);
    }

    public function selected(Request $request, bool $selectDefault = true): ?TenantMembership
    {
        $id = $request->session()->get(self::SESSION_KEY);
        if ($id !== null) {
            $membership = $this->available($request)->firstWhere('tenant_id', $id);
            if ($membership) {
                return $membership;
            }

            $this->selectBusiness($request, null);
        }

        if (! $selectDefault || $request->user()->isSuperAdmin()) {
            return null;
        }

        $membership = $this->available($request)->first();
        if ($membership) {
            $this->selectBusiness($request, $membership);
        }

        return $membership;
    }

    public function selectBusiness(Request $request, ?TenantMembership $membership): void
    {
        $session = $request->session();
        if (! $membership) {
            $session->forget([self::SESSION_KEY, self::BRANCH_SESSION_KEY]);

            return;
        }

        if ($session->get(self::SESSION_KEY) !== $membership->tenant_id) {
            $session->forget(self::BRANCH_SESSION_KEY);
        }
        $session->put(self::SESSION_KEY, $membership->tenant_id);
    }

    public function dataContext(Request $request): ?BusinessDataContext
    {
        $membership = $this->selected($request, selectDefault: false);
        $branch = $this->selectedBranch($request, $membership);
        if (! $membership || (! $branch && ! $membership->hasBusinessWideAccess())) {
            return null;
        }

        return new BusinessDataContext($membership, $branch);
    }

    /** Lock against changes to branch access and roles, then re-resolve before writing. */
    public function writeData(Request $request, BusinessDataContext $current, Closure $write): mixed
    {
        return DB::transaction(function () use ($request, $current, $write) {
            $tenantId = $current->tenant()->id;
            $tenant = Tenant::query()->active()->lockForUpdate()->find($tenantId);
            abort_unless($tenant, 403);
            $membership = $tenant->memberships()->active()->where('user_id', $request->user()->id)->lockForUpdate()->first(['id']);
            abort_unless($membership, 403);

            $request->attributes->remove(self::class);
            $request->attributes->remove($this->branchCacheKey($current->membership));
            $fresh = $this->dataContext($request);
            abort_unless($fresh?->tenant()->id === $tenantId, 403);

            return $write($fresh);
        }, 3);
    }

    /** @return Builder<TenantBranch> */
    public function visibleBranches(TenantMembership $membership): Builder
    {
        $branches = TenantBranch::query()->where('tenant_id', $membership->tenant_id);
        if (! $membership->hasBusinessWideAccess()) {
            $branches->active()->whereHas('memberships', fn (Builder $query) => $query->active()->whereKey($membership->id));
        }

        return $branches;
    }

    /** @return Collection<int, TenantBranch> */
    public function availableBranches(Request $request, TenantMembership $membership): Collection
    {
        $key = $this->branchCacheKey($membership);
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $this->visibleBranches($membership)->active()
                ->orderByDesc('is_primary')->orderBy('name')->orderBy('id')->get());
        }

        return $request->attributes->get($key);
    }

    private function branchCacheKey(TenantMembership $membership): string
    {
        return self::class.'.branches.'.$membership->id;
    }

    public function selectedBranch(Request $request, ?TenantMembership $membership): ?TenantBranch
    {
        $session = $request->session();
        if (! $membership) {
            $session->forget(self::BRANCH_SESSION_KEY);

            return null;
        }

        $selection = $session->get(self::BRANCH_SESSION_KEY);
        $value = data_get($selection, 'tenant_id') === $membership->tenant_id ? data_get($selection, 'branch') : null;
        if ($value === self::ALL_BRANCHES && $membership->hasBusinessWideAccess()) {
            return null;
        }

        $eligible = $this->availableBranches($request, $membership);
        $branch = is_int($value) ? $eligible->firstWhere('id', $value) : null;
        if ($branch) {
            return $branch;
        }

        $session->forget(self::BRANCH_SESSION_KEY);
        $branch = $eligible->first();
        if ($branch) {
            $this->rememberBranch($request, $membership, $branch->id);
        }

        return $branch;
    }

    public function selectBranch(Request $request, TenantMembership $membership, int|string $value): void
    {
        $eligible = $value === self::ALL_BRANCHES
            ? $membership->hasBusinessWideAccess()
            : $this->availableBranches($request, $membership)->contains('id', $value);

        abort_unless($eligible, 403, 'This branch is currently unavailable to your account.');
        $this->rememberBranch($request, $membership, $value);
    }

    private function rememberBranch(Request $request, TenantMembership $membership, int|string $value): void
    {
        $request->session()->put(self::BRANCH_SESSION_KEY, ['tenant_id' => $membership->tenant_id, 'branch' => $value]);
    }

    private function eligibleMemberships(User $user): HasMany
    {
        return $user->tenantMemberships()->active()->whereHas('tenant', fn ($query) => $query->active());
    }
}
