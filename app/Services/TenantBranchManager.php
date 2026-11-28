<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantBranch;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TenantBranchManager
{
    public function save(Tenant $tenant, array $data, ?TenantBranch $branch = null): TenantBranch
    {
        return $this->withinBusiness($tenant, function (Tenant $tenant) use ($data, $branch): TenantBranch {
            $branch = $branch ? $tenant->branches()->findOrFail($branch->id) : $tenant->branches()->make();
            $matchingCode = $tenant->branches()->where('code', $data['code']);
            if ($branch->exists) {
                $matchingCode->whereKeyNot($branch->id);
            }
            if ($matchingCode->exists()) {
                throw ValidationException::withMessages(['code' => 'This branch code is already in use in this business.']);
            }

            if (! $branch->exists) {
                $branch->is_primary = ! $tenant->branches()->where('is_primary', true)->exists();
            }
            $branch->fill($data)->save();

            return $branch;
        });
    }

    public function changeStatus(Tenant $tenant, TenantBranch $branch, string $status): void
    {
        $this->withinBusiness($tenant, function (Tenant $tenant) use ($branch, $status): void {
            $branch = $tenant->branches()->findOrFail($branch->id);
            $branch->status = $status;
            if ($status === TenantBranch::INACTIVE) {
                app(\App\Services\Inventory\StockLedger::class)->assertLocationCanClose($tenant->id, $branch->id);
                $branch->is_primary = false;
            }
            $branch->save();
            $this->ensurePrimary($tenant);
        });
    }

    public function makePrimary(Tenant $tenant, TenantBranch $branch): void
    {
        $this->withinBusiness($tenant, function (Tenant $tenant) use ($branch): void {
            $branch = $tenant->branches()->findOrFail($branch->id);
            if ($branch->status !== TenantBranch::ACTIVE) {
                throw ValidationException::withMessages(['primary' => 'Activate this branch before making it primary.']);
            }
            if (! $branch->is_primary) {
                $tenant->branches()->where('is_primary', true)->update(['is_primary' => false]);
                $branch->is_primary = true;
                $branch->save();
            }
        });
    }

    private function ensurePrimary(Tenant $tenant): void
    {
        if ($tenant->branches()->where('is_primary', true)->exists()) {
            return;
        }

        $firstActive = $tenant->branches()->active()->oldest('id')->first();
        if ($firstActive) {
            $firstActive->is_primary = true;
            $firstActive->save();
        }
    }

    private function withinBusiness(Tenant $tenant, Closure $change): mixed
    {
        return DB::transaction(function () use ($tenant, $change): mixed {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            Gate::authorize('manageBusinessBranches', $tenant);
            $module = app(ModuleEntitlements::class)->forBusiness($tenant)['modules'][ModuleEntitlements::BRANCHES];
            abort_unless($module['enabled'], 403, 'Multi-Branch Management is unavailable in this business.');

            return $change($tenant);
        }, 3);
    }
}
