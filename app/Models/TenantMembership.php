<?php

namespace App\Models;

use App\Enums\BusinessRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TenantMembership extends Model
{
    public const ACTIVE = 'active';

    public const INACTIVE = 'inactive';

    protected $fillable = ['user_id', 'role', 'status'];

    protected $attributes = ['status' => self::ACTIVE];

    protected function casts(): array
    {
        return ['role' => BusinessRole::class];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(TenantBranch::class, 'tenant_branch_memberships');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE);
    }

    public function isActiveOwner(): bool
    {
        return $this->role === BusinessRole::Owner && $this->status === self::ACTIVE;
    }

    public function hasBusinessWideAccess(): bool
    {
        return $this->status === self::ACTIVE
            && in_array($this->role, [BusinessRole::Owner, BusinessRole::BusinessAdmin], true);
    }
}
