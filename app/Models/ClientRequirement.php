<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientRequirement extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const STATUSES = ['draft', 'sent', 'submitted', 'reviewed', 'completed', 'cancelled'];

    public const PROJECT_TYPES = [
        'Business Website',
        'Ecommerce Website',
        'Custom CMS',
        'Billing Software',
        'Website Maintenance',
        'Other',
    ];

    protected $fillable = [
        'requirement_no',
        'lead_id',
        'proposal_id',
        'service_package_id',
        'tenant_id',
        'client_name',
        'client_business_name',
        'client_phone',
        'client_email',
        'business_type',
        'project_type',
        'package_name',
        'project_budget',
        'expected_timeline',
        'public_token',
        'is_public_enabled',
        'status',
        'business_name',
        'business_description',
        'business_address',
        'business_phone',
        'business_email',
        'business_whatsapp',
        'business_website',
        'google_map_link',
        'preferred_colors',
        'reference_websites',
        'design_style',
        'logo_notes',
        'required_pages',
        'services_list',
        'product_categories',
        'social_links',
        'special_features',
        'content_notes',
        'domain_status',
        'domain_name',
        'hosting_status',
        'hosting_provider',
        'existing_website_url',
        'admin_access_notes',
        'uploaded_files',
        'additional_notes',
        'internal_notes',
        'submitted_at',
        'reviewed_at',
        'completed_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'lead_id' => 'integer',
            'proposal_id' => 'integer',
            'service_package_id' => 'integer',
            'tenant_id' => 'integer',
            'is_public_enabled' => 'boolean',
            'preferred_colors' => 'array',
            'reference_websites' => 'array',
            'required_pages' => 'array',
            'services_list' => 'array',
            'product_categories' => 'array',
            'social_links' => 'array',
            'special_features' => 'array',
            'uploaded_files' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function files(): HasMany
    {
        return $this->hasMany(ClientRequirementFile::class)->latest();
    }

    public function clientProjects(): HasMany
    {
        return $this->hasMany(ClientProject::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePubliclyEnabled(Builder $query): Builder
    {
        return $query->where('is_public_enabled', true)->whereNotNull('public_token');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'draft')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'sent' => 'text-bg-info',
            'submitted' => 'text-bg-warning',
            'reviewed' => 'text-bg-primary',
            'completed' => 'text-bg-success',
            'cancelled' => 'text-bg-danger',
            default => 'text-bg-secondary',
        };
    }

    public function publicUrl(): ?string
    {
        if (! $this->public_token || ! $this->is_public_enabled) {
            return null;
        }

        return route('client-requirements.public.show', $this->public_token);
    }

    public function isPublicLocked(): bool
    {
        return in_array($this->status, ['completed', 'cancelled'], true);
    }
}
