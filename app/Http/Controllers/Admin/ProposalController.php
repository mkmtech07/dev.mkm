<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProposalRequest;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\WebsiteSetting;
use App\Services\ActivityLogger;
use App\Services\ProposalService;
use App\Services\ServicePackageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ProposalController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $proposals = $this->applyFilters(
            Proposal::query()->with(['lead:id,name,company_name', 'tenant:id,name']),
            $filters,
        )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.proposals.index', [
            'proposals' => $proposals,
            ...$filters,
        ]);
    }

    public function create(Request $request, ProposalService $service): View
    {
        $lead = $request->integer('lead_id')
            ? Lead::query()->find($request->integer('lead_id'))
            : null;

        return view('admin.proposals.create', $this->formData($this->newProposalFromLead($lead, $service)));
    }

    public function store(ProposalRequest $request, ProposalService $service): RedirectResponse
    {
        $proposal = $service->createProposal($request->validated());

        return to_route('admin.proposals.show', $proposal)
            ->with('success', 'Proposal created successfully.');
    }

    public function show(Proposal $proposal): View
    {
        $proposal->load(['items', 'lead:id,name,email,phone,company_name,message', 'tenant:id,name,client_email,client_phone', 'creator:id,name']);

        return view('admin.proposals.show', compact('proposal'));
    }

    public function edit(Proposal $proposal): View
    {
        $proposal->load('items');

        return view('admin.proposals.edit', $this->formData($proposal));
    }

    public function update(ProposalRequest $request, Proposal $proposal, ProposalService $service): RedirectResponse
    {
        $proposal = $service->updateProposal($proposal, $request->validated());

        return to_route('admin.proposals.show', $proposal)
            ->with('success', 'Proposal updated successfully.');
    }

    public function destroy(Proposal $proposal): RedirectResponse
    {
        $proposal->delete();

        return to_route('admin.proposals.index')
            ->with('success', 'Proposal deleted successfully.');
    }

    public function print(Proposal $proposal, ActivityLogger $logger): View
    {
        $proposal->load(['items', 'lead:id,name', 'tenant:id,name,client_email,client_phone']);
        $logger->log('print', 'proposals', 'Opened print view for '.$proposal->proposal_no.'.', $proposal);

        return view('admin.proposals.print', [
            'proposal' => $proposal,
            'websiteSettings' => $this->websiteSettingsFor($proposal),
            'publicView' => false,
        ]);
    }

    public function duplicate(Proposal $proposal, ProposalService $service): RedirectResponse
    {
        $copy = $service->duplicateProposal($proposal);

        return to_route('admin.proposals.edit', $copy)
            ->with('success', 'Proposal duplicated successfully. Review and save the copy before sending.');
    }

    public function markSent(Proposal $proposal, ProposalService $service): RedirectResponse
    {
        $service->markStatus($proposal, 'sent');

        return back()->with('success', 'Proposal marked as sent.');
    }

    public function markAccepted(Proposal $proposal, ProposalService $service): RedirectResponse
    {
        $service->markStatus($proposal, 'accepted');

        return back()->with('success', 'Proposal marked as accepted.');
    }

    public function markRejected(Proposal $proposal, ProposalService $service): RedirectResponse
    {
        $service->markStatus($proposal, 'rejected');

        return back()->with('success', 'Proposal marked as rejected.');
    }

    public function togglePublic(Proposal $proposal, ProposalService $service): RedirectResponse
    {
        if ($proposal->is_public) {
            $proposal->update(['is_public' => false, 'public_token' => null, 'updated_by' => auth()->id()]);

            return back()->with('success', 'Public proposal sharing disabled.');
        }

        $proposal->update([
            'is_public' => true,
            'public_token' => $proposal->public_token ?: $service->generatePublicToken(),
            'updated_by' => auth()->id(),
        ]);

        return back()->with('success', 'Public proposal sharing enabled.');
    }

    public function regenerateToken(Proposal $proposal, ProposalService $service): RedirectResponse
    {
        $proposal->update([
            'is_public' => true,
            'public_token' => $service->generatePublicToken(),
            'updated_by' => auth()->id(),
        ]);

        return back()->with('success', 'Public share link regenerated.');
    }

    public function publicShow(string $proposalNo, string $token): View
    {
        $proposal = Proposal::withoutTenant()
            ->with(['items', 'tenant:id,name,client_email,client_phone'])
            ->publiclyShared()
            ->where('proposal_no', $proposalNo)
            ->where('public_token', $token)
            ->firstOrFail();

        return view('public.proposals.show', [
            'proposal' => $proposal,
            'websiteSettings' => $this->websiteSettingsFor($proposal),
            'publicView' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'status' => in_array($request->query('status'), Proposal::STATUSES, true) ? $request->query('status') : '',
            'projectType' => in_array($request->query('project_type'), Proposal::PROJECT_TYPES, true) ? $request->query('project_type') : '',
            'dateFrom' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_from')) ? $request->query('date_from') : '',
            'dateTo' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_to')) ? $request->query('date_to') : '',
        ];
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('proposal_no', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('client_phone', 'like', "%{$search}%")
                    ->orWhere('client_email', 'like', "%{$search}%")
                    ->orWhere('client_business_name', 'like', "%{$search}%");
            }))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['projectType'] !== '', fn (Builder $query) => $query->where('project_type', $filters['projectType']))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['dateTo']));
    }

    /** @return array<string, mixed> */
    private function formData(Proposal $proposal): array
    {
        return [
            'proposal' => $proposal,
            'leads' => Lead::query()->latest()->limit(200)->get(['id', 'name', 'company_name', 'email', 'phone']),
            'tenants' => Schema::hasTable('tenants')
                ? Tenant::query()->orderBy('name')->get(['id', 'name', 'client_email', 'client_phone'])
                : collect(),
            'servicePackages' => Schema::hasTable('service_packages')
                ? app(ServicePackageService::class)->getPackagesForProposal()
                : collect(),
            'plans' => Schema::hasTable('subscription_plans')
                ? SubscriptionPlan::query()->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'description', 'price', 'features'])
                : collect(),
            'defaultTerms' => app(ProposalService::class)->prepareDefaultTerms(),
        ];
    }

    private function newProposalFromLead(?Lead $lead, ProposalService $service): Proposal
    {
        $defaults = $service->prepareDefaultTerms();

        return new Proposal([
            'lead_id' => $lead?->id,
            'tenant_id' => $lead?->tenant_id,
            'client_name' => $lead?->name,
            'client_business_name' => $lead?->company_name,
            'client_phone' => $lead?->phone,
            'client_email' => $lead?->email,
            'business_type' => $lead?->source ? Lead::label($lead->source) : null,
            'title' => $lead?->subject ?: ($lead ? 'Proposal for '.$lead->name : ''),
            'short_summary' => $lead?->message,
            'currency' => 'INR',
            'status' => 'draft',
            'validity_date' => today()->addDays(15),
            'payment_terms' => $defaults['payment_terms'],
            'support_terms' => $defaults['support_terms'],
            'terms_conditions' => $defaults['terms_conditions'],
        ]);
    }

    private function websiteSettingsFor(Proposal $proposal): WebsiteSetting
    {
        $query = WebsiteSetting::withoutTenant();
        if ($proposal->tenant_id) {
            $tenantSettings = (clone $query)->where('tenant_id', $proposal->tenant_id)->first();
            if ($tenantSettings) {
                return $tenantSettings;
            }
        }

        return $query->oldest('id')->first() ?? new WebsiteSetting([
            'site_name' => config('app.name', 'CMS Website'),
        ]);
    }
}
