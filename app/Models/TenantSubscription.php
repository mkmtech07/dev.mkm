<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TenantSubscription extends Model
{
    use SoftDeletes;

    public const STATUSES = ['trial', 'active', 'pending', 'due', 'overdue', 'expired', 'cancelled'];

    public const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid', 'refunded'];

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
