<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientHandoverNote extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const STATUSES = ['draft', 'ready', 'delivered', 'accepted', 'archived'];

    protected $fillable = [
        'handover_no',
        'client_project_id',
        'proposal_id',
        'client_requirement_id',
        'service_package_id',
        'tenant_id',
        'client_name',
        'client_business_name',
        'client_phone',
        'client_email',
        'project_title',
        'project_type',
        'website_url',
        'admin_url',
        'demo_url',
        'final_url',
        'domain_name',
        'hosting_provider',
        'admin_username',
        'admin_email',
        'password_note',
        'password_sent_separately',
        'delivered_features',
        'delivered_pages',
        'login_instructions',
        'content_update_instructions',
        'backup_instructions',
        'support_period',
        'support_start_date',
        'support_end_date',
        'maintenance_plan',
        'maintenance_terms',
        'payment_summary',
        'pending_items',
        'client_responsibilities',
        'security_notes',
        'final_notes',
        'status',
        'delivered_at',
        'accepted_at',
        'public_token',
        'is_public_enabled',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'client_project_id' => 'integer',
            'proposal_id' => 'integer',
            'client_requirement_id' => 'integer',
            'service_package_id' => 'integer',
            'tenant_id' => 'integer',
            'password_sent_separately' => 'boolean',
            'delivered_features' => 'array',
            'delivered_pages' => 'array',
            'support_start_date' => 'date',
            'support_end_date' => 'date',
            'pending_items' => 'array',
            'client_responsibilities' => 'array',
            'delivered_at' => 'datetime',
            'accepted_at' => 'datetime',
            'is_public_enabled' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function clientProject(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class);
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function clientRequirement(): BelongsTo
    {
        return $this->belongsTo(ClientRequirement::class);
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class);
    }

    public function latestQaRun(): HasOne
    {
        return $this->hasOne(QaChecklistRun::class, 'client_project_id', 'client_project_id')->latestOfMany();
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
            'ready' => 'text-bg-info',
            'delivered' => 'text-bg-primary',
            'accepted' => 'text-bg-success',
            'archived' => 'text-bg-secondary',
            default => 'text-bg-light',
        };
    }

    public function publicUrl(): ?string
    {
        if (! $this->handover_no || ! $this->public_token || ! $this->is_public_enabled) {
            return null;
        }

        return route('client-handover-notes.public.show', [$this->handover_no, $this->public_token]);
    }
}
