<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmCampaigns;
use App\Services\Crm\CrmCustomers;
use App\Support\CsvCell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    public function __construct(private readonly CrmAccess $access, private readonly CrmCampaigns $campaigns,
        private readonly CrmCustomers $customers) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $context = $this->access->context($request, 'configure');
        $rows = $this->access->business($tenant->id, 'crm_campaigns')->latest('id')->paginate(20);
        $segments = $this->access->business($tenant->id, 'crm_customer_segments')
            ->when(! $this->customers->finance($context), fn ($rows) => $rows->whereNotIn('rule', ['repeat', 'high_value']))->orderBy('name')->get();
        $users = $context->tenant()->memberships()->active()->whereIn('role', ['owner','business_admin','manager'])->with('user:id,name')->get();

        return view('admin.business.crm.campaigns', compact('tenant', 'rows', 'segments', 'users'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $id = $this->access->write($request, fn ($context) => $this->campaigns->create($context, $request->validate([
            'name' => 'required|string|max:160', 'channel' => ['required', Rule::in(array_keys(CrmCustomers::CHANNELS))], 'segment_id' => 'required|integer|min:1',
            'assigned_user_id' => 'required|integer|min:1', 'budget' => 'required', 'description' => 'nullable|string|max:3000',
            'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
        ])), 'configure', branch: false);

        return to_route('admin.business.crm.campaign.show', [$tenant, $id])->with('success', 'Campaign drafted.');
    }

    public function show(Request $request, Tenant $tenant, int $id): View
    {
        $context = $this->access->context($request, 'configure');
        $record = $this->access->business($tenant->id, 'crm_campaigns')->find($id) ?? abort(404);
        $segment = $this->access->business($tenant->id, 'crm_customer_segments')->find($record->segment_id);
        $canPreview = ! in_array($segment->rule, ['repeat','high_value'], true) || $this->customers->finance($context);
        $recipients = $canPreview ? $this->campaigns->recipients($context, $record)->orderBy('tenant_customers.name')->orderBy('tenant_customers.id')
            ->simplePaginate(15, ['*'], 'recipient_page')->withQueryString() : null;
        $links = $this->access->records($context, 'crm_campaign_links')->where('campaign_id', $id);
        $leads = (clone $links)->whereNotNull('lead_id')->count();
        $won = (clone $links)->join('crm_opportunities as opportunity', 'opportunity.id', '=', 'crm_campaign_links.opportunity_id')
            ->join('crm_stages as stage', 'stage.id', '=', 'opportunity.stage_id')->where('stage.kind', 'won')
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(opportunity.value_minor), 0) as value_minor')->first();
        $opportunities = (clone $links)->whereNotNull('opportunity_id')->count();
        $linkedRecords = $links->leftJoin('crm_leads as lead', 'lead.id', '=', 'crm_campaign_links.lead_id')
            ->leftJoin('crm_opportunities as opportunity', 'opportunity.id', '=', 'crm_campaign_links.opportunity_id')
            ->latest('crm_campaign_links.id')->simplePaginate(10, ['crm_campaign_links.lead_id', 'crm_campaign_links.opportunity_id', 'lead.reference as lead_reference',
                'opportunity.reference as opportunity_reference'], 'link_page')->withQueryString();
        $assignee = DB::table('users')->where('id', $record->assigned_user_id)->value('name');
        $history = $this->access->business($tenant->id, 'crm_campaign_events')->where('campaign_id', $id)
            ->join('users as actor', 'actor.id', '=', 'crm_campaign_events.actor_id')->latest('crm_campaign_events.id')
            ->simplePaginate(10, ['action','details','crm_campaign_events.created_at','actor.name as actor'], 'history_page')->withQueryString();

        return view('admin.business.crm.campaign-detail', compact('tenant', 'record', 'segment', 'assignee', 'recipients', 'leads', 'won',
            'opportunities', 'linkedRecords', 'history'));
    }

    public function transition(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $record = $this->access->business($context->tenant()->id, 'crm_campaigns')->lockForUpdate()->find($id) ?? abort(404);
            $data = $request->validate(['status' => ['required', Rule::in(array_keys(CrmCampaigns::TRANSITIONS))]]);
            $this->campaigns->change($context, $record, $data['status']);
        }, 'configure', branch: false);

        return back()->with('success', 'Campaign status recorded.');
    }

    public function link(Request $request, Tenant $tenant, int $id): RedirectResponse
    {
        $this->access->write($request, function ($context) use ($request, $id): void {
            $record = $this->access->business($context->tenant()->id, 'crm_campaigns')->lockForUpdate()->find($id) ?? abort(404);
            $data = $request->validate(['kind' => 'required|in:lead,opportunity', 'related_id' => 'required|integer|min:1']);
            $this->campaigns->link($context, $record, $data['kind'], $data['related_id']);
        }, 'configure', branch: false);

        return back()->with('success', 'Campaign attribution recorded.');
    }

    public function export(Request $request, Tenant $tenant, int $id): StreamedResponse
    {
        $context = $this->access->context($request, 'configure');
        $record = $this->access->business($tenant->id, 'crm_campaigns')->find($id) ?? abort(404);
        $recipients = $this->campaigns->recipients($context, $record);

        return response()->streamDownload(function () use ($recipients): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Customer code', 'Customer', 'Authorized contact'], escape: '');
            foreach ($recipients->lazyById(200, 'tenant_customers.id', 'id') as $customer) {
                fputcsv($stream, array_map(CsvCell::protect(...), [$customer->code, $customer->name, $customer->contact]), escape: '');
            }
            fclose($stream);
        }, 'crm-campaign-recipients.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }
}
