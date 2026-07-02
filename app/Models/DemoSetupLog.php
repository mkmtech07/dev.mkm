<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DemoSetupLog extends Model
{
    use SoftDeletes;

    public const MODE_APPEND = 'append';
    public const MODE_REPLACE = 'replace';

    public const MODES = [
        self::MODE_APPEND,
        self::MODE_REPLACE,
    ];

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
        'demo_type',
        'target_tenant_id',
        'mode',
        'selected_modules',
        'seeded_counts',
        'skipped_modules',
        'status',
        'message',
        'started_at',
        'completed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'target_tenant_id' => 'integer',
            'selected_modules' => 'array',
            'seeded_counts' => 'array',
            'skipped_modules' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function targetTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'target_tenant_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function demoTypeLabel(): string
    {
        return str($this->demo_type ?: 'demo')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function modeLabel(): string
    {
        return str($this->mode ?: self::MODE_APPEND)->title()->toString();
    }

    public function modeBadgeClass(): string
    {
        return $this->mode === self::MODE_REPLACE ? 'text-bg-warning' : 'text-bg-info';
    }

    public function statusLabel(): string
    {
        return str($this->status ?: self::STATUS_PENDING)->replace('_', ' ')->title()->toString();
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
}
