<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TenantPayment extends Model
{
    use SoftDeletes;

    public const PAYMENT_METHODS = ['cash', 'bank_transfer', 'upi', 'cheque', 'card', 'online', 'other'];

    public const PAYMENT_STATUSES = ['pending', 'completed', 'failed', 'refunded'];

    protected $fillable = [
        'tenant_id',
        'tenant_subscription_id',
        'payment_number',
        'amount',
        'payment_method',
        'transaction_id',
        'payment_date',
        'payment_status',
        'notes',
        'receipt_file',
        'received_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(TenantSubscription::class, 'tenant_subscription_id');
    }

    public function tenantSubscription(): BelongsTo
    {
        return $this->subscription();
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('payment_status', 'completed');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'other')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->payment_status) {
            'completed' => 'text-bg-success',
            'pending' => 'text-bg-warning',
            'refunded' => 'text-bg-info',
            default => 'text-bg-danger',
        };
    }
}
