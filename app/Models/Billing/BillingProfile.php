<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class BillingProfile extends Model
{
    protected $guarded = ['id', 'tenant_id'];

    protected $casts = ['details' => 'array'];
}
