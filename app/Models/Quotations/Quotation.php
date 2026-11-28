<?php

namespace App\Models\Quotations;

use App\Models\TenantBranch;
use App\Models\User;
use App\Services\Billing\Gst;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    public const STATUSES = ['draft', 'finalized', 'sent', 'accepted', 'rejected', 'expired', 'converted', 'cancelled', 'superseded'];

    public const EXPIRABLE = ['finalized', 'sent', 'accepted'];

    protected $guarded = ['id', 'tenant_id'];

    protected $casts = [
        'supplier' => 'array', 'recipient' => 'array', 'address_overrides' => 'array',
        'quotation_date' => 'date', 'valid_until' => 'date', 'delivery_date' => 'date',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(TenantBranch::class);
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function effectiveStatus(): string
    {
        return in_array($this->status, self::EXPIRABLE, true) && $this->valid_until->toDateString() < today(Gst::TIMEZONE)->toDateString()
            ? 'expired' : $this->status;
    }

    public function reference(): string
    {
        return $this->number ?? 'Draft #'.$this->id;
    }
}
