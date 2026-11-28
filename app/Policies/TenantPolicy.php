<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;

class TenantPolicy
{
    public function manageBusinessSettings(User $user, Tenant $tenant): bool
    {
        return $this->manageBusinessMembers($user, $tenant);
    }

    public function manageBusinessMembers(User $user, Tenant $tenant): bool
    {
        return $this->activeMembership($user, $tenant)?->hasBusinessWideAccess() ?? false;
    }

    public function manageBusinessBranches(User $user, Tenant $tenant): bool
    {
        return $this->manageBusinessMembers($user, $tenant);
    }

    public function manageBusinessOwners(User $user, Tenant $tenant): bool
    {
        return $this->activeMembership($user, $tenant)?->isActiveOwner() ?? false;
    }

    public function viewBusinessPlan(User $user, Tenant $tenant): bool
    {
        return $this->manageBusinessMembers($user, $tenant);
    }

    private function activeMembership(User $user, Tenant $tenant): ?TenantMembership
    {
        if ($tenant->status !== Tenant::STATUS_ACTIVE) {
            return null;
        }

        return $tenant->memberships()->active()->where('user_id', $user->id)->first();
    }
}
