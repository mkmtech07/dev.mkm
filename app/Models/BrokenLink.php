<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BrokenLink extends Model
{
    use SoftDeletes;

    public const STATUS_OPEN = 'open';
    public const STATUS_IGNORED = 'ignored';
    public const STATUS_FIXED = 'fixed';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IGNORED,
        self::STATUS_FIXED,
    ];

    protected $fillable = [
        'path',
        'full_url',
        'referrer',
        'user_agent',
        'ip_hash',
        'hits_count',
        'status',
        'last_seen_at',
        'fixed_redirect_id',
    ];

    protected function casts(): array
    {
        return [
            'hits_count' => 'integer',
            'last_seen_at' => 'datetime',
            'fixed_redirect_id' => 'integer',
        ];
    }

    public function fixedRedirect(): BelongsTo
    {
        return $this->belongsTo(Redirect::class, 'fixed_redirect_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }
}
