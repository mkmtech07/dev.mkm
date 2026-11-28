<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Quotations\Quotation;
use App\Models\Tenant;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmDirectories;
use App\Services\Crm\CrmHistory;
use App\Services\Crm\CrmQuotes;
use App\Services\Crm\CrmSales;
use App\Services\Quotations\QuotationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmSales $sales,
        private readonly CrmDirectories $directories, private readonly CrmHistory $history, private readonly CrmQuotes $quotes) {}

    public function show(Request $request, Tenant $tenant, string $kind, int $id): View
    {
        $context = $this->access->context($request);
        $record = $this->sales->record($context, 'crm_'.$kind, $id);
        $type = $kind === 'leads' ? 'lead' : 'opportunity';
        $history = $this->history->rows($type, $record)->simplePaginate(10, ['*'], 'history_page')->withQueryString();
        $activities = $this->access->records($context, 'crm_activities')->where($type.'_id', $id)->latest('scheduled_at')
            ->simplePaginate(10, ['*'], 'activity_page')->withQueryString();
        $enabled = $this->access->enabled($context) && $context->branch !== null;
        $isLead = $type === 'lead';
        $stages = $isLead ? collect() : $this->directories->stages($tenant->id, $record->pipeline_id)->where('active', true)->orderBy('position')->get();
        $related = $isLead ? $this->access->records($context, 'crm_opportunities')->where('lead_id', $id)->first() : null;
        $quotations = $isLead ? null : $this->quotes->related($context, $record);
        $canQuote = ! $isLead && $enabled && $record->customer_id && app(QuotationAccess::class)->allows($context, 'manage');
        $canReopen = $context->membership->hasBusinessWideAccess();
        $pipelines = $isLead && $enabled ? $this->access->business($tenant->id, 'crm_pipelines')->where('active', true)->orderBy('name')->get() : collect();

        return view('admin.business.crm.sales-detail', compact('tenant', 'kind', 'type', 'record', 'history', 'activities', 'enabled',
            'isLead', 'stages', 'related', 'quotations', 'canQuote', 'canReopen', 'pipelines'));
    }

    public function form(Request $request, Tenant $tenant, string $kind, ?int $id = null): View
    {
        $context = $this->access->context($request, 'write');
        $branch = $context->requireBranch();
        $record = $id ? $this->sales->record($context, 'crm_'.$kind, $id) : null;
        $isLead = $kind === 'leads';
        $assignees = $this->access->assignees($tenant->id, $branch->id)->join('users', 'users.id', '=', 'member.user_id')
            ->orderBy('users.name')->get(['users.id', 'users.name']);
        $options = $this->access->business($tenant->id, $isLead ? 'crm_lead_sources' : 'crm_pipelines')
            ->where(fn ($rows) => $rows->where('active', true)->when($isLead && $record, fn ($items) => $items->orWhere('id', $record->source_id)))
            ->orderBy('name')->get();
        $linkedLead = ! $isLead && ! $id && $request->integer('lead')
            ? $this->sales->record($context, 'crm_leads', $request->integer('lead')) : null;

        return view('admin.business.crm.sales-form', compact('tenant', 'kind', 'record', 'isLead', 'branch', 'assignees', 'options', 'linkedLead'));
    }

    public function save(Request $request, Tenant $tenant, string $kind, ?int $id = null): RedirectResponse
    {
        $record = $this->access->write($request, function ($context) use ($request, $kind, $id) {
            $isLead = $kind === 'leads';
            $phone = ['nullable', 'string', 'max:30', 'regex:/\A\+?(?:[ ()-]*[0-9]){5,18}[ ()-]*\z/'];
            $data = $request->validate([
                'name' => 'required|string|max:160', 'value' => 'required', 'assigned_user_id' => 'required|integer|min:1',
                'priority' => ['required', Rule::in(CrmSales::PRIORITIES)], 'catalog_item_id' => 'nullable|integer|min:1',
                'interests' => 'nullable|string|max:1000', 'notes' => 'nullable|string|max:3000',
                ...($isLead ? ['source_id' => 'required|integer|min:1', 'company' => 'nullable|string|max:160',
                    'contact' => 'nullable|string|max:160', 'email' => 'nullable|email|max:255', 'phone' => $phone, 'alternate_phone' => $phone,
                    'address' => 'nullable|string|max:500', 'tags' => 'nullable|string|max:300', 'follow_up_at' => 'nullable|date_format:Y-m-d\TH:i',
                    'confirm_duplicate' => 'sometimes|accepted']
                    : ['expected_on' => 'nullable|date_format:Y-m-d', 'next_action' => 'nullable|string|max:500', ...($id
                        ? ['version' => 'required|integer|min:1']
                        : ['customer_id' => 'nullable|integer|min:1', 'lead_id' => 'nullable|integer|min:1', 'pipeline_id' => 'required|integer|min:1'])]),
            ]);

            return $isLead ? $this->sales->saveLead($context, $data, $id) : $this->sales->saveOpportunity($context, $data, $id);
        });

        return to_route('admin.business.crm.record', [$tenant, $kind, $record->id])->with('success', 'CRM record saved.');
    }

    public function state(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $data = $request->validate(['status' => ['required', Rule::in(array_keys(CrmSales::LEAD_STATES))], 'reason' => 'nullable|string|max:500']);
            $this->sales->changeLead($context, $id, $data['status'], $data['reason'] ?? null);
        });

        return back()->with('success', 'Lead status updated.');
    }

    public function convert(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $record = $this->access->write($request, fn ($context) => $this->sales->convert($context, $id, $request->validate([
            'request_key' => 'required|uuid', 'customer_id' => 'nullable|integer|min:1', 'pipeline_id' => 'nullable|integer|min:1',
        ])));

        return to_route('admin.business.customers.show', [$tenant, $record->customer_id])->with('success', 'Lead converted.');
    }

    public function move(Request $request, Tenant $tenant, int $id): RedirectResponse|JsonResponse
    {
        $opportunity = $this->access->write($request, function ($context) use ($request, $id) {
            $data = $request->validate(['stage_id' => 'required|integer|min:1', 'version' => 'required|integer|min:1', 'reason' => 'nullable|string|max:500']);

            return $this->sales->move($context, $id, $data['stage_id'], $data['version'], $data['reason'] ?? null);
        });
        if ($request->expectsJson()) {
            return response()->json(['stage_id' => $opportunity->stage_id, 'version' => $opportunity->version, 'closed' => $opportunity->closed_at !== null]);
        }

        return back()->with('success', 'Opportunity stage updated.');
    }

    public function quote(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $data = $request->validate(['quotation_id' => 'required|integer|min:1']);
            $quotation = $context->branchRecords(Quotation::class)->findOrFail($data['quotation_id']);
            $this->quotes->link($context, $id, $quotation);
        });

        return back()->with('success', 'Quotation linked.');
    }
}
