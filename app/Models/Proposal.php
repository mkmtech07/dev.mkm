<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Proposal extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const STATUSES = ['draft', 'sent', 'accepted', 'rejected', 'expired'];
    public const DISCOUNT_TYPES = ['flat', 'percent'];
    public const PROJECT_TYPES = [
        'Business Website',
        'Ecommerce Website',
        'Custom CMS',
        'Billing Software',
        'Website Maintenance',
        'Other',
    ];

    protected $fillable = [
        'proposal_no',
        'lead_id',
        'tenant_id',
        'client_name',
        'client_business_name',
        'client_phone',
        'client_email',
        'client_address',
        'business_type',
        'project_type',
        'title',
        'short_summary',
        'subtotal',
        'discount_type',
        'discount_value',
        'discount_amount',
        'tax_type',
        'tax_percent',
        'tax_amount',
        'total_amount',
        'advance_amount',
        'due_amount',
        'currency',
        'timeline',
        'validity_date',
        'payment_terms',
        'support_terms',
        'notes',
        'terms_conditions',
        'status',
        'sent_at',
        'accepted_at',
        'rejected_at',
        'public_token',
        'is_public',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'advance_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'validity_date' => 'date',
            'sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'is_public' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProposalItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function clientProjects(): HasMany
    {
        return $this->hasMany(ClientProject::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePubliclyShared(Builder $query): Builder
    {
        return $query->where('is_public', true)->whereNotNull('public_token');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'draft')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'sent' => 'text-bg-info',
            'accepted' => 'text-bg-success',
            'rejected' => 'text-bg-danger',
            'expired' => 'text-bg-warning',
            default => 'text-bg-secondary',
        };
    }

    public function publicUrl(): ?string
    {
        if (! $this->proposal_no || ! $this->public_token || ! $this->is_public) {
            return null;
        }

        return route('proposals.public.show', [$this->proposal_no, $this->public_token]);
    }
}
