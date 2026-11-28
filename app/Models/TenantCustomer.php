<?php

namespace App\Models;

use App\Enums\CustomerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantCustomer extends Model
{
    public const ACTIVE = 'active';

    public const INACTIVE = 'inactive';

    public const STATUSES = [self::ACTIVE, self::INACTIVE];

    public const CONTACT_COLUMNS = ['id', 'code', 'type', 'name', 'company_name', 'mobile', 'email', 'status'];

    protected $fillable = [
        'type', 'name', 'company_name', 'contact_person', 'mobile', 'alternate_phone', 'email',
        'gstin', 'pan', 'billing_address', 'shipping_address', 'city', 'state', 'country', 'postal_code', 'notes',
    ];

    protected $attributes = ['status' => self::ACTIVE];

    protected function casts(): array
    {
        return ['type' => CustomerType::class];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
