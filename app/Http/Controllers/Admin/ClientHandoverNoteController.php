<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClientHandoverNoteRequest;
use App\Models\ClientHandoverNote;
use App\Models\ClientProject;
use App\Models\ClientRequirement;
use App\Models\Proposal;
use App\Models\QaChecklistRun;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\WebsiteSetting;
use App\Services\ActivityLogger;
use App\Services\ClientHandoverNoteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ClientHandoverNoteController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $notes = $this->applyFilters(
            ClientHandoverNote::query()
                ->with([
                    'clientProject:id,project_no,project_title',
                    'proposal:id,proposal_no,title',
                    'clientRequirement:id,requirement_no,client_name',
                ]),
            $filters,
        )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.client-handover-notes.index', [
            'notes' => $notes,
            ...$filters,
        ]);
    }

    public function create(Request $request, ClientHandoverNoteService $service): View
    {
        $note = new ClientHandoverNote([
            'status' => 'draft',
            ...$service->prepareDefaultInstructions(),
            'password_sent_separately' => true,
            'password_note' => 'Password has been shared separately for security reasons. Please change your password after first login.',
            'delivered_pages' => ['Home', 'About', 'Services', 'Gallery', 'Blog', 'Contact', 'Privacy Policy', 'Terms & Conditions'],
            'client_responsibilities' => $service->prepareDefaultClientResponsibilities(),
            'security_notes' => $service->prepareDefaultSecurityNotes(),
        ]);

        if ($request->integer('client_project_id') > 0 && Schema::hasTable('client_projects')) {
            $project = ClientProject::query()->find($request->integer('client_project_id'));
            if ($project) {
                $note = $service->createFromProject($project);
            }
        } elseif ($request->integer('proposal_id') > 0 && Schema::hasTable('proposals')) {
            $proposal = Proposal::query()->find($request->integer('proposal_id'));
            if ($proposal) {
                $note = $service->createFromProposal($proposal);
            }
        } elseif ($request->integer('client_requirement_id') > 0 && Schema::hasTable('client_requirements')) {
            $requirement = ClientRequirement::query()->find($request->integer('client_requirement_id'));
            if ($requirement) {
                $note = $service->createFromRequirement($requirement);
            }
        } elseif ($request->integer('service_package_id') > 0 && Schema::hasTable('service_packages')) {
            $package = ServicePackage::query()->find($request->integer('service_package_id'));
            if ($package) {
                $note = $service->createFromServicePackage($package);
            }
        }

        return view('admin.client-handover-notes.create', $this->formData($note));
    }

    public function store(ClientHandoverNoteRequest $request, ClientHandoverNoteService $service): RedirectResponse
    {
        $note = $service->createHandoverNote($request->validated());

        return to_route('admin.client-handover-notes.show', $note)
            ->with('success', 'Client handover note created successfully.');
    }

    public function show(ClientHandoverNote $clientHandoverNote): View
    {
        $clientHandoverNote->load($this->relationships());

        return view('admin.client-handover-notes.show', [
            'note' => $clientHandoverNote,
            'latestQaRun' => $this->latestQaRunFor($clientHandoverNote),
        ]);
    }

    public function edit(ClientHandoverNote $clientHandoverNote): View
    {
        return view('admin.client-handover-notes.edit', $this->formData($clientHandoverNote));
    }

    public function update(
        ClientHandoverNoteRequest $request,
        ClientHandoverNote $clientHandoverNote,
        ClientHandoverNoteService $service,
    ): RedirectResponse {
        $note = $service->updateHandoverNote($clientHandoverNote, $request->validated());

        return to_route('admin.client-handover-notes.show', $note)
            ->with('success', 'Client handover note updated successfully.');
    }

    public function destroy(ClientHandoverNote $clientHandoverNote, ActivityLogger $logger): RedirectResponse
    {
        $handoverNo = $clientHandoverNote->handover_no;
        $oldValues = $clientHandoverNote->getAttributes();
        $clientHandoverNote->delete();
        $logger->log('delete', 'client_handover_notes', 'Deleted handover note '.$handoverNo.'.', $clientHandoverNote, $oldValues, null);

        return to_route('admin.client-handover-notes.index')
            ->with('success', 'Client handover note deleted successfully.');
    }

    public function print(ClientHandoverNote $clientHandoverNote, ActivityLogger $logger): View
    {
        $clientHandoverNote->load($this->relationships());
        $logger->log('print', 'client_handover_notes', 'Opened print view for '.$clientHandoverNote->handover_no.'.', $clientHandoverNote);

        return view('admin.client-handover-notes.print', [
            'note' => $clientHandoverNote,
            'websiteSettings' => $this->websiteSettingsFor($clientHandoverNote),
            'latestQaRun' => $this->latestQaRunFor($clientHandoverNote),
            'publicView' => false,
        ]);
    }

    public function duplicate(ClientHandoverNote $clientHandoverNote, ClientHandoverNoteService $service): RedirectResponse
    {
        $copy = $service->duplicateHandoverNote($clientHandoverNote);

        return to_route('admin.client-handover-notes.edit', $copy)
            ->with('success', 'Client handover note duplicated successfully. Review the copy before delivery.');
    }

    public function markReady(ClientHandoverNote $clientHandoverNote, ClientHandoverNoteService $service): RedirectResponse
    {
        $service->markStatus($clientHandoverNote, 'ready');

        return back()->with('success', 'Client handover note marked as ready.');
    }

    public function markDelivered(ClientHandoverNote $clientHandoverNote, ClientHandoverNoteService $service): RedirectResponse
    {
        $service->markStatus($clientHandoverNote, 'delivered');

        return back()->with('success', 'Client handover note marked as delivered.');
    }

    public function markAccepted(ClientHandoverNote $clientHandoverNote, ClientHandoverNoteService $service): RedirectResponse
    {
        $service->markStatus($clientHandoverNote, 'accepted');

        return back()->with('success', 'Client handover note marked as accepted.');
    }

    public function togglePublic(ClientHandoverNote $clientHandoverNote, ClientHandoverNoteService $service, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $clientHandoverNote->getAttributes();
        if ($clientHandoverNote->is_public_enabled) {
            $clientHandoverNote->update([
                'is_public_enabled' => false,
                'public_token' => null,
                'updated_by' => auth()->id(),
            ]);
            $logger->log('public_link_disabled', 'client_handover_notes', 'Disabled public link for '.$clientHandoverNote->handover_no.'.', $clientHandoverNote, $oldValues, $clientHandoverNote->fresh()->getAttributes());

            return back()->with('success', 'Public handover link disabled.');
        }

        $clientHandoverNote->update([
            'is_public_enabled' => true,
            'public_token' => $clientHandoverNote->public_token ?: $service->generatePublicToken(),
            'updated_by' => auth()->id(),
        ]);
        $logger->log('public_link_enabled', 'client_handover_notes', 'Enabled public link for '.$clientHandoverNote->handover_no.'.', $clientHandoverNote, $oldValues, $clientHandoverNote->fresh()->getAttributes());

        return back()->with('success', 'Public handover link enabled.');
    }

    public function regenerateToken(ClientHandoverNote $clientHandoverNote, ClientHandoverNoteService $service, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $clientHandoverNote->getAttributes();
        $clientHandoverNote->update([
            'is_public_enabled' => true,
            'public_token' => $service->generatePublicToken(),
            'updated_by' => auth()->id(),
        ]);
        $logger->log('public_link_regenerated', 'client_handover_notes', 'Regenerated public link for '.$clientHandoverNote->handover_no.'.', $clientHandoverNote, $oldValues, $clientHandoverNote->fresh()->getAttributes());

        return back()->with('success', 'Public handover link regenerated.');
    }

    public function publicShow(string $handoverNo, string $token): View
    {
        $note = ClientHandoverNote::withoutTenant()
            ->with($this->relationships(public: true))
            ->publiclyEnabled()
            ->where('handover_no', $handoverNo)
            ->where('public_token', $token)
            ->firstOrFail();

        return view('admin.client-handover-notes.print', [
            'note' => $note,
            'websiteSettings' => $this->websiteSettingsFor($note),
            'latestQaRun' => $this->latestQaRunFor($note),
            'publicView' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search')),
            'status' => in_array($request->query('status'), ClientHandoverNote::STATUSES, true) ? $request->query('status') : '',
            'projectType' => trim((string) $request->query('project_type')),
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
                $query->where('handover_no', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('client_business_name', 'like', "%{$search}%")
                    ->orWhere('client_phone', 'like', "%{$search}%")
                    ->orWhere('client_email', 'like', "%{$search}%")
                    ->orWhere('project_title', 'like', "%{$search}%")
                    ->orWhere('website_url', 'like', "%{$search}%");
            }))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['projectType'] !== '', fn (Builder $query) => $query->where('project_type', $filters['projectType']))
            ->when($filters['dateFrom'] !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['dateFrom']))
            ->when($filters['dateTo'] !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['dateTo']));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(ClientHandoverNote $note): array
    {
        return [
            'note' => $note,
            'projects' => Schema::hasTable('client_projects')
                ? ClientProject::query()->latest()->limit(200)->get(['id', 'project_no', 'project_title', 'client_name', 'client_business_name', 'status'])
                : collect(),
            'proposals' => Schema::hasTable('proposals')
                ? Proposal::query()->latest()->limit(200)->get(['id', 'proposal_no', 'title', 'client_name', 'client_business_name'])
                : collect(),
            'requirements' => Schema::hasTable('client_requirements')
                ? ClientRequirement::query()->latest()->limit(200)->get(['id', 'requirement_no', 'client_name', 'client_business_name'])
                : collect(),
            'servicePackages' => Schema::hasTable('service_packages')
                ? ServicePackage::query()->orderBy('name')->get(['id', 'name', 'type', 'price_label', 'support_period'])
                : collect(),
            'tenants' => Schema::hasTable('tenants')
                ? Tenant::query()->orderBy('name')->get(['id', 'name', 'client_email', 'client_phone'])
                : collect(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function relationships(bool $public = false): array
    {
        $relations = [
            'clientProject:id,project_no,project_title,status,current_stage',
            'proposal:id,proposal_no,title,total_amount,status',
            'clientRequirement:id,requirement_no,client_name,status',
            'servicePackage:id,name,price_label',
            'tenant:id,name,client_email,client_phone',
        ];

        if (! $public) {
            $relations[] = 'creator:id,name';
            $relations[] = 'updater:id,name';
        }

        return $relations;
    }

    private function latestQaRunFor(ClientHandoverNote $note): ?QaChecklistRun
    {
        if (! auth()->user()?->isSuperAdmin() || ! $note->client_project_id || ! Schema::hasTable('qa_checklist_runs')) {
            return null;
        }

        return QaChecklistRun::query()
            ->where('client_project_id', $note->client_project_id)
            ->latest()
            ->first();
    }

    private function websiteSettingsFor(ClientHandoverNote $note): WebsiteSetting
    {
        $query = WebsiteSetting::withoutTenant();
        if ($note->tenant_id) {
            $tenantSettings = (clone $query)->where('tenant_id', $note->tenant_id)->first();
            if ($tenantSettings) {
                return $tenantSettings;
            }
        }

        return $query->oldest('id')->first() ?? new WebsiteSetting([
            'site_name' => config('app.name', 'CMS Website'),
        ]);
    }
}
