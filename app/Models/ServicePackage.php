<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServicePackage extends Model
{
    use SoftDeletes;

    public const TYPES = ['website', 'ecommerce', 'cms', 'billing', 'maintenance', 'seo', 'hosting', 'custom'];
    public const BILLING_CYCLES = ['one_time', 'monthly', 'yearly', 'custom'];

    protected $fillable = [
        'name',
        'slug',
        'type',
        'short_description',
        'description',
        'price_label',
        'starting_price',
        'max_price',
        'currency',
        'billing_cycle',
        'timeline',
        'support_period',
        'features',
        'deliverables',
        'requirements',
        'button_text',
        'button_url',
        'is_featured',
        'status',
        'sort_order',
        'meta_title',
        'meta_description',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'starting_price' => 'decimal:2',
            'max_price' => 'decimal:2',
            'features' => 'array',
            'deliverables' => 'array',
            'requirements' => 'array',
            'is_featured' => 'boolean',
            'status' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function proposalItems(): HasMany
    {
        return $this->hasMany(ProposalItem::class, 'package_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'package_id');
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

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'custom')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return $this->status ? 'text-bg-success' : 'text-bg-secondary';
    }

    public function featureTexts(): array
    {
        return collect($this->features ?: [])
            ->map(fn ($feature) => is_array($feature) ? ($feature['text'] ?? null) : $feature)
            ->filter()
            ->map(fn ($feature) => (string) $feature)
            ->values()
            ->all();
    }
}
