<?php

namespace App\Services\Erp;

use App\Enums\BusinessRole;
use App\Models\TenantMembership;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OperationsAccess
{
    public function __construct(private readonly BusinessWorkspace $workspace, private readonly ModuleEntitlements $modules) {}

    public function granted(?BusinessDataContext $context, ?array $modules = null): bool
    {
        $modules ??= $this->modules->forContext($context);

        return $context && $context->membership->status === TenantMembership::ACTIVE
            && ($modules['erp']['enabled'] ?? false);
    }

    public function allows(?BusinessDataContext $context, string $ability, ?array $modules = null): bool
    {
        if (! $this->granted($context, $modules)) {
            return false;
        }

        $wide = $context->membership->hasBusinessWideAccess();
        $role = $context->membership->role;

        return match ($ability) {
            'configure' => $wide,
            'finance' => $wide || ($context->branch && $role === BusinessRole::Accountant),
            'operate' => $wide || ($context->branch && $role === BusinessRole::Manager),
            'enterprise' => $wide || ($context->branch && in_array($role, [BusinessRole::Manager, BusinessRole::Accountant], true)),
            'projects' => $wide || (bool) $context->branch,
            default => false,
        };
    }

    public function context(Request $request, string $ability): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless($this->allows($context, $ability), 403);

        return $context;
    }

    public function write(Request $request, string $ability, Closure $action): mixed
    {
        $context = $this->context($request, $ability);
        $scope = (int) $request->validate(['scope_id' => 'required|integer|min:0'])['scope_id'];
        abort_unless($scope === ($context->branch?->id ?? 0), 403);

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($ability, $action, $scope) {
            abort_unless($this->allows($fresh, $ability) && $scope === ($fresh->branch?->id ?? 0), 403);

            return $action($fresh);
        });
    }

    public function business(BusinessDataContext $context, string $table): Builder
    {
        return DB::table($table)->where($table.'.tenant_id', $context->tenant()->id);
    }

    public function records(BusinessDataContext $context, string $table): Builder
    {
        return $this->business($context, $table)
            ->when($context->branch, fn (Builder $rows) => $rows->where($table.'.branch_id', $context->branch->id));
    }

    public function member(BusinessDataContext $context, int $id, ?int $branch, string $field): TenantMembership
    {
        $member = $context->tenant()->memberships()->active()->find($id);
        $valid = $member && ($member->hasBusinessWideAccess() || ($branch && $member->branches()->active()->whereKey($branch)->exists()));
        $this->ensure($valid, $field, 'Select an active workspace member authorized for this branch.');

        return $member;
    }

    public function saveNew(BusinessDataContext $context, string $table, array $data): int
    {
        return DB::table($table)->insertGetId([
            ...$data, 'tenant_id' => $context->tenant()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function audit(BusinessDataContext $context, string $subject, int $id, string $action, array $details = []): void
    {
        $this->saveNew($context, 'erp_audit_events', [
            'subject' => $subject, 'subject_id' => $id, 'action' => $action,
            'actor_id' => $context->membership->user_id, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }

    public function ensure(bool $allowed, string $field, string $message): void
    {
        if (! $allowed) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
