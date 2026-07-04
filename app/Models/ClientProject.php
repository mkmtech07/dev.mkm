<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientProject extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const STAGES = [
        'lead_received',
        'proposal_sent',
        'proposal_accepted',
        'advance_paid',
        'requirement_collected',
        'design_started',
        'development_started',
        'demo_sent',
        'revision',
        'final_delivery',
        'payment_completed',
        'maintenance_active',
        'completed',
        'cancelled',
    ];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];
    public const PAYMENT_STATUSES = ['unpaid', 'advance_paid', 'partial_paid', 'paid', 'refunded', 'cancelled'];
    public const STATUSES = ['active', 'on_hold', 'completed', 'cancelled'];

    protected $fillable = [
        'project_no',
        'lead_id',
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
        'package_name',
        'project_summary',
        'current_stage',
        'priority',
        'payment_status',
        'total_amount',
        'advance_amount',
        'paid_amount',
        'due_amount',
        'start_date',
        'expected_delivery_date',
        'actual_delivery_date',
        'demo_url',
        'final_url',
        'admin_url',
        'domain_name',
        'hosting_provider',
        'maintenance_start_date',
        'maintenance_end_date',
        'internal_notes',
        'client_notes',
        'status',
        'completed_at',
        'cancelled_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'lead_id' => 'integer',
            'proposal_id' => 'integer',
            'client_requirement_id' => 'integer',
            'service_package_id' => 'integer',
            'tenant_id' => 'integer',
            'total_amount' => 'decimal:2',
            'advance_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'start_date' => 'date',
            'expected_delivery_date' => 'date',
            'actual_delivery_date' => 'date',
            'maintenance_start_date' => 'date',
            'maintenance_end_date' => 'date',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ClientProjectTask::class)->orderBy('sort_order')->orderBy('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ClientProjectNote::class)->latest();
    }

    public function stageLogs(): HasMany
    {
        return $this->hasMany(ClientProjectStageLog::class)->latest('created_at')->latest('id');
    }

    public function qaChecklistRuns(): HasMany
    {
        return $this->hasMany(QaChecklistRun::class)->latest();
    }

    public function handoverNotes(): HasMany
    {
        return $this->hasMany(ClientHandoverNote::class)->latest();
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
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

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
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
        return $query->where('status', 'active');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'active')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function stageBadgeClass(): string
    {
        return match ($this->current_stage) {
            'completed', 'payment_completed', 'maintenance_active' => 'text-bg-success',
            'cancelled' => 'text-bg-danger',
            'demo_sent', 'final_delivery' => 'text-bg-info',
            'revision', 'advance_paid' => 'text-bg-warning',
            default => 'text-bg-secondary',
        };
    }

    public function priorityBadgeClass(): string
    {
        return match ($this->priority) {
            'urgent' => 'text-bg-danger',
            'high' => 'text-bg-warning',
            'low' => 'text-bg-light',
            default => 'text-bg-info',
        };
    }

    public function paymentBadgeClass(): string
    {
        return match ($this->payment_status) {
            'paid' => 'text-bg-success',
            'advance_paid', 'partial_paid' => 'text-bg-warning',
            'refunded', 'cancelled' => 'text-bg-danger',
            default => 'text-bg-secondary',
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'completed' => 'text-bg-success',
            'cancelled' => 'text-bg-danger',
            'on_hold' => 'text-bg-warning',
            default => 'text-bg-primary',
        };
    }

    public function taskCompletionPercent(): int
    {
        $total = $this->relationLoaded('tasks') ? $this->tasks->count() : $this->tasks()->count();
        if ($total === 0) {
            return 0;
        }

        $completed = $this->relationLoaded('tasks')
            ? $this->tasks->where('status', 'completed')->count()
            : $this->tasks()->where('status', 'completed')->count();

        return (int) round($completed * 100 / $total);
    }
}
