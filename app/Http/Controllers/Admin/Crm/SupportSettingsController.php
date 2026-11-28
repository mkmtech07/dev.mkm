<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmSales;
use App\Services\Crm\SupportAccess;
use App\Services\Crm\SupportTickets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportSettingsController extends Controller
{
    public function __construct(private readonly CrmAccess $crm, private readonly SupportAccess $access, private readonly SupportTickets $tickets) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $this->access->context($request, 'configure');
        $settings = $this->access->settings($tenant->id);
        $categories = $this->crm->business($tenant->id, 'crm_support_categories')->orderBy('name')->paginate(20);
        $slas = $this->crm->business($tenant->id, 'crm_support_slas')->get()->keyBy('priority');
        $users = $this->users($tenant)->with('user:id,name')->get();

        return view('admin.business.crm.support.settings', compact('tenant', 'settings', 'categories', 'slas', 'users'));
    }

    public function initialize(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'configure', fn () => $this->tickets->initialize($tenant->id));

        return back()->with('success', 'Support settings initialized.');
    }

    public function save(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->access->write($request, 'configure', function () use ($request, $tenant): void {
            $this->tickets->initialize($tenant->id);
            $rules = ['enabled' => 'required|boolean', 'storefront_enabled' => 'required|boolean',
                'priority' => ['required', Rule::in(CrmSales::PRIORITIES)]];
            $member = Rule::exists('tenant_memberships', 'user_id')->where('tenant_id', $tenant->id)->where('status', 'active')
                ->whereIn('role', ['owner', 'business_admin', 'manager']);
            foreach (['default_user_id', 'escalation_user_id'] as $column) {
                $rules[$column] = ['nullable', 'integer', $member];
            }
            foreach (CrmSales::PRIORITIES as $priority) {
                $rules['sla.'.$priority.'.response'] = 'required|integer|between:1,525600';
                $rules['sla.'.$priority.'.resolution'] = 'required|integer|between:1,525600|gte:sla.'.$priority.'.response';
            }
            $data = $request->validate($rules);
            foreach ($data['sla'] as $priority => $sla) {
                DB::table('crm_support_slas')->where('tenant_id', $tenant->id)->where('priority', $priority)
                    ->update(['response_minutes' => $sla['response'], 'resolution_minutes' => $sla['resolution']]);
            }
            unset($data['sla']);
            $this->crm->business($tenant->id, 'crm_support_settings')->update([...$data, 'updated_at' => now()]);
        });

        return back()->with('success', 'Support settings saved.');
    }

    public function category(Request $request, Tenant $tenant, ?int $id = null): RedirectResponse
    {
        $this->access->write($request, 'configure', function () use ($request, $tenant, $id): void {
            $this->tickets->initialize($tenant->id);
            $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('crm_support_categories')
                ->where('tenant_id', $tenant->id)->ignore($id)], 'active' => 'required|boolean']);
            $rows = $this->crm->business($tenant->id, 'crm_support_categories');
            if ($id) {
                abort_unless((clone $rows)->find($id), 404);
                $rows->where('id', $id)->update([...$data, 'updated_at' => now()]);
            } else {
                $rows->insert(['tenant_id' => $tenant->id, ...$data, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return back()->with('success', 'Support category saved.');
    }

    private function users(Tenant $tenant): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $tenant->memberships()->active()->whereIn('role', ['owner', 'business_admin', 'manager']);
    }
}
