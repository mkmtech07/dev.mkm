<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TenantCloneLog extends Model
{
    use SoftDeletes;

    public const TYPE_TEMPLATE_TO_TENANT = 'template_to_tenant';
    public const TYPE_TENANT_TO_TENANT = 'tenant_to_tenant';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PROCESSING,
        self::STATUS_COMPLETED,
        self::STATUS_FAILED,
    ];

    protected $fillable = [
        'tenant_template_id',
        'source_tenant_id',
        'target_tenant_id',
        'clone_type',
        'status',
        'selected_modules',
        'cloned_counts',
        'message',
        'started_at',
        'completed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'selected_modules' => 'array',
            'cloned_counts' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function tenantTemplate(): BelongsTo
    {
        return $this->belongsTo(TenantTemplate::class)->withTrashed();
    }

    public function sourceTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'source_tenant_id')->withTrashed();
    }

    public function targetTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'target_tenant_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'text-bg-success',
            self::STATUS_FAILED => 'text-bg-danger',
            self::STATUS_PROCESSING => 'text-bg-warning',
            default => 'text-bg-secondary',
        };
    }

    public function statusLabel(): string
    {
        return str($this->status)->replace('_', ' ')->title()->toString();
    }
}
