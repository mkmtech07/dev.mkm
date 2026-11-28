<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesCreditLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function original(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class, 'invoice_line_id');
    }
}
