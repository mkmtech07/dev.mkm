<?php

namespace App\Services\Hr;

use App\Enums\BusinessRole;
use App\Models\Hr\Employee;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HrAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function allows(?BusinessDataContext $context, string $ability): bool
    {
        if (! $context) {
            return false;
        }

        return match ($ability) {
            'manage' => $context->membership->hasBusinessWideAccess(),
            'directory' => $context->membership->hasBusinessWideAccess()
                || ($context->branch && $context->membership->role === BusinessRole::Manager),
            'personal' => (bool) $this->linkedEmployee($context),
            default => false,
        };
    }

    public function context(Request $request, string $ability): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        $this->authorize($context, $ability);

        return $context;
    }

    public function write(Request $request, string $ability, Closure $action): mixed
    {
        $context = $this->context($request, $ability);

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($context, $ability, $action) {
            abort_unless($context->branch?->id === $fresh->branch?->id, 403);
            $this->authorize($fresh, $ability);

            return $action($fresh);
        });
    }

    public function business(BusinessDataContext $context, string $table): Builder
    {
        return DB::table($table)->where($table.'.tenant_id', $context->tenant()->id);
    }

    public function branches(BusinessDataContext $context): EloquentBuilder
    {
        return $this->workspace->visibleBranches($context->membership)
            ->when($context->branch, fn ($query) => $query->whereKey($context->branch->id));
    }

    public function records(BusinessDataContext $context, string $table, bool $shared = false): Builder
    {
        $branches = $this->branches($context)->select('tenant_branches.id');

        return $this->business($context, $table)->where(function (Builder $query) use ($table, $branches, $shared): void {
            $query->whereIn($table.'.branch_id', $branches);
            if ($shared) {
                $query->orWhereNull($table.'.branch_id');
            }
        });
    }

    public function employee(BusinessDataContext $context, int $id): Employee
    {
        return $this->employees($context)->findOrFail($id);
    }

    public function settings(BusinessDataContext $context): ?object
    {
        return $this->business($context, 'hr_settings')->first();
    }

    public function linkedEmployee(BusinessDataContext $context): ?Employee
    {
        if (! $this->settings($context)?->self_service) {
            return null;
        }

        return $this->employees($context)->whereIn('hr_employees.id', $this->business($context, 'hr_employee_memberships')
            ->where('membership_id', $context->membership->id)->select('employee_id'))
            ->whereIn('branch_id', $this->branches($context)->active()->select('tenant_branches.id'))->where('status', 'active')->first();
    }

    public function membershipId(BusinessDataContext $context, int $employeeId): ?int
    {
        return $this->business($context, 'hr_employee_memberships')->where('employee_id', $employeeId)->value('membership_id');
    }

    private function employees(BusinessDataContext $context): EloquentBuilder
    {
        return $context->businessRecords(Employee::class)->getQuery()
            ->whereIn('branch_id', $this->branches($context)->select('tenant_branches.id'))
            ->addSelect(['membership_id' => $this->business($context, 'hr_employee_memberships')
                ->whereColumn('employee_id', 'hr_employees.id')->select('membership_id')]);
    }

    private function authorize(?BusinessDataContext $context, string $ability): void
    {
        abort_unless(($this->modules->forContext($context)[ModuleEntitlements::HR]['enabled'] ?? false)
            && Schema::hasTable('hr_settings') && $this->allows($context, $ability), 403);
    }
}
