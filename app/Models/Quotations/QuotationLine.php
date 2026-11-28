<?php

namespace App\Models\Quotations;

use Illuminate\Database\Eloquent\Model;

class QuotationLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['item_snapshot' => 'array', 'tax_inclusive' => 'boolean'];
}
