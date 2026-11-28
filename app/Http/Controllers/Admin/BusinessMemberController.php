<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\TenantMembershipManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BusinessMemberController extends Controller
{
    private const BRANCH_VALIDATION_MESSAGES = [
        'branch_ids.*.exists' => 'Select branches from this business.',
        'branch_ids.*.distinct' => 'Select each branch only once.',
    ];

    public function index(Request $request, Tenant $tenant): View
    {
        $memberships = $tenant->memberships()->with('user')
            ->when(! $this->isPlatformRoute($request), fn ($query) => $query->with('branches'))
            ->latest('id')->paginate(15);

        return view('admin.business.members.index', [
            'tenant' => $tenant,
            'memberships' => $memberships,
            ...$this->formData($request, $tenant),
        ]);
    }

    public function store(Request $request, Tenant $tenant, TenantMembershipManager $memberships): RedirectResponse
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(['existing', 'staff'])]])['kind'];
        $platform = $this->isPlatformRoute($request);
        $email = ['required', 'string', 'email', 'max:255'];
        $rules = ['email' => $email, 'role' => ['required', Rule::enum(BusinessRole::class)]];
        if ($kind === 'staff') {
            $rules = [
                ...$rules,
                'name' => ['required', 'string', 'max:255'],
                'email' => [...$email, 'lowercase', Rule::unique(User::class)],
                'password' => ['required', 'confirmed', Password::defaults()],
            ];
        }

        $data = $request->validateWithBag(
            $kind, $platform ? $rules : [...$rules, ...$this->branchRules($tenant)], self::BRANCH_VALIDATION_MESSAGES,
        );
        $role = BusinessRole::from($data['role']);
        $branchIds = $data['branch_ids'] ?? [];

        try {
            if ($kind === 'staff') {
                unset($data['role'], $data['branch_ids']);
                $memberships->createStaff($tenant, $data, $role, $platform, $branchIds);
            } else {
                $memberships->addExisting($tenant, $data['email'], $role, $platform, $branchIds);
            }
        } catch (ValidationException $exception) {
            throw $exception->errorBag($kind);
        }

        return to_route($this->routePrefix($request).'.index', $tenant)->with('success', 'Business member added.');
    }

    public function edit(Request $request, Tenant $tenant, TenantMembership $membership): View
    {
        $this->authorizeEdit($request, $tenant, $membership);
        $membership->load($this->isPlatformRoute($request) ? ['user'] : ['user', 'branches']);

        return view('admin.business.members.edit', [
            'tenant' => $tenant,
            'membership' => $membership,
            ...$this->formData($request, $tenant),
        ]);
    }

    public function update(Request $request, Tenant $tenant, TenantMembership $membership, TenantMembershipManager $memberships): RedirectResponse
    {
        $this->authorizeEdit($request, $tenant, $membership);
        $platform = $this->isPlatformRoute($request);
        $rules = [
            'role' => ['required', Rule::enum(BusinessRole::class)],
            'status' => ['required', Rule::in([TenantMembership::ACTIVE, TenantMembership::INACTIVE])],
        ];
        if (! $platform) {
            $rules = [...$rules, ...$this->branchRules($tenant), 'update_branches' => ['sometimes', 'accepted']];
        }
        $data = $request->validate($rules, self::BRANCH_VALIDATION_MESSAGES);
        $branchIds = $data['branch_ids'] ?? (isset($data['update_branches']) ? [] : null);

        $memberships->update($tenant, $membership, BusinessRole::from($data['role']), $data['status'], $platform, $branchIds);

        $destination = $this->routePrefix($request).'.index';
        if (! $platform && Gate::denies('manageBusinessMembers', $tenant)) {
            return to_route('admin.business.dashboard')->with('success', 'Business membership updated.');
        }

        return to_route($destination, $tenant)->with('success', 'Business membership updated.');
    }

    private function authorizeEdit(Request $request, Tenant $tenant, TenantMembership $membership): void
    {
        if ($membership->role === BusinessRole::Owner && ! $this->isPlatformRoute($request)) {
            Gate::authorize('manageBusinessOwners', $tenant);
        }
    }

    private function formData(Request $request, Tenant $tenant): array
    {
        $platform = $this->isPlatformRoute($request);
        $canManageOwners = $platform || Gate::allows('manageBusinessOwners', $tenant);

        return [
            'prefix' => $this->routePrefix($request),
            'canManageOwners' => $canManageOwners,
            'roles' => array_filter(BusinessRole::cases(), fn (BusinessRole $role) => $canManageOwners || $role !== BusinessRole::Owner),
            'branches' => $platform ? null : $tenant->branches()->orderBy('name')->orderBy('id')->get(),
        ];
    }

    private function branchRules(Tenant $tenant): array
    {
        return [
            'branch_ids' => ['sometimes', 'array', 'list'],
            'branch_ids.*' => ['bail', 'required', 'integer', 'distinct', Rule::exists('tenant_branches', 'id')->where('tenant_id', $tenant->id)],
        ];
    }

    private function routePrefix(Request $request): string
    {
        return $this->isPlatformRoute($request) ? 'admin.tenants.members' : 'admin.business.members';
    }

    private function isPlatformRoute(Request $request): bool
    {
        return $request->routeIs('admin.tenants.members.*');
    }
}
