<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomErrorPage extends Model
{
    use SoftDeletes;

    public const REQUIRED_CODES = ['404', '403', '500', '419', '503'];

    protected $fillable = [
        'error_code',
        'title',
        'subtitle',
        'message',
        'button_text',
        'button_url',
        'secondary_button_text',
        'secondary_button_url',
        'illustration',
        'meta_title',
        'meta_description',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'error_code';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeRequiredOrder(Builder $query): Builder
    {
        return $query->orderByRaw(
            "CASE error_code WHEN '404' THEN 0 WHEN '403' THEN 1 WHEN '500' THEN 2 WHEN '419' THEN 3 WHEN '503' THEN 4 ELSE 5 END"
        );
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'error page')->replace(['_', '-'], ' ')->title()->toString();
    }

    public function statusBadgeClass(): string
    {
        return $this->status ? 'text-bg-success' : 'text-bg-secondary';
    }
}
