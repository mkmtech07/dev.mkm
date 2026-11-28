<?php

namespace App\Policies;

use App\Enums\BusinessRole;
use App\Models\User;
use App\Services\BusinessDataContext;

class TenantCustomerPolicy
{
    public function viewAny(User $user, ?BusinessDataContext $context): bool
    {
        return $context?->membership->user_id === $user->id
            && $context->membership->role !== BusinessRole::Staff;
    }

    public function create(User $user, ?BusinessDataContext $context): bool
    {
        return $this->viewAny($user, $context) && $context->membership->role !== BusinessRole::Accountant;
    }

    public function update(User $user, ?BusinessDataContext $context): bool
    {
        return $this->create($user, $context) && $context->membership->role !== BusinessRole::Cashier;
    }

    public function changeStatus(User $user, ?BusinessDataContext $context): bool
    {
        return $this->viewAny($user, $context) && $context->membership->hasBusinessWideAccess();
    }

    public function viewFullDetails(User $user, ?BusinessDataContext $context): bool
    {
        return $this->viewAny($user, $context) && $context->membership->role !== BusinessRole::Cashier;
    }
}
