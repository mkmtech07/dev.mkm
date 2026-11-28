<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionPlan extends Model
{
    use SoftDeletes;

    public const BILLING_CYCLES = ['monthly', 'quarterly', 'half_yearly', 'yearly', 'lifetime', 'custom'];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'price',
        'billing_cycle',
        'duration_days',
        'max_pages',
        'max_storage_mb',
        'max_leads',
        'features',
        'status',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_days' => 'integer',
            'max_pages' => 'integer',
            'max_storage_mb' => 'integer',
            'max_leads' => 'integer',
            'features' => 'array',
            'module_entitlements' => 'array',
            'status' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function tenantSubscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'custom')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return $this->status ? 'text-bg-success' : 'text-bg-secondary';
    }
}
