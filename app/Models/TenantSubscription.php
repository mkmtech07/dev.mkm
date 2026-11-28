<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class TenantSubscription extends Model
{
    use SoftDeletes;

    public const STATUSES = ['trial', 'active', 'pending', 'due', 'overdue', 'expired', 'cancelled'];

    public const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid', 'refunded'];

    public const ACCESS_TYPES = ['monthly', 'annual', 'lifetime', 'trial', 'complimentary', 'contract'];

    public const RECURRING_DAYS = ['monthly' => 30, 'quarterly' => 90, 'half_yearly' => 182, 'annual' => 365];

    protected $fillable = [
        'tenant_id',
        'subscription_plan_id',
        'subscription_number',
        'start_date',
        'end_date',
        'trial_ends_at',
        'amount',
        'discount',
        'tax',
        'total_amount',
        'paid_amount',
        'due_amount',
        'status',
        'payment_status',
        'auto_renew',
        'access_type',
        'access_paused',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'trial_ends_at' => 'date',
            'amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'auto_renew' => 'boolean',
            'access_paused' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function accessType(): string
    {
        if ($this->status === 'trial') {
            return 'trial';
        }

        if ($this->access_type !== null) {
            return $this->access_type;
        }

        $cycle = $this->plan?->billing_cycle;

        return match ($cycle) {
            'yearly' => 'annual',
            'custom', null => 'contract',
            default => $cycle,
        };
    }

    public function usesEntitlementTerms(): bool
    {
        return $this->access_type !== null || $this->access_paused || $this->plan?->module_entitlements !== null;
    }

    public function accessExpiry(): ?Carbon
    {
        if ($this->accessType() === 'trial' && $this->trial_ends_at) {
            return $this->end_date?->lt($this->trial_ends_at) ? $this->end_date : $this->trial_ends_at;
        }

        return $this->end_date;
    }

    public function accessStatus(): string
    {
        return match (true) {
            $this->trashed() => 'removed',
            $this->access_paused => 'suspended',
            $this->status === 'cancelled', $this->status === 'expired' => $this->status,
            $this->start_date?->gt(today()) === true => 'upcoming',
            $this->accessExpiry()?->lt(today()) === true => 'expired',
            $this->subscription_plan_id !== null && (! $this->plan?->status || $this->plan->trashed()) => 'inactive_plan',
            ($this->accessType() === 'trial' || isset(self::RECURRING_DAYS[$this->accessType()])) && ! $this->accessExpiry() => 'missing_expiry',
            default => $this->status,
        };
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->plan();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(TenantPayment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(TenantInvoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', ['cancelled', 'expired']);
    }

    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query->whereNotNull('end_date')
            ->whereDate('end_date', '>=', today())
            ->whereDate('end_date', '<=', today()->addDays($days));
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'pending')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'trial' => 'text-bg-info',
            'active' => 'text-bg-success',
            'due' => 'text-bg-warning',
            'overdue', 'expired' => 'text-bg-danger',
            'cancelled' => 'text-bg-secondary',
            default => 'text-bg-light',
        };
    }

    public function paymentStatusBadgeClass(): string
    {
        return match ($this->payment_status) {
            'paid' => 'text-bg-success',
            'partial' => 'text-bg-warning',
            'refunded' => 'text-bg-info',
            default => 'text-bg-danger',
        };
    }

    public function isPastEndDate(): bool
    {
        return $this->end_date !== null && $this->end_date->isPast() && ! $this->end_date->isToday();
    }
}
