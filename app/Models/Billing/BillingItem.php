<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class BillingItem extends Model
{
    protected $guarded = ['id', 'tenant_id'];

    protected $casts = ['active' => 'boolean', 'tax_inclusive' => 'boolean', 'track_inventory' => 'boolean', 'reorder_milli' => 'integer'];
}
