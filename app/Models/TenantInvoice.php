<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TenantInvoice extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'unpaid', 'partial', 'paid', 'overdue', 'cancelled'];

    protected $fillable = [
        'tenant_id',
        'tenant_subscription_id',
        'invoice_number',
        'invoice_date',
        'due_date',
        'subtotal',
        'discount',
        'tax',
        'total',
        'paid_amount',
        'due_amount',
        'status',
        'notes',
        'terms',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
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

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', ['paid', 'cancelled']);
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'unpaid')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'paid' => 'text-bg-success',
            'partial' => 'text-bg-warning',
            'overdue' => 'text-bg-danger',
            'draft' => 'text-bg-secondary',
            'cancelled' => 'text-bg-dark',
            default => 'text-bg-light',
        };
    }
}
