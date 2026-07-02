<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceLog extends Model
{
    public const STATUSES = ['success', 'failed'];

    protected $fillable = [
        'action',
        'command',
        'status',
        'message',
        'output',
        'executed_by',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'executed_by' => 'integer',
        ];
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->latest('created_at')->latest('id');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'maintenance')->replace(['_', '-', ':'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return $this->status === 'success' ? 'text-bg-success' : 'text-bg-danger';
    }
}
