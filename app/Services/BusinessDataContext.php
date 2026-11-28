<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Models\TenantMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Resolve through BusinessWorkspace for the current authenticated request. */
final readonly class BusinessDataContext
{
    public function __construct(public TenantMembership $membership, public ?TenantBranch $branch) {}

    public function tenant(): Tenant
    {
        return $this->membership->tenant;
    }

    /**
     * @template TModel of Model
     * @param class-string<TModel> $model
     * @return HasMany<TModel, Tenant>
     */
    public function businessRecords(string $model): HasMany
    {
        return $this->tenant()->hasMany($model, 'tenant_id');
    }

    /**
     * @template TModel of Model
     * @param class-string<TModel> $model
     * @return Builder<TModel>
     */
    public function branchRecords(string $model, bool $includeInactiveForBusinessWide = false): Builder
    {
        $branches = $this->tenant()->branches()->select('tenant_branches.id');
        if (! $includeInactiveForBusinessWide || $this->branch || ! $this->membership->hasBusinessWideAccess()) {
            $branches->active();
        }
        if ($this->branch) {
            $branches->whereKey($this->branch->id);
        }

        $records = $this->businessRecords($model)->getQuery();

        return $records->whereIn($records->getModel()->qualifyColumn('branch_id'), $branches);
    }

    public function requireBranch(): TenantBranch
    {
        abort_unless($this->branch, 403, 'Select an active branch before performing this operation.');

        return $this->branch;
    }
}
