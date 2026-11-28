<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmDirectories;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmDirectories $directories) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $this->access->context($request, 'configure');
        $sources = $this->access->business($tenant->id, 'crm_lead_sources')->orderBy('name')->get();
        $pipelines = $this->access->business($tenant->id, 'crm_pipelines')->orderBy('name')->get();
        $stages = $this->access->business($tenant->id, 'crm_stages')->orderBy('position')->orderBy('id')->get()->groupBy('pipeline_id');

        return view('admin.business.crm.settings', compact('tenant', 'sources', 'pipelines', 'stages'));
    }

    public function initialize(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, fn ($context) => $this->directories->initialize($context->tenant()->id), 'configure', branch: false);

        return back()->with('success', 'CRM defaults are available.');
    }

    public function source(Request $request, Tenant $tenant, ?int $id = null): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $tenant = $context->tenant()->id;
            $this->directories->initialize($tenant);
            $rows = $this->access->business($tenant, 'crm_lead_sources');
            if ($id) {
                abort_unless((clone $rows)->where('id', $id)->exists(), 404);
            }
            $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('crm_lead_sources')->where('tenant_id', $tenant)->ignore($id)],
                'active' => 'required|boolean']);
            $id ? $rows->where('id', $id)->update([...$data, 'updated_at' => now()])
                : $rows->insert(['tenant_id' => $tenant, ...$data, 'created_at' => now(), 'updated_at' => now()]);
        }, 'configure', branch: false);

        return back()->with('success', 'Lead source saved.');
    }

    public function pipeline(Request $request, Tenant $tenant, ?int $id = null): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $tenant = $context->tenant()->id;
            $this->directories->initialize($tenant);
            $rows = $this->access->business($tenant, 'crm_pipelines');
            if ($id) {
                abort_unless((clone $rows)->where('id', $id)->exists(), 404);
            }
            $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('crm_pipelines')->where('tenant_id', $tenant)->ignore($id)],
                'description' => 'nullable|string|max:500', 'active' => 'required|boolean']);
            if ($id && ! $data['active'] && DB::table('crm_opportunities')->where('tenant_id', $tenant)->where('pipeline_id', $id)->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['active' => 'Close the pipeline’s open opportunities before retiring it.']);
            }
            $id ? $rows->where('id', $id)->update([...$data, 'updated_at' => now()])
                : $this->directories->createPipeline($tenant, $data);
        }, 'configure', branch: false);

        return back()->with('success', 'Pipeline saved.');
    }

    public function stage(Request $request, Tenant $tenant, int $pipeline, ?int $id = null): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $pipeline, $id): void {
            $data = $request->validate(['name' => 'required|string|max:100', 'position' => 'required|integer|between:1,10001',
                'probability' => 'required|integer|between:0,100', 'active' => 'required|boolean']);
            $this->directories->saveStage($context->tenant()->id, $pipeline, $id, $data);
        }, 'configure', branch: false);

        return back()->with('success', 'Stage saved.');
    }
}
