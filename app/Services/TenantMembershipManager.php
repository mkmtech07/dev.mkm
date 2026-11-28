<?php

namespace App\Services;

use App\Enums\BusinessRole;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TenantMembershipManager
{
    public function addExisting(Tenant $tenant, string $email, BusinessRole $role, bool $platform, array $branchIds = []): void
    {
        DB::transaction(function () use ($tenant, $email, $role, $platform, $branchIds): void {
            $user = $this->lockUserByEmail($email, 'email');
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $this->authorizeChange($tenant, $platform, $role === BusinessRole::Owner);

            if ($tenant->memberships()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This user already has a membership. Edit it to change their role or access.']);
            }

            $membership = $tenant->memberships()->create(['user_id' => $user->id, 'role' => $role]);
            $this->assignBranches($membership, $branchIds);
        }, 3);
    }

    public function createStaff(Tenant $tenant, array $account, BusinessRole $role, bool $platform, array $branchIds = []): void
    {
        DB::transaction(function () use ($tenant, $account, $role, $platform, $branchIds): void {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $this->authorizeChange($tenant, $platform, $role === BusinessRole::Owner);

            try {
                $user = User::create($account);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => 'This email already has an account. Add the existing user instead.']);
            }

            $membership = $tenant->memberships()->create(['user_id' => $user->id, 'role' => $role]);
            $this->assignBranches($membership, $branchIds);
        }, 3);
    }

    public function update(Tenant $tenant, TenantMembership $membership, BusinessRole $role, string $status, bool $platform, ?array $branchIds = null): void
    {
        DB::transaction(function () use ($tenant, $membership, $role, $status, $platform, $branchIds): void {
            User::query()->lockForUpdate()->findOrFail($membership->user_id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $membership = $tenant->memberships()->lockForUpdate()->findOrFail($membership->id);
            $this->authorizeChange($tenant, $platform, $role === BusinessRole::Owner || $membership->role === BusinessRole::Owner);

            $removesOwner = $role !== BusinessRole::Owner || $status !== TenantMembership::ACTIVE;
            if ($removesOwner && $membership->isActiveOwner() && ! $this->hasAnotherOwner($tenant, $membership->user_id)) {
                throw ValidationException::withMessages(['role' => 'Assign another active owner before changing this owner’s role or access.']);
            }

            $membership->update(['role' => $role, 'status' => $status]);
            if ($branchIds !== null) {
                $membership->branches()->syncWithPivotValues($branchIds, ['tenant_id' => $tenant->id]);
            }
        }, 3);
    }

    private function assignBranches(TenantMembership $membership, array $branchIds): void
    {
        if ($branchIds !== []) {
            $membership->branches()->syncWithPivotValues($branchIds, ['tenant_id' => $membership->tenant_id]);
        }
    }

    public function lockUserByEmail(string $email, string $field): User
    {
        return User::query()->where('email', $email)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages([$field => 'No user account was found with this email.']);
    }

    /** Call within the account deletion transaction, after locking the user. */
    public function wouldOrphanBusiness(User $user): bool
    {
        $ownedBusinessIds = $user->tenantMemberships()->active()
            ->where('role', BusinessRole::Owner->value)
            ->orderBy('tenant_id')
            ->pluck('tenant_id');

        foreach ($ownedBusinessIds as $id) {
            $tenant = Tenant::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $this->hasAnotherOwner($tenant, $user->id)) {
                return true;
            }
        }

        return false;
    }

    private function hasAnotherOwner(Tenant $tenant, int $userId): bool
    {
        return $tenant->activeOwners()->where('user_id', '!=', $userId)->lockForUpdate()->first(['id']) !== null;
    }

    private function authorizeChange(Tenant $tenant, bool $platform, bool $changesOwner): void
    {
        if ($platform) {
            abort_unless(auth()->user()?->isSuperAdmin(), 403);

            return;
        }

        Gate::authorize($changesOwner ? 'manageBusinessOwners' : 'manageBusinessMembers', $tenant);
    }
}
