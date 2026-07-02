<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PageView extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'visitor_session_id',
        'session_id',
        'visitor_hash',
        'url',
        'path',
        'page_title',
        'referrer',
        'ip_address',
        'user_agent',
        'browser',
        'os',
        'device',
        'viewed_at',
    ];

    protected function casts(): array
    {
        return [
            'viewed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }

    public function visitorSession(): BelongsTo
    {
        return $this->belongsTo(VisitorSession::class);
    }

    public function scopeForTenant(Builder $query, ?int $tenantId): Builder
    {
        return $tenantId ? $query->where('tenant_id', $tenantId) : $query;
    }
}
