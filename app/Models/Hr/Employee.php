<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    public const TYPES = ['permanent', 'temporary', 'contractual', 'part_time', 'trainee'];

    public const STATUSES = ['active', 'inactive', 'suspended', 'resigned', 'terminated'];

    protected $table = 'hr_employees';

    protected $fillable = ['branch_id', 'department_id', 'designation_id', 'manager_id', 'code',
        'name', 'joined_on', 'employment_type', 'status', 'effective_on', 'personal', 'bank', 'statutory'];

    protected $hidden = ['tenant_id', 'membership_id', 'personal', 'bank', 'statutory'];

    protected function casts(): array
    {
        return ['personal' => 'encrypted:array', 'bank' => 'encrypted:array', 'statutory' => 'encrypted:array'];
    }
}
