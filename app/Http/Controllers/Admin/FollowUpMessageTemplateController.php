<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\FollowUpMessageTemplateRequest;
use App\Models\FollowUpMessageTemplate;
use App\Models\Lead;
use App\Models\Proposal;
use App\Services\ActivityLogger;
use App\Services\FollowUpMessageTemplateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FollowUpMessageTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $templates = $this->applyFilters(FollowUpMessageTemplate::query(), $filters)
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return view('admin.follow-up-templates.index', [
            'templates' => $templates,
            ...$filters,
        ]);
    }

    public function create(FollowUpMessageTemplateService $service): View
    {
        return view('admin.follow-up-templates.create', [
            'template' => new FollowUpMessageTemplate([
                'type' => 'custom',
                'status' => true,
                'sort_order' => 0,
            ]),
            'variables' => $service->availableVariables(),
        ]);
    }

    public function store(FollowUpMessageTemplateRequest $request, FollowUpMessageTemplateService $service): RedirectResponse
    {
        $template = $service->createTemplate($request->validated());

        return to_route('admin.follow-up-templates.show', $template)
            ->with('success', 'Follow-up template created successfully.');
    }

    public function show(FollowUpMessageTemplate $followUpTemplate): View
    {
        $followUpTemplate->load(['creator:id,name', 'updater:id,name']);

        return view('admin.follow-up-templates.show', ['template' => $followUpTemplate]);
    }

    public function edit(FollowUpMessageTemplate $followUpTemplate, FollowUpMessageTemplateService $service): View
    {
        return view('admin.follow-up-templates.edit', [
            'template' => $followUpTemplate,
            'variables' => $service->availableVariables(),
        ]);
    }

    public function update(
        FollowUpMessageTemplateRequest $request,
        FollowUpMessageTemplate $followUpTemplate,
        FollowUpMessageTemplateService $service,
    ): RedirectResponse {
        $template = $service->updateTemplate($followUpTemplate, $request->validated());

        return to_route('admin.follow-up-templates.show', $template)
            ->with('success', 'Follow-up template updated successfully.');
    }

    public function destroy(FollowUpMessageTemplate $followUpTemplate): RedirectResponse
    {
        $followUpTemplate->delete();

        return to_route('admin.follow-up-templates.index')
            ->with('success', 'Follow-up template deleted successfully.');
    }

    public function duplicate(FollowUpMessageTemplate $followUpTemplate, FollowUpMessageTemplateService $service): RedirectResponse
    {
        $copy = $service->duplicateTemplate($followUpTemplate);

        return to_route('admin.follow-up-templates.edit', $copy)
            ->with('success', 'Follow-up template duplicated successfully. Review the copy before activating it.');
    }

    public function toggleStatus(FollowUpMessageTemplate $followUpTemplate, FollowUpMessageTemplateService $service): RedirectResponse
    {
        $template = $service->toggleStatus($followUpTemplate);

        return back()->with('success', 'Follow-up template marked '.($template->status ? 'active' : 'inactive').'.');
    }

    public function preview(
        FollowUpMessageTemplate $followUpTemplate,
        FollowUpMessageTemplateService $service,
        ActivityLogger $logger,
    ): View {
        $sampleData = $service->sampleData();
        $renderedSubject = $service->renderTemplate((string) $followUpTemplate->subject, $sampleData);
        $renderedMessage = $service->renderTemplate($followUpTemplate->message, $sampleData);

        $logger->log(
            'preview',
            'follow_up_templates',
            'Previewed follow-up message template.',
            $followUpTemplate,
            null,
            ['slug' => $followUpTemplate->slug, 'type' => $followUpTemplate->type],
        );

        return view('admin.follow-up-templates.preview', [
            'template' => $followUpTemplate,
            'sampleData' => $sampleData,
            'renderedSubject' => $renderedSubject,
            'renderedMessage' => $renderedMessage,
            'whatsappUrl' => $service->generateWhatsAppLink($sampleData['client_phone'], $renderedMessage),
        ]);
    }

    public function render(Request $request, FollowUpMessageTemplateService $service): JsonResponse
    {
        $validated = $request->validate([
            'template_id' => [
                'required',
                'integer',
                Rule::exists('follow_up_message_templates', 'id')->where(fn ($query) => $query->where('status', true)->whereNull('deleted_at')),
            ],
            'client_phone' => ['nullable', 'string', 'max:30'],
            'context_type' => ['nullable', Rule::in(['lead', 'proposal', 'manual'])],
            'context_id' => ['nullable', 'integer'],
            'data' => ['nullable', 'array'],
            'data.*' => ['nullable', 'string', 'max:1000'],
        ]);

        $template = FollowUpMessageTemplate::query()->active()->findOrFail($validated['template_id']);
        $data = $this->contextData(
            contextType: $validated['context_type'] ?? 'manual',
            contextId: (int) ($validated['context_id'] ?? 0),
            service: $service,
            manualData: (array) ($validated['data'] ?? []),
        );

        $subject = $service->renderTemplate((string) $template->subject, $data);
        $message = $service->renderTemplate($template->message, $data);
        $phone = $validated['client_phone'] ?? data_get($data, 'client_phone');

        return response()->json([
            'subject' => $subject,
            'message' => $message,
            'whatsapp_url' => $service->generateWhatsAppLink($phone, $message),
            'phone' => $phone,
        ]);
    }

    public function useForLead(Lead $lead, Request $request, FollowUpMessageTemplateService $service): View
    {
        abort_unless(auth()->user()?->hasPermission('leads.view'), 403);

        $lead->load(['service:id,title', 'package:id,name,price_label,features,timeline']);
        $templates = $service->activeTemplates();
        $selectedTemplate = $this->selectedTemplate($templates, $request->integer('template_id'), 'first_contact');
        $data = $service->getTemplateDataFromLead($lead);

        return $this->useView($service, [
            'contextType' => 'lead',
            'contextId' => $lead->id,
            'contextTitle' => 'Lead follow-up: '.$lead->name,
            'contextSubtitle' => $lead->company_name ?: ($lead->subject ?: 'Lead #'.$lead->id),
            'backUrl' => route('admin.leads.show', $lead),
            'clientPhone' => $data['client_phone'],
            'templates' => $templates,
            'selectedTemplate' => $selectedTemplate,
            'data' => $data,
        ]);
    }

    public function useForProposal(Proposal $proposal, Request $request, FollowUpMessageTemplateService $service): View
    {
        abort_unless(auth()->user()?->hasPermission('proposals.view'), 403);

        $proposal->load(['items.package', 'lead.package', 'tenant']);
        $templates = $service->activeTemplates();
        $selectedTemplate = $this->selectedTemplate($templates, $request->integer('template_id'), 'proposal_followup');
        $data = $service->getTemplateDataFromProposal($proposal);

        return $this->useView($service, [
            'contextType' => 'proposal',
            'contextId' => $proposal->id,
            'contextTitle' => 'Proposal follow-up: '.($proposal->proposal_no ?: $proposal->title),
            'contextSubtitle' => $proposal->client_name.' - '.$proposal->title,
            'backUrl' => route('admin.proposals.show', $proposal),
            'clientPhone' => $data['client_phone'],
            'templates' => $templates,
            'selectedTemplate' => $selectedTemplate,
            'data' => $data,
        ]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $status = $request->query('status');

        return [
            'search' => trim((string) $request->query('search')),
            'type' => in_array($request->query('type'), FollowUpMessageTemplate::TYPES, true) ? $request->query('type') : '',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
        ];
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            }))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['status'] === 'active', fn (Builder $query) => $query->where('status', true))
            ->when($filters['status'] === 'inactive', fn (Builder $query) => $query->where('status', false));
    }

    /**
     * @param \Illuminate\Support\Collection<int, FollowUpMessageTemplate>|Collection<int, FollowUpMessageTemplate> $templates
     */
    private function selectedTemplate($templates, int $templateId, string $preferredType): ?FollowUpMessageTemplate
    {
        return $templates->firstWhere('id', $templateId)
            ?: $templates->firstWhere('type', $preferredType)
            ?: $templates->first();
    }

    /** @param array<string, mixed> $payload */
    private function useView(FollowUpMessageTemplateService $service, array $payload): View
    {
        $template = $payload['selectedTemplate'];
        $data = $payload['data'];
        $renderedSubject = $template ? $service->renderTemplate((string) $template->subject, $data) : '';
        $renderedMessage = $template ? $service->renderTemplate($template->message, $data) : '';

        return view('admin.follow-up-templates.use', [
            ...$payload,
            'variables' => $service->availableVariables(),
            'renderedSubject' => $renderedSubject,
            'renderedMessage' => $renderedMessage,
            'whatsappUrl' => $service->generateWhatsAppLink($payload['clientPhone'], $renderedMessage),
        ]);
    }

    /**
     * @param array<string, mixed> $manualData
     * @return array<string, string>
     */
    private function contextData(string $contextType, int $contextId, FollowUpMessageTemplateService $service, array $manualData = []): array
    {
        if ($contextType === 'lead') {
            abort_unless(auth()->user()?->hasPermission('leads.view'), 403);

            return $service->getTemplateDataFromLead(Lead::query()->findOrFail($contextId));
        }

        if ($contextType === 'proposal') {
            abort_unless(auth()->user()?->hasPermission('proposals.view'), 403);

            return $service->getTemplateDataFromProposal(Proposal::query()->findOrFail($contextId));
        }

        return [
            ...$service->sampleData(),
            ...collect($manualData)
                ->map(fn ($value) => is_scalar($value) ? (string) $value : '')
                ->all(),
        ];
    }
}
