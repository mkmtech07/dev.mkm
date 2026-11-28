<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantRequest;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BusinessSettingsController extends Controller
{
    public function edit(Tenant $tenant): View
    {
        return view('admin.business.settings', compact('tenant'));
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], ...TenantRequest::contactRules()]);

        DB::transaction(function () use ($tenant, $data): void {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            Gate::authorize('manageBusinessSettings', $tenant);
            $tenant->update($data);
        }, 3);

        return to_route('admin.business.settings.edit', $tenant)->with('success', 'Business settings updated.');
    }
}
