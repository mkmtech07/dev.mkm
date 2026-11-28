<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\CustomerType;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAmounts;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmCustomers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmCustomers $customers) {}

    public function segments(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request);
        $segments = $this->access->business($tenant->id, 'crm_customer_segments')
            ->when(! $this->customers->finance($context), fn ($query) => $query->whereNotIn('rule', ['repeat', 'high_value']))
            ->orderBy('name')->get();
        $tags = $this->access->business($tenant->id, 'crm_customer_tags')->orderBy('name')->get();
        $sources = $this->access->business($tenant->id, 'crm_lead_sources')->orderBy('name')->get();
        $data = $request->validate(['segment' => 'nullable|integer|min:1']);
        $selected = isset($data['segment']) ? $segments->firstWhere('id', $data['segment']) ?? abort(404) : null;
        $customers = $selected ? $this->customers->segment($context, $selected)->orderBy('name')->orderBy('id')
            ->simplePaginate(20, ['tenant_customers.id', 'code', 'name', 'type', 'status'])->withQueryString() : null;
        $manage = $this->access->allows($context, 'configure') && $this->access->enabled($context);
        $rules = $this->customers->finance($context) ? CrmCustomers::RULES : array_diff_key(CrmCustomers::RULES, array_flip(['repeat', 'high_value']));

        return view('admin.business.crm.segments', compact('tenant', 'segments', 'selected', 'tags', 'sources', 'customers', 'manage', 'rules'));
    }

    public function tag(Request $request, Tenant $tenant, ?int $id = null): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $tenant = $context->tenant()->id;
            $data = $request->validate(['name' => ['required','string','max:80', Rule::unique('crm_customer_tags')->where('tenant_id', $tenant)->ignore($id)],
                'active' => 'required|boolean']);
            $tags = $this->access->business($tenant, 'crm_customer_tags');
            if ($id) {
                abort_unless((clone $tags)->where('id', $id)->exists(), 404);
                $tags->where('id', $id)->update([...$data, 'updated_at' => now()]);
            } else {
                $tags->insert(['tenant_id' => $tenant, ...$data, 'created_at' => now(), 'updated_at' => now()]);
            }
        }, 'configure', branch: false);

        return back()->with('success', 'CRM tag saved.');
    }

    public function segment(Request $request, Tenant $tenant, ?int $id = null): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $tenant = $context->tenant()->id;
            $data = $request->validate([
                'name' => ['required','string','max:100', Rule::unique('crm_customer_segments')->where('tenant_id', $tenant)->ignore($id)],
                'rule' => ['required', Rule::in(array_keys(CrmCustomers::RULES))],
                'tag_id' => ['nullable', 'required_if:rule,tag', 'integer', Rule::exists('crm_customer_tags','id')->where('tenant_id', $tenant)->where('active', true)],
                'source_id' => ['nullable', 'required_if:rule,source', 'integer', Rule::exists('crm_lead_sources','id')->where('tenant_id', $tenant)],
                'threshold' => 'nullable|required_if:rule,high_value', 'match_text' => 'nullable|required_if:rule,location,type|string|max:120',
            ]);
            $rule = $data['rule'];
            abort_if(in_array($rule, ['repeat', 'high_value'], true) && ! $this->customers->finance($context), 403);
            $threshold = $rule === 'high_value' ? BillingAmounts::input($data['threshold'], 2, 'threshold') : null;
            if (($threshold !== null && $threshold <= 0)
                || ($rule === 'type' && ! CustomerType::tryFrom($data['match_text']))) {
                throw ValidationException::withMessages(['rule' => 'Enter a positive sales threshold or a supported customer type.']);
            }
            $fields = ['name' => $data['name'], 'rule' => $rule, 'tag_id' => $rule === 'tag' ? $data['tag_id'] : null,
                'source_id' => $rule === 'source' ? $data['source_id'] : null, 'threshold_minor' => $threshold,
                'match_text' => in_array($rule, ['type', 'location'], true) ? $data['match_text'] : null, 'updated_at' => now()];
            $rows = $this->access->business($tenant, 'crm_customer_segments');
            if ($id) {
                abort_unless((clone $rows)->where('id', $id)->exists(), 404);
                $rows->where('id', $id)->update($fields);
            } else {
                $rows->insert(['tenant_id' => $tenant, ...$fields, 'created_at' => now()]);
            }
        }, 'configure', branch: false);

        return back()->with('success', 'Customer segment saved.');
    }

    public function assignments(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $tenant = $context->tenant();
            $tenant->customers()->findOrFail($id);
            $data = $request->validate(['tag_id' => ['required', 'integer', Rule::exists('crm_customer_tags','id')->where('tenant_id', $tenant->id)->where('active', true)],
                'active' => 'required|boolean']);
            $scope = ['tenant_id' => $tenant->id, 'customer_id' => $id, 'tag_id' => $data['tag_id']];
            $fields = ['active' => $data['active'], 'updated_by' => $context->membership->user_id, 'updated_at' => now()];
            $table = DB::table('crm_tag_assignments')->where($scope);
            if ($table->exists()) {
                $table->update($fields);
            } else {
                $table->insert([...$scope, ...$fields, 'created_at' => now()]);
            }
        }, 'configure', branch: false);

        return back()->with('success', 'Customer tag updated.');
    }

    public function consent(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $context->tenant()->customers()->findOrFail($id);
            $data = $request->validate(['source' => 'required|string|max:150',
                ...array_fill_keys([...array_keys(CrmCustomers::CHANNELS), 'do_not_contact'], 'required|boolean')]);
            $this->customers->consent($context, $id, $data);
        }, 'configure', branch: false);

        return back()->with('success', 'Communication preferences recorded.');
    }
}
