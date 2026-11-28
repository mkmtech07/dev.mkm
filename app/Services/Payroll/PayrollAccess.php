<?php

namespace App\Services\Payroll;

use App\Enums\BusinessRole;
use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use App\Services\Hr\HrAccess;
use App\Services\ModuleEntitlements;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PayrollAccess
{
    public function __construct(
        private readonly BusinessWorkspace $workspace,
        private readonly ModuleEntitlements $modules,
        private readonly HrAccess $hr,
    ) {}

    public function allows(?BusinessDataContext $context, string $ability, ?array $modules = null): bool
    {
        if (! $context || ! Schema::hasTable('payroll_settings')) {
            return false;
        }

        $owner = $context->membership->hasBusinessWideAccess();
        $finance = $owner || $context->membership->role === BusinessRole::Accountant;
        $enabled = ($modules ?? $this->modules->forContext($context))[ModuleEntitlements::PAYROLL]['enabled'] ?? false;

        return match ($ability) {
            'historical' => $finance,
            'correct' => $owner,
            'manage', 'approve' => $enabled && $owner,
            'operate' => $enabled && $finance,
            'personal' => $enabled && (bool) $this->hr->linkedEmployee($context),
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
        $scope = $request->validate(['scope_id' => 'required|integer|min:0'])['scope_id'];
        abort_unless((int) $scope === ($context->branch?->id ?? 0), 403);

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($context, $ability, $action) {
            abort_unless($fresh->branch?->id === $context->branch?->id && $this->allows($fresh, $ability), 403);

            return $action($fresh);
        });
    }

    public function business(BusinessDataContext $context, string $table): Builder
    {
        return DB::table($table)->where($table.'.tenant_id', $context->tenant()->id);
    }

    public function scoped(BusinessDataContext $context, string $table): Builder
    {
        return $this->business($context, $table)
            ->when($context->branch, fn (Builder $query) => $query->where($table.'.branch_id', $context->branch->id))
            ->when($context->branch && $table === 'payroll_statements', fn (Builder $query) => $query->where('cross_branch', false));
    }

    public function insert(BusinessDataContext $context, string $table, array $data): int
    {
        return DB::table($table)->insertGetId([
            ...$data, 'tenant_id' => $context->tenant()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function audit(BusinessDataContext $context, string $subject, int $id, string $action, array $details = []): void
    {
        $this->insert($context, 'payroll_audit', [
            'subject' => $subject, 'subject_id' => $id, 'action' => $action,
            'actor_id' => $context->membership->user_id, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }
}
