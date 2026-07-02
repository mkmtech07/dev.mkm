<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class QaChecklistRun extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'in_progress', 'passed', 'failed', 'needs_fix', 'approved', 'cancelled'];

    protected $fillable = [
        'run_no',
        'qa_checklist_template_id',
        'client_project_id',
        'tenant_id',
        'title',
        'project_name',
        'website_url',
        'admin_url',
        'client_name',
        'business_name',
        'status',
        'total_items',
        'passed_items',
        'failed_items',
        'needs_fix_items',
        'pending_items',
        'not_applicable_items',
        'final_notes',
        'tested_by',
        'approved_by',
        'started_at',
        'completed_at',
        'approved_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'qa_checklist_template_id' => 'integer',
            'client_project_id' => 'integer',
            'tenant_id' => 'integer',
            'total_items' => 'integer',
            'passed_items' => 'integer',
            'failed_items' => 'integer',
            'needs_fix_items' => 'integer',
            'pending_items' => 'integer',
            'not_applicable_items' => 'integer',
            'tested_by' => 'integer',
            'approved_by' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'approved_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(QaChecklistTemplate::class, 'qa_checklist_template_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QaChecklistRunItem::class, 'qa_checklist_run_id')->ordered();
    }

    public function clientProject(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['draft', 'in_progress', 'failed', 'needs_fix']);
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'draft')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'approved', 'passed' => 'text-bg-success',
            'failed' => 'text-bg-danger',
            'needs_fix' => 'text-bg-warning',
            'cancelled' => 'text-bg-secondary',
            'in_progress' => 'text-bg-info',
            default => 'text-bg-light',
        };
    }

    public function completionPercent(): int
    {
        if ($this->total_items <= 0) {
            return 0;
        }

        $completed = $this->passed_items + $this->failed_items + $this->needs_fix_items + $this->not_applicable_items;

        return (int) round($completed * 100 / $this->total_items);
    }
}
