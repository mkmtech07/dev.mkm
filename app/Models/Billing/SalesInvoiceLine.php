<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class SalesInvoiceLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['item_snapshot' => 'array', 'tax_inclusive' => 'boolean'];
}
