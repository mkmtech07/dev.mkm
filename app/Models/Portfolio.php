<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Portfolio extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'published', 'hidden'];

    public const PROJECT_TYPES = [
        'business_website',
        'ecommerce_website',
        'cms',
        'billing_software',
        'landing_page',
        'portfolio_website',
        'school_website',
        'clinic_website',
        'restaurant_website',
        'custom',
    ];

    protected $fillable = [
        'portfolio_category_id',
        'client_project_id',
        'title',
        'slug',
        'client_name',
        'business_name',
        'business_type',
        'project_type',
        'short_description',
        'description',
        'problem',
        'solution',
        'features',
        'technologies',
        'services_delivered',
        'project_duration',
        'project_budget_label',
        'result_summary',
        'testimonial_text',
        'testimonial_author',
        'thumbnail',
        'images',
        'demo_url',
        'live_url',
        'case_study_url',
        'completion_date',
        'is_featured',
        'status',
        'sort_order',
        'meta_title',
        'meta_description',
        'og_image',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'portfolio_category_id' => 'integer',
            'client_project_id' => 'integer',
            'features' => 'array',
            'technologies' => 'array',
            'services_delivered' => 'array',
            'images' => 'array',
            'completion_date' => 'date',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PortfolioCategory::class, 'portfolio_category_id');
    }

    public function clientProject(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderByDesc('completion_date')
            ->orderByDesc('id');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'draft')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'published' => 'text-bg-success',
            'hidden' => 'text-bg-secondary',
            default => 'text-bg-warning',
        };
    }

    public function projectTypeLabel(): string
    {
        return self::label($this->project_type ?: 'custom');
    }

    public function publicUrl(): string
    {
        return url('/portfolio/'.$this->slug);
    }
}
