<?php

namespace App\Services\Hr;

use App\Models\Hr\Employee;
use App\Services\BusinessDataContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeDirectory
{
    private const EMPLOYMENT = ['branch_id', 'department_id', 'designation_id', 'manager_id', 'employment_type', 'status'];

    public function __construct(private readonly HrAccess $access) {}

    public function rows(BusinessDataContext $context, array $filters = []): Builder
    {
        return $this->access->records($context, 'hr_employees')
            ->leftJoin('hr_departments as dept', 'dept.id', '=', 'hr_employees.department_id')
            ->leftJoin('hr_designations as designation', 'designation.id', '=', 'hr_employees.designation_id')
            ->join('tenant_branches as branch', 'branch.id', '=', 'hr_employees.branch_id')
            ->select('hr_employees.id', 'hr_employees.code', 'hr_employees.name', 'branch.name as branch',
                'dept.name as department', 'designation.name as designation', 'hr_employees.status', 'hr_employees.joined_on', 'hr_employees.employment_type')
            ->when($filters['status'] ?? null, fn (Builder $query, string $value) => $query->where('hr_employees.status', $value))
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->where('hr_employees.branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('hr_employees.department_id', $id))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('hr_employees.id', $id))
            ->when($filters['search'] ?? null, fn (Builder $query, string $term) => $query->where(function (Builder $text) use ($term): void {
                $text->where('hr_employees.name', 'like', '%'.$term.'%')->orWhere('hr_employees.code', 'like', '%'.$term.'%');
            }));
    }

    public function save(BusinessDataContext $context, ?Employee $employee, array $data): Employee
    {
        $admin = $context->membership->hasBusinessWideAccess();
        $branch = $context->branch?->id ?? (int) ($data['branch_id'] ?? 0);
        $this->require((! isset($data['branch_id']) || (int) $data['branch_id'] === $branch)
            && $this->access->branches($context)->active()->whereKey($branch)->exists(), 'branch_id', 'Select an active branch in this workspace.');

        if ($employee) {
            abort_unless($admin || $employee->membership_id !== $context->membership->id, 403);
            abort_unless((int) $data['version'] === $employee->version, 409, 'This employee changed. Reload the record before editing.');
            $this->require($data['joined_on'] === $employee->joined_on, 'joined_on', 'The original joining date is preserved in employment history.');
            $this->require(! in_array($employee->status, ['resigned', 'terminated'], true) || $data['status'] === $employee->status,
                'status', 'This employment has ended.');
        }

        $data['branch_id'] = $branch;
        $data['code'] = strtoupper($data['code']);
        $rows = $this->access->business($context, 'hr_employees');
        $this->require(! (clone $rows)->where('code', $data['code'])->when($employee, fn (Builder $query) => $query->where('id', '!=', $employee->id))->exists(),
            'code', 'This employee code already exists in the business.');
        foreach (['department_id' => 'hr_departments', 'designation_id' => 'hr_designations'] as $key => $table) {
            $data[$key] = isset($data[$key]) ? (int) $data[$key] : null;
            if ($data[$key] && ($employee?->{$key} !== $data[$key] || $employee?->branch_id !== $branch)) {
                $this->require($this->access->business($context, $table)->where('id', $data[$key])->where('active', true)
                    ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch))->exists(),
                    $key, 'Select an active option available in the employee’s branch.');
            }
        }

        $data['manager_id'] = isset($data['manager_id']) ? (int) $data['manager_id'] : null;
        if ($data['manager_id'] && ($employee?->manager_id !== $data['manager_id'] || $employee?->branch_id !== $branch)) {
            $this->validateManager($rows, $employee, $data['manager_id'], $branch);
        }
        if ($employee && ($employee->branch_id !== $branch || ($employee->status === 'active' && $data['status'] !== 'active'))) {
            $this->require(! (clone $rows)->where('manager_id', $employee->id)->exists(), 'manager_id', 'Reassign this employee’s direct reports first.');
        }
        if ($employee && ($employee->branch_id !== $branch || $employee->department_id !== $data['department_id'] || $data['status'] !== 'active')) {
            $this->require(! $this->access->business($context, 'hr_department_managers')->where('employee_id', $employee->id)->exists(),
                'department_id', 'Reassign this employee’s department manager responsibilities first.');
        }

        $links = $this->access->business($context, 'hr_employee_memberships');
        $previousMembership = $employee?->membership_id;
        $membership = $admin && array_key_exists('membership_id', $data)
            ? (isset($data['membership_id']) ? (int) $data['membership_id'] : null) : $previousMembership;
        $membershipChanged = $membership !== $previousMembership;
        if ($membershipChanged) {
            abort_if($previousMembership === $context->membership->id, 403, 'Another HR administrator must change your employee link.');
        }
        if ($membership && ($membershipChanged || $employee?->branch_id !== $branch)) {
            $this->require($this->memberships($context, $branch)->where('member.id', $membership)->exists()
                && (! $membershipChanged || ! (clone $links)->where('membership_id', $membership)->exists()),
                'membership_id', 'Choose an eligible active member with access to the employee’s branch.');
        }

        $values = Arr::only($data, [...self::EMPLOYMENT, 'name', 'code', 'joined_on']);
        if ($admin) {
            foreach (['personal', 'bank', 'statutory'] as $field) {
                if (array_key_exists('hr_'.$field, $data)) {
                    $given = array_filter($data['hr_'.$field], fn ($value) => $value !== null) ?: null;
                    if ($given !== $employee?->{$field}) {
                        $values[$field] = $given;
                    }
                }
            }
        }
        $new = ! $employee;
        $employee ??= $context->businessRecords(Employee::class)->make();
        $employee->fill($values);
        $history = $new || $employee->isDirty(self::EMPLOYMENT);
        if ($history) {
            $effective = $new ? $data['joined_on'] : ($data['effective_on'] ?? null);
            if (! $new) {
                $this->require($effective && $effective >= $employee->effective_on && filled($data['reason'] ?? null),
                    'effective_on', 'Employment changes require a date on or after the last change and a reason.');
                $hasRecords = $this->access->business($context, 'hr_attendance')->where('employee_id', $employee->id)
                    ->where('work_date', '>=', $effective)->exists()
                    || $this->access->business($context, 'hr_leave_requests')->where('employee_id', $employee->id)
                        ->where('ends_on', '>=', $effective)->whereIn('status', ['pending', 'approved'])->exists();
                $this->require(! $hasRecords, 'effective_on', 'Resolve attendance and open leave that overlap the proposed employment change.');
            }
            $this->require($effective >= $data['joined_on'], 'effective_on', 'Use a date on or after the joining date.');
            $employee->effective_on = $effective;
        }
        if (! $employee->isDirty() && ! $membershipChanged) {
            return $employee;
        }
        $changes = array_keys($employee->getDirty());
        if (! $new) {
            $employee->version++;
        }
        $employee->save();
        if ($membershipChanged) {
            $current = $links->where('employee_id', $employee->id);
            if (! $membership) {
                $current->delete();
            } elseif ($previousMembership) {
                $current->update(['membership_id' => $membership, 'updated_at' => now()]);
            } else {
                $this->insert($context, 'hr_employee_memberships', ['employee_id' => $employee->id, 'membership_id' => $membership]);
            }
            $this->audit($context, 'employee.membership_changed', $employee->id, ['previous_membership_id' => $previousMembership, 'membership_id' => $membership]);
        }
        if ($history) {
            $this->insert($context, 'hr_employment_history', [
                ...$employee->only(self::EMPLOYMENT), 'employee_id' => $employee->id,
                'effective_on' => $employee->effective_on, 'reason' => $data['reason'] ?? null, 'actor_id' => $context->membership->user_id,
            ]);
        }
        $this->audit($context, $new ? 'employee.created' : 'employee.updated', $employee->id, ['fields' => $changes]);

        return $employee;
    }

    public function memberships(BusinessDataContext $context, ?int $branch = null): Builder
    {
        $branches = $branch ? [$branch] : $this->access->branches($context)->active()->select('tenant_branches.id');

        return DB::table('tenant_memberships as member')
            ->where('member.tenant_id', $context->tenant()->id)->where('member.status', 'active')
            ->where(fn (Builder $query) => $query->whereIn('member.role', ['owner', 'business_admin'])
                ->orWhereExists(fn (Builder $assignments) => $assignments->selectRaw('1')->from('tenant_branch_memberships')
                    ->whereColumn('tenant_membership_id', 'member.id')->whereIn('tenant_branch_id', $branches)));
    }

    public function saveCategory(BusinessDataContext $context, string $kind, ?int $id, array $data): int
    {
        $table = 'hr_'.$kind;
        $record = $id ? $this->access->records($context, $table, shared: true)->where('id', $id)->first() ?? abort(404) : null;
        $branch = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        if ($branch) {
            $this->require($this->access->branches($context)->active()->whereKey($branch)->exists(), 'branch_id', 'Select an active branch in this workspace.');
        }
        if ($record && $record->branch_id !== $branch) {
            $fk = $kind === 'departments' ? 'department_id' : 'designation_id';
            $this->require(! $this->access->business($context, 'hr_employment_history')->where($fk, $id)->exists(),
                'branch_id', 'The branch is preserved for options referenced in employment history.');
        }
        $values = ['code' => strtoupper($data['code']), 'name' => $data['name'], 'branch_id' => $branch, 'active' => $data['active']];
        $this->require(! $this->access->business($context, $table)->where('code', $values['code'])
            ->when($id, fn (Builder $query) => $query->where('id', '!=', $id))->exists(), 'code', 'This code already exists.');
        if ($id) {
            $this->access->business($context, $table)->where('id', $id)->update([...$values, 'updated_at' => now()]);
        } else {
            $id = $this->insert($context, $table, $values);
        }
        if ($kind === 'departments') {
            $manager = $data['department_manager'] ?? null;
            $query = $this->access->business($context, 'hr_department_managers')->where('department_id', $id);
            if ($manager) {
                $eligible = $this->access->employee($context, (int) $manager);
                $this->require($eligible->department_id === $id && $eligible->status === 'active' && $data['active'],
                    'department_manager', 'Choose an active employee of this active department.');
                if ($query->exists()) {
                    $query->update(['employee_id' => $manager, 'updated_at' => now()]);
                } else {
                    $this->insert($context, 'hr_department_managers', ['department_id' => $id, 'employee_id' => $manager]);
                }
            } else {
                $query->delete();
            }
        }
        $this->audit($context, $kind.'.saved', null, ['id' => $id, 'active' => (bool) $data['active'], 'department_manager' => $data['department_manager'] ?? null]);

        return $id;
    }

    public function insert(BusinessDataContext $context, string $table, array $data): int
    {
        return $this->access->business($context, $table)->insertGetId([
            ...$data, 'tenant_id' => $context->tenant()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function audit(BusinessDataContext $context, string $action, ?int $employee, array $details = []): void
    {
        $this->insert($context, 'hr_audit_events', ['employee_id' => $employee, 'action' => $action,
            'actor_id' => $context->membership->user_id, 'details' => json_encode($details, JSON_THROW_ON_ERROR)]);
    }

    private function validateManager(Builder $rows, ?Employee $employee, int $id, int $branch): void
    {
        $manager = (clone $rows)->where('id', $id)->where('branch_id', $branch)->where('status', 'active')->first(['id', 'manager_id']);
        $this->require((bool) $manager, 'manager_id', 'Select an active reporting manager in the same branch.');
        $seen = $employee ? [$employee->id => true] : [];
        while ($manager) {
            $this->require(! isset($seen[$manager->id]), 'manager_id', 'The reporting relationship would create a cycle.');
            $seen[$manager->id] = true;
            $manager = $manager->manager_id ? (clone $rows)->where('id', $manager->manager_id)->first(['id', 'manager_id']) : null;
        }
    }

    private function require(bool $condition, string $key, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }
}
