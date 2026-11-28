<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesCreditNote extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['credit_date' => 'date'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesCreditLine::class, 'credit_note_id')->orderBy('id');
    }
}
