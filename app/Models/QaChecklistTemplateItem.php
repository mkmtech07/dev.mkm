<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class QaChecklistTemplateItem extends Model
{
    use SoftDeletes;

    public const PRIORITIES = ['low', 'medium', 'high', 'critical'];

    protected $fillable = [
        'qa_checklist_template_id',
        'category',
        'title',
        'description',
        'priority',
        'sort_order',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'qa_checklist_template_id' => 'integer',
            'sort_order' => 'integer',
            'is_required' => 'boolean',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(QaChecklistTemplate::class, 'qa_checklist_template_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('category')->orderBy('id');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'medium')->replace(['_', '-'], ' ')->title()->toString();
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
