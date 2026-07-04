<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Redirect extends Model
{
    use SoftDeletes;

    public const TYPE_MANUAL = 'manual';
    public const TYPE_PAGE_SLUG_CHANGE = 'page_slug_change';
    public const TYPE_BLOG_SLUG_CHANGE = 'blog_slug_change';
    public const TYPE_SERVICE_SLUG_CHANGE = 'service_slug_change';
    public const TYPE_BROKEN_LINK_FIX = 'broken_link_fix';
    public const TYPE_SYSTEM = 'system';

    public const TYPES = [
        self::TYPE_MANUAL,
        self::TYPE_PAGE_SLUG_CHANGE,
        self::TYPE_BLOG_SLUG_CHANGE,
        self::TYPE_SERVICE_SLUG_CHANGE,
        self::TYPE_BROKEN_LINK_FIX,
        self::TYPE_SYSTEM,
    ];

    public const STATUS_CODES = [301, 302];

    protected $fillable = [
        'source_path',
        'target_url',
        'status_code',
        'type',
        'description',
        'is_active',
        'hits_count',
        'last_hit_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'is_active' => 'boolean',
            'hits_count' => 'integer',
            'last_hit_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
