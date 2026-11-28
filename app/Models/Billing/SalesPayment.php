<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesPayment extends Model
{
    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'other' => 'Other'];

    protected $guarded = ['id'];

    protected $casts = ['payment_date' => 'date'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }
}
