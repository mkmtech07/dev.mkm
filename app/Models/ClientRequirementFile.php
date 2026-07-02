<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientRequirementFile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'client_requirement_id',
        'file_type',
        'original_name',
        'file_path',
        'mime_type',
        'size',
        'uploaded_by_client',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'client_requirement_id' => 'integer',
            'size' => 'integer',
            'uploaded_by_client' => 'boolean',
            'created_by' => 'integer',
        ];
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ClientRequirement::class, 'client_requirement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    public function formattedSize(): string
    {
        $size = (int) $this->size;

        if ($size >= 1048576) {
            return number_format($size / 1048576, 2).' MB';
        }

        if ($size >= 1024) {
            return number_format($size / 1024, 1).' KB';
        }

        return $size.' B';
    }
}
