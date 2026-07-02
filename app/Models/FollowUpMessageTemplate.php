<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FollowUpMessageTemplate extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'first_contact',
        'demo_link',
        'pricing',
        'proposal_followup',
        'payment_reminder',
        'project_start',
        'content_collection',
        'thank_you',
        'maintenance_renewal',
        'custom',
    ];

    public const TYPE_CLASSES = [
        'first_contact' => 'text-bg-primary',
        'demo_link' => 'text-bg-info',
        'pricing' => 'text-bg-success',
        'proposal_followup' => 'text-bg-warning',
        'payment_reminder' => 'text-bg-danger',
        'project_start' => 'text-bg-dark',
        'content_collection' => 'text-bg-secondary',
        'thank_you' => 'text-bg-success',
        'maintenance_renewal' => 'text-bg-light',
        'custom' => 'text-bg-light',
    ];

    protected $fillable = [
        'name',
        'slug',
        'type',
        'subject',
        'message',
        'variables',
        'status',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'status' => 'boolean',
            'sort_order' => 'integer',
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
        return $query->where('status', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'custom')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function typeClass(): string
    {
        return self::TYPE_CLASSES[$this->type] ?? 'text-bg-secondary';
    }

    public function statusBadgeClass(): string
    {
        return $this->status ? 'text-bg-success' : 'text-bg-secondary';
    }
}
