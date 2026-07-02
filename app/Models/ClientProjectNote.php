<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientProjectNote extends Model
{
    use SoftDeletes;

    public const TYPES = ['internal', 'client', 'delivery', 'payment', 'revision'];

    protected $fillable = [
        'client_project_id',
        'note',
        'note_type',
        'created_by',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function label(?string $value): string
    {
        return str($value ?: 'internal')->replace(['_', '-'], ' ')->title()->toString();
    }
}
