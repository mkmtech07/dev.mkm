<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RestoreLog extends Model
{
    use SoftDeletes;

    public const TYPE_CONTENT_IMPORT = 'content_import';
    public const TYPE_BACKUP_RESTORE = 'backup_restore';
    public const TYPE_TENANT_RESTORE = 'tenant_restore';

    public const TYPES = [
        self::TYPE_CONTENT_IMPORT,
        self::TYPE_BACKUP_RESTORE,
        self::TYPE_TENANT_RESTORE,
    ];

    public const MODE_PREVIEW = 'preview';
    public const MODE_APPEND = 'append';
    public const MODE_REPLACE = 'replace';

    public const MODES = [
        self::MODE_PREVIEW,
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
        'file_name',
        'file_path',
        'restore_type',
        'target_tenant_id',
        'mode',
        'status',
        'selected_modules',
        'restored_counts',
        'skipped_modules',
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
            'restored_counts' => 'array',
            'skipped_modules' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'created_by' => 'integer',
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

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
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

    public function modeBadgeClass(): string
    {
        return match ($this->mode) {
            self::MODE_REPLACE => 'text-bg-danger',
            self::MODE_APPEND => 'text-bg-primary',
            default => 'text-bg-info',
        };
    }

    public function statusLabel(): string
    {
        return self::label($this->status);
    }

    public function modeLabel(): string
    {
        return self::label($this->mode);
    }

    public function typeLabel(): string
    {
        return self::label($this->restore_type);
    }

    public static function label(?string $value): string
    {
        return $value ? str($value)->replace('_', ' ')->title()->toString() : 'Unknown';
    }
}
