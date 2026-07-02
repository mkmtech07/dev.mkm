<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClientRequirementRequest;
use App\Models\ClientRequirement;
use App\Models\ClientRequirementFile;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\WebsiteSetting;
use App\Services\ClientRequirementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientRequirementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $requirements = $this->applyFilters(
            ClientRequirement::query()
                ->with(['lead:id,name,company_name', 'proposal:id,proposal_no,title', 'servicePackage:id,name'])
                ->withCount('files'),
            $filters,
        )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.client-requirements.index', [
            'requirements' => $requirements,
            ...$filters,
        ]);
    }

    public function create(Request $request, ClientRequirementService $service): View
    {
        $requirement = new ClientRequirement([
            'status' => 'draft',
            'is_public_enabled' => true,
            'public_token' => $service->generatePublicToken(),
        ]);

        if ($request->integer('proposal_id') > 0) {
            $proposal = Proposal::query()->with(['items.package', 'lead.package', 'tenant'])->find($request->integer('proposal_id'));
            if ($proposal) {
                $requirement->fill($service->getRequirementDataFromProposal($proposal));
            }
        } elseif ($request->integer('lead_id') > 0) {
            $lead = Lead::query()->with(['service:id,title', 'package:id,name,type,price_label,timeline'])->find($request->integer('lead_id'));
            if ($lead) {
                $requirement->fill($service->getRequirementDataFromLead($lead));
            }
        }

        $requirement->public_token = $requirement->public_token ?: $service->generatePublicToken();

        return view('admin.client-requirements.create', $this->formData($requirement));
    }

    public function store(ClientRequirementRequest $request, ClientRequirementService $service): RedirectResponse
    {
        $requirement = $service->createRequirement($request->validated());

        return to_route('admin.client-requirements.show', $requirement)
            ->with('success', 'Client requirement form created successfully.');
    }

    public function show(ClientRequirement $clientRequirement): View
    {
        $clientRequirement->load([
            'lead:id,name,email,phone,company_name,subject,message',
            'proposal:id,proposal_no,title,total_amount,currency',
            'servicePackage:id,name,price_label',
            'tenant:id,name,client_email,client_phone',
            'creator:id,name',
            'updater:id,name',
            'files',
        ]);

        return view('admin.client-requirements.show', ['requirement' => $clientRequirement]);
    }

    public function edit(ClientRequirement $clientRequirement): View
    {
        return view('admin.client-requirements.edit', $this->formData($clientRequirement));
    }

    public function update(
        ClientRequirementRequest $request,
        ClientRequirement $clientRequirement,
        ClientRequirementService $service,
    ): RedirectResponse {
        $requirement = $service->updateRequirement($clientRequirement, $request->validated());

        return to_route('admin.client-requirements.show', $requirement)
            ->with('success', 'Client requirement form updated successfully.');
    }

    public function destroy(ClientRequirement $clientRequirement): RedirectResponse
    {
        $clientRequirement->delete();

        return to_route('admin.client-requirements.index')
            ->with('success', 'Client requirement form deleted successfully.');
    }

    public function copyLink(
        Request $request,
        ClientRequirement $clientRequirement,
        ClientRequirementService $service,
    ): JsonResponse|RedirectResponse {
        if (! $clientRequirement->publicUrl()) {
            $clientRequirement = $service->enablePublicLink($clientRequirement);
        }

        if ($request->expectsJson()) {
            return response()->json(['url' => $clientRequirement->publicUrl()]);
        }

        return back()
            ->with('success', 'Requirement public link is ready to copy.')
            ->with('requirement_link', $clientRequirement->publicUrl());
    }

    public function togglePublic(ClientRequirement $clientRequirement, ClientRequirementService $service): RedirectResponse
    {
        $requirement = $clientRequirement->is_public_enabled
            ? $service->disablePublicLink($clientRequirement)
            : $service->enablePublicLink($clientRequirement);

        return back()->with('success', 'Public requirement link '.($requirement->is_public_enabled ? 'enabled' : 'disabled').'.');
    }

    public function markReviewed(ClientRequirement $clientRequirement, ClientRequirementService $service): RedirectResponse
    {
        $service->markStatus($clientRequirement, 'reviewed');

        return back()->with('success', 'Client requirement marked as reviewed.');
    }

    public function markCompleted(ClientRequirement $clientRequirement, ClientRequirementService $service): RedirectResponse
    {
        $service->markStatus($clientRequirement, 'completed');

        return back()->with('success', 'Client requirement marked as completed.');
    }

    public function print(ClientRequirement $clientRequirement): View
    {
        $clientRequirement->load(['files', 'lead:id,name', 'proposal:id,proposal_no,title', 'servicePackage:id,name', 'tenant:id,name']);

        return view('admin.client-requirements.print', [
            'requirement' => $clientRequirement,
            'websiteSettings' => $this->websiteSettingsFor($clientRequirement),
        ]);
    }

    public function downloadFile(ClientRequirement $clientRequirement, ClientRequirementFile $file): StreamedResponse
    {
        abort_unless($file->client_requirement_id === $clientRequirement->id, 404);
        abort_unless(str_starts_with($file->file_path, 'client-requirements/'.$clientRequirement->id.'/'), 404);
        abort_unless(! str_contains($file->file_path, '..') && Storage::disk('local')->exists($file->file_path), 404);

        return Storage::disk('local')->download($file->file_path, $file->original_name ?: basename($file->file_path));
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'status' => in_array($request->query('status'), ClientRequirement::STATUSES, true) ? $request->query('status') : '',
            'projectType' => in_array($request->query('project_type'), ClientRequirement::PROJECT_TYPES, true) ? $request->query('project_type') : '',
            'dateFrom' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_from')) ? $request->query('date_from') : '',
            'dateTo' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date_to')) ? $request->query('date_to') : '',
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('requirement_no', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('client_phone', 'like', "%{$search}%")
                    ->orWhere('client_email', 'like', "%{$search}%")
                    ->orWhere('client_business_name', 'like', "%{$search}%")
                    ->orWhere('business_name', 'like', "%{$search}%");
            }))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['projectType'] !== '', fn (Builder $query) => $query->where('project_type', $filters['projectType']))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['dateTo']));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(ClientRequirement $requirement): array
    {
        return [
            'requirement' => $requirement,
            'leads' => Lead::query()->latest()->limit(200)->get(['id', 'name', 'company_name', 'email', 'phone']),
            'proposals' => Schema::hasTable('proposals')
                ? Proposal::query()->latest()->limit(200)->get(['id', 'proposal_no', 'title', 'client_name', 'client_business_name'])
                : collect(),
            'servicePackages' => Schema::hasTable('service_packages')
                ? ServicePackage::query()->active()->ordered()->get(['id', 'name', 'price_label'])
                : collect(),
            'tenants' => Schema::hasTable('tenants')
                ? Tenant::query()->orderBy('name')->get(['id', 'name', 'client_email', 'client_phone'])
                : collect(),
        ];
    }

    private function websiteSettingsFor(ClientRequirement $requirement): WebsiteSetting
    {
        $query = WebsiteSetting::withoutTenant();
        if ($requirement->tenant_id) {
            $tenantSettings = (clone $query)->where('tenant_id', $requirement->tenant_id)->first();
            if ($tenantSettings) {
                return $tenantSettings;
            }
        }

        return $query->oldest('id')->first() ?? new WebsiteSetting([
            'site_name' => config('app.name', 'CMS Website'),
        ]);
    }
}
