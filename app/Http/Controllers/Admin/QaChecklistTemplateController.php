<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\QaChecklistTemplateRequest;
use App\Models\QaChecklistTemplate;
use App\Models\QaChecklistTemplateItem;
use App\Services\ActivityLogger;
use App\Services\QaChecklistService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QaChecklistTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '';
        $projectType = trim((string) $request->query('project_type'));

        $templates = QaChecklistTemplate::query()
            ->withCount('items')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('project_type', 'like', "%{$search}%");
            }))
            ->when($status === 'active', fn (Builder $query) => $query->where('status', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('status', false))
            ->when($projectType !== '', fn (Builder $query) => $query->where('project_type', $projectType))
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return view('admin.qa-checklist-templates.index', [
            'templates' => $templates,
            'projectTypes' => $this->projectTypes(),
            'search' => $search,
            'status' => $status,
            'projectType' => $projectType,
        ]);
    }

    public function create(QaChecklistService $service): View
    {
        return view('admin.qa-checklist-templates.create', [
            'template' => new QaChecklistTemplate(['status' => true, 'sort_order' => 0]),
            'items' => $service->getDefaultTemplateItems(),
            'projectTypes' => $this->projectTypes(),
        ]);
    }

    public function store(QaChecklistTemplateRequest $request, QaChecklistService $service): RedirectResponse
    {
        $template = $service->createTemplate($request->validated());

        return to_route('admin.qa-checklist-templates.show', $template)
            ->with('success', 'QA checklist template created successfully.');
    }

    public function show(QaChecklistTemplate $qaChecklistTemplate): View
    {
        $qaChecklistTemplate->load(['items', 'creator:id,name', 'updater:id,name'])
            ->loadCount('runs');

        return view('admin.qa-checklist-templates.show', [
            'template' => $qaChecklistTemplate,
            'groupedItems' => $qaChecklistTemplate->items->groupBy(fn (QaChecklistTemplateItem $item) => $item->category ?: 'General'),
        ]);
    }

    public function edit(QaChecklistTemplate $qaChecklistTemplate): View
    {
        $qaChecklistTemplate->load('items');

        return view('admin.qa-checklist-templates.edit', [
            'template' => $qaChecklistTemplate,
            'items' => $qaChecklistTemplate->items->map(fn (QaChecklistTemplateItem $item) => $item->only([
                'category',
                'title',
                'description',
                'priority',
                'is_required',
                'sort_order',
            ]))->values()->all(),
            'projectTypes' => $this->projectTypes(),
        ]);
    }

    public function update(
        QaChecklistTemplateRequest $request,
        QaChecklistTemplate $qaChecklistTemplate,
        QaChecklistService $service,
    ): RedirectResponse {
        $template = $service->updateTemplate($qaChecklistTemplate, $request->validated());

        return to_route('admin.qa-checklist-templates.show', $template)
            ->with('success', 'QA checklist template updated successfully.');
    }

    public function destroy(QaChecklistTemplate $qaChecklistTemplate, ActivityLogger $logger): RedirectResponse
    {
        $qaChecklistTemplate->delete();
        $logger->deleted('qa_templates', $qaChecklistTemplate, 'Deleted QA checklist template '.$qaChecklistTemplate->name.'.');

        return to_route('admin.qa-checklist-templates.index')
            ->with('success', 'QA checklist template deleted successfully.');
    }

    public function duplicate(QaChecklistTemplate $qaChecklistTemplate, QaChecklistService $service): RedirectResponse
    {
        $copy = $service->duplicateTemplate($qaChecklistTemplate);

        return to_route('admin.qa-checklist-templates.edit', $copy)
            ->with('success', 'QA checklist template duplicated successfully.');
    }

    public function toggleStatus(QaChecklistTemplate $qaChecklistTemplate, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $qaChecklistTemplate->getAttributes();
        $qaChecklistTemplate->update([
            'status' => ! $qaChecklistTemplate->status,
            'updated_by' => auth()->id(),
        ]);
        $logger->statusChanged('qa_templates', $qaChecklistTemplate, $oldValues, $qaChecklistTemplate->fresh()->getAttributes(), 'Toggled QA checklist template status.');

        return back()->with('success', 'QA checklist template status updated successfully.');
    }

    /**
     * @return array<int, string>
     */
    private function projectTypes(): array
    {
        return QaChecklistTemplate::query()
            ->whereNotNull('project_type')
            ->distinct()
            ->orderBy('project_type')
            ->pluck('project_type')
            ->filter()
            ->values()
            ->all();
    }
}
