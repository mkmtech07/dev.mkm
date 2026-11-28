<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\ModuleEntitlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ModuleManagerController extends Controller
{
    public function __construct(private readonly ModuleEntitlements $entitlements) {}

    public function index(): View
    {
        return view('admin.modules.index', ['registry' => $this->entitlements->registry()]);
    }

    public function editPlan(SubscriptionPlan $subscriptionPlan): View
    {
        return view('admin.modules.plan', ['plan' => $subscriptionPlan, 'registry' => $this->entitlements->registry()]);
    }

    public function updatePlan(Request $request, SubscriptionPlan $subscriptionPlan): RedirectResponse
    {
        $modules = $this->validatedModules($request, plan: true);
        foreach (array_keys($modules) as $key) {
            if (! $this->entitlements->dependenciesMet($key, array_keys($modules))) {
                throw ValidationException::withMessages(['modules.'.$key.'.mode' => 'Include this module’s dependencies in the plan.']);
            }
        }
        $subscriptionPlan->forceFill(['module_entitlements' => $modules])->save();

        return to_route('admin.subscription-plans.modules.edit', $subscriptionPlan)->with('success', 'Plan modules updated.');
    }

    public function updateBusiness(Request $request, Tenant $tenant): RedirectResponse
    {
        $overrides = $this->validatedModules($request, plan: false);
        DB::transaction(function () use ($tenant, $overrides): void {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $activeTenant = clone $tenant;
            $activeTenant->status = Tenant::STATUS_ACTIVE;
            $proposed = $this->entitlements->forBusiness($activeTenant, $overrides)['modules'];
            foreach ($proposed as $key => $module) {
                if ($module['source'] === 'Missing dependency') {
                    throw ValidationException::withMessages(['modules.'.$key.'.mode' => 'Grant the required modules or explicitly disable this module.']);
                }
            }
            $tenant->forceFill(['module_overrides' => $overrides])->save();
        }, 3);

        return to_route('admin.tenants.show', $tenant)->with('success', 'Business module overrides updated.');
    }

    private function validatedModules(Request $request, bool $plan): array
    {
        $registry = $this->entitlements->registry();
        $data = $request->validate([
            'modules' => ['sometimes', 'array:'.implode(',', array_keys($registry))],
            'modules.*' => ['array:mode,limit'],
            'modules.*.mode' => ['required', Rule::in($plan ? ['inherit', 'allow'] : ['inherit', 'allow', 'deny'])],
            'modules.*.limit' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ]);

        $selected = [];
        foreach ($data['modules'] ?? [] as $key => $setting) {
            $enabled = $setting['mode'] === 'allow';
            if ($enabled && ! $registry[$key]['available']) {
                throw ValidationException::withMessages(['modules.'.$key.'.mode' => 'This module is planned and cannot be enabled.']);
            }

            $limit = $setting['limit'] ?? null;
            if ($limit !== null && ! isset($registry[$key]['limit'])) {
                throw ValidationException::withMessages(['modules.'.$key.'.limit' => 'This module has no supported usage limit.']);
            }
            if ($setting['mode'] !== 'inherit') {
                $selected[$key] = ['enabled' => $enabled, 'limit' => $enabled && $limit !== null ? (int) $limit : null];
            }
        }

        return $selected;
    }
}
