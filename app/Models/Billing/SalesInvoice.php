<?php

namespace App\Models\Billing;

use App\Models\TenantBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesInvoice extends Model
{
    protected $guarded = ['id', 'tenant_id'];

    protected $casts = ['supplier' => 'array', 'recipient' => 'array', 'invoice_date' => 'date', 'due_date' => 'date', 'issued_at' => 'datetime',
        'quotation_terms' => 'array'];

    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class, 'invoice_id')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class, 'invoice_id');
    }

    public function credits(): HasMany
    {
        return $this->hasMany(SalesCreditNote::class, 'invoice_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(TenantBranch::class);
    }
}
