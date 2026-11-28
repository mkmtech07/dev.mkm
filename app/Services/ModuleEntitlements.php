<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Models\TenantMembership;
use Illuminate\Database\Eloquent\Builder;

class ModuleEntitlements
{
    public const CUSTOMERS = 'customers';
    public const BRANCHES = 'branches';

    public const HR = 'hr';
    public const PAYROLL = 'hr_payroll';
    public const ERP = 'erp';

    public function registry(): array
    {
        return config('business_modules');
    }

    public function forContext(?BusinessDataContext $context): array
    {
        if (! $context || $context->membership->status !== TenantMembership::ACTIVE
            || ($context->branch && ($context->branch->tenant_id !== $context->membership->tenant_id || $context->branch->status !== TenantBranch::ACTIVE))
            || (! $context->branch && ! $context->membership->hasBusinessWideAccess())) {
            return [];
        }

        $workspaceModules = array_filter($this->registry(), fn ($module) => $module['workspace'] ?? false);

        return array_intersect_key($this->forBusiness($context->tenant())['modules'], $workspaceModules);
    }

    public function forBusiness(Tenant $tenant, ?array $overrides = null): array
    {
        $history = $tenant->tenantSubscriptions()->withTrashed()->with(['plan' => fn ($plans) => $plans->withTrashed()]);
        $startedHistory = (clone $history)->where(fn (Builder $query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', today()));
        $started = (clone $startedHistory)->orderByDesc('start_date')->orderByDesc('id')->first();
        $subscription = $started ?? $history->orderBy('start_date')->orderByDesc('id')->first();
        $plan = $subscription?->plan;
        $status = $subscription?->accessStatus() ?? 'no_subscription';
        $managed = $started?->usesEntitlementTerms() || ($started && $tenant->legacy_modules && $startedHistory
            ->where(fn (Builder $query) => $query->whereNotNull('access_type')
                ->orWhereHas('plan', fn (Builder $plans) => $plans->withTrashed()->whereNotNull('module_entitlements')))->exists());
        $planGrants = $started && in_array($status, ['active', 'due', 'trial'], true) ? ($plan?->module_entitlements ?? []) : [];
        $legacy = ! $managed ? ($tenant->legacy_modules ?? []) : [];
        $overrides ??= $tenant->module_overrides ?? [];

        $modules = [];
        foreach ($this->registry() as $key => $module) {
            [$enabled, $source, $limit] = match (true) {
                ! $module['available'] => [false, 'Planned', null],
                $tenant->status !== Tenant::STATUS_ACTIVE || $tenant->trashed() => [false, 'Business '.$tenant->statusLabel(), null],
                isset($overrides[$key]) => [$overrides[$key]['enabled'] === true, 'Business override', $overrides[$key]['limit'] ?? null],
                isset($planGrants[$key]) => [true, 'Subscription plan', $planGrants[$key]['limit'] ?? null],
                $key !== self::ERP && in_array($key, $legacy, true) => [true, 'Legacy workspace', null],
                $key === 'website_cms' && $tenant->isDefault() => [true, 'Existing CMS', null],
                $managed && ! in_array($status, ['active', 'due', 'trial'], true) => [false, 'Subscription '.str_replace('_', ' ', $status), null],
                default => [false, 'No grant', null],
            };
            $modules[$key] = compact('enabled', 'source', 'limit');
        }

        $granted = array_keys(array_filter($modules, fn ($module) => $module['enabled']));
        foreach ($granted as $key) {
            if (! $this->dependenciesMet($key, $granted)) {
                $modules[$key] = ['enabled' => false, 'source' => 'Missing dependency', 'limit' => null];
            }
        }

        return [
            'modules' => $modules, 'subscription' => $subscription, 'plan' => $plan,
            'status' => $status, 'type' => $subscription?->accessType(), 'expiry' => $subscription?->accessExpiry(),
        ];
    }

    public function dependenciesMet(string $module, array $granted, array $path = []): bool
    {
        $definition = $this->registry()[$module] ?? null;
        if (! ($definition['available'] ?? false) || ! in_array($module, $granted, true) || in_array($module, $path, true)) {
            return false;
        }

        foreach ($definition['dependencies'] as $dependency) {
            if (! $this->dependenciesMet($dependency, $granted, [...$path, $module])) {
                return false;
            }
        }

        return true;
    }
}
