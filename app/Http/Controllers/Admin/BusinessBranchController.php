<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BranchType;
use App\Http\Controllers\Controller;
use App\Http\Requests\TenantBranchRequest;
use App\Models\Tenant;
use App\Models\TenantBranch;
use App\Services\BusinessWorkspace;
use App\Services\TenantBranchManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessBranchController extends Controller
{
    public function index(Request $request, Tenant $tenant, BusinessWorkspace $workspace): View
    {
        $membership = $workspace->selected($request, selectDefault: false);
        $canManage = $membership->hasBusinessWideAccess();
        abort_unless($canManage || $workspace->availableBranches($request, $membership)->isNotEmpty(), 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::enum(BranchType::class)],
            'status' => ['nullable', Rule::in(TenantBranch::STATUSES)],
        ]);
        $search = $filters['search'] ?? null;
        $branches = $workspace->visibleBranches($membership)
            ->when($search !== null, function (Builder $query) use ($search): void {
                $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->whereRaw("(name like ? escape '!' or code like ? escape '!' or city like ? escape '!')", [$pattern, $pattern, $pattern]);
            })
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderByDesc('is_primary')->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return view('admin.business.branches.index', compact('tenant', 'branches', 'filters', 'canManage'));
    }

    public function create(Tenant $tenant): View
    {
        return view('admin.business.branches.form', ['tenant' => $tenant, 'branch' => new TenantBranch]);
    }

    public function store(TenantBranchRequest $request, Tenant $tenant, TenantBranchManager $branches): RedirectResponse
    {
        $branch = $branches->save($tenant, $request->validated());

        return to_route('admin.business.branches.show', [$tenant, $branch])->with('success', 'Branch created.');
    }

    public function show(Request $request, Tenant $tenant, TenantBranch $branch, BusinessWorkspace $workspace): View
    {
        $membership = $workspace->selected($request, selectDefault: false);
        abort_unless($workspace->visibleBranches($membership)->whereKey($branch->id)->exists(), 403);
        $branch->loadCount(['memberships as assigned_members_count' => fn ($query) => $query->active()]);

        return view('admin.business.branches.show', compact('tenant', 'branch'));
    }

    public function edit(Tenant $tenant, TenantBranch $branch): View
    {
        return view('admin.business.branches.form', compact('tenant', 'branch'));
    }

    public function update(TenantBranchRequest $request, Tenant $tenant, TenantBranch $branch, TenantBranchManager $branches): RedirectResponse
    {
        $branches->save($tenant, $request->validated(), $branch);

        return to_route('admin.business.branches.show', [$tenant, $branch])->with('success', 'Branch updated.');
    }

    public function changeStatus(Request $request, Tenant $tenant, TenantBranch $branch, TenantBranchManager $branches): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(TenantBranch::STATUSES)]])['status'];
        $branches->changeStatus($tenant, $branch, $status);

        return to_route('admin.business.branches.show', [$tenant, $branch])->with('success', 'Branch status updated.');
    }

    public function makePrimary(Tenant $tenant, TenantBranch $branch, TenantBranchManager $branches): RedirectResponse
    {
        $branches->makePrimary($tenant, $branch);

        return to_route('admin.business.branches.show', [$tenant, $branch])->with('success', 'Primary branch updated.');
    }
}
