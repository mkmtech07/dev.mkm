<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class QaChecklistRunItem extends Model
{
    use SoftDeletes;

    public const STATUSES = ['pending', 'pass', 'fail', 'needs_fix', 'not_applicable'];
    public const PRIORITIES = ['low', 'medium', 'high', 'critical'];

    protected $fillable = [
        'qa_checklist_run_id',
        'category',
        'title',
        'description',
        'priority',
        'status',
        'note',
        'fix_note',
        'tested_at',
        'tested_by',
        'sort_order',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'qa_checklist_run_id' => 'integer',
            'tested_at' => 'datetime',
            'tested_by' => 'integer',
            'sort_order' => 'integer',
            'is_required' => 'boolean',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(QaChecklistRun::class, 'qa_checklist_run_id');
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('category')->orderBy('id');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'pending')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'pass' => 'text-bg-success',
            'fail' => 'text-bg-danger',
            'needs_fix' => 'text-bg-warning',
            'not_applicable' => 'text-bg-secondary',
            default => 'text-bg-light',
        };
    }

    public function priorityBadgeClass(): string
    {
        return match ($this->priority) {
            'critical' => 'text-bg-danger',
            'high' => 'text-bg-warning',
            'low' => 'text-bg-light',
            default => 'text-bg-info',
        };
    }
}
