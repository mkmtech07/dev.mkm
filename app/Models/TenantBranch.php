<?php

namespace App\Models;

use App\Enums\BranchType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TenantBranch extends Model
{
    public const ACTIVE = 'active';
    public const INACTIVE = 'inactive';
    public const STATUSES = [self::ACTIVE, self::INACTIVE];

    protected $fillable = [
        'name', 'code', 'type', 'address', 'city', 'state', 'country', 'postal_code',
        'contact_person', 'phone', 'email',
    ];

    protected $attributes = ['status' => self::ACTIVE, 'is_primary' => false];

    protected function casts(): array
    {
        return ['type' => BranchType::class, 'is_primary' => 'boolean'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function memberships(): BelongsToMany
    {
        return $this->belongsToMany(TenantMembership::class, 'tenant_branch_memberships');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('tenant_branches.status', self::ACTIVE);
    }
}
