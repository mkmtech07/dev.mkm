<?php

namespace App\Services\Crm;

use App\Enums\BusinessRole;
use App\Models\Tenant;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CrmAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function allows(?BusinessDataContext $context, string $ability = 'read'): bool
    {
        return $context && ($context->membership->hasBusinessWideAccess()
            || ($ability !== 'configure' && $context->branch && $context->membership->role === BusinessRole::Manager));
    }

    public function visible(?BusinessDataContext $context, bool $enabled): bool
    {
        return $this->allows($context) && Schema::hasTable('crm_leads')
            && ($enabled || $this->historyExists($context));
    }

    public function enabled(BusinessDataContext $context): bool
    {
        return $this->modules->forContext($context)['crm']['enabled'] ?? false;
    }

    public function granted(Tenant $tenant): bool
    {
        return $this->modules->forBusiness($tenant)['modules']['crm']['enabled'] ?? false;
    }

    public function context(Request $request, string $ability = 'read'): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability) && Schema::hasTable('crm_leads'), 403);
        abort_unless($this->enabled($context) || ($ability === 'read' && $this->historyExists($context)), 403,
            'CRM is unavailable for this workspace.');

        return $context;
    }

    public function write(Request $request, Closure $action, string $ability = 'write', bool $branch = true): mixed
    {
        $context = $this->context($request, $ability);
        $branchId = $branch ? $context->requireBranch()->id : null;

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($branchId, $branch, $ability, $action) {
            abort_unless($this->allows($fresh, $ability) && $this->enabled($fresh), 403);
            if ($branch) {
                abort_unless($fresh->requireBranch()->id === $branchId, 403);
            }

            return $action($fresh);
        });
    }

    public function records(BusinessDataContext $context, string $table): Builder
    {
        $branches = $this->workspace->visibleBranches($context->membership)
            ->when($context->branch, fn ($query) => $query->whereKey($context->branch->id))->select('tenant_branches.id');

        return $this->business($context->tenant()->id, $table)->whereIn($table.'.branch_id', $branches);
    }

    public function business(int $tenant, string $table): Builder
    {
        return DB::table($table)->where($table.'.tenant_id', $tenant);
    }

    public function assignees(int $tenant, int $branch): Builder
    {
        return DB::table('tenant_memberships as member')->where('member.tenant_id', $tenant)->where('member.status', 'active')
            ->where(function (Builder $members) use ($branch): void {
                $members->whereIn('member.role', ['owner', 'business_admin'])
                    ->orWhere(fn (Builder $manager) => $manager->where('member.role', 'manager')->whereExists(
                        fn (Builder $assigned) => $assigned->selectRaw('1')->from('tenant_branch_memberships')
                            ->whereColumn('tenant_membership_id', 'member.id')->where('tenant_branch_id', $branch)
                    ));
            });
    }

    public function requireAssignee(BusinessDataContext $context, int $user): void
    {
        if (! $this->assignees($context->tenant()->id, $context->requireBranch()->id)->where('member.user_id', $user)->exists()) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Choose an active CRM user with access to this branch.']);
        }
    }

    private function historyExists(BusinessDataContext $context): bool
    {
        foreach (['crm_leads', 'crm_opportunities', 'crm_activities', 'crm_sales_targets'] as $table) {
            if ($this->records($context, $table)->exists()) {
                return true;
            }
        }

        return Schema::hasTable('crm_support_tickets') && $this->records($context, 'crm_support_tickets')->exists();
    }
}
