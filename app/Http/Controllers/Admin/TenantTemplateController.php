<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantTemplateRequest;
use App\Models\Tenant;
use App\Models\TenantTemplate;
use App\Services\ActivityLogger;
use App\Services\TenantCloneService;
use App\Support\PublicImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TenantTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $category = trim((string) $request->query('category'));
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '';

        $templates = TenantTemplate::query()
            ->with('sourceTenant')
            ->withCount('cloneLogs')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('sourceTenant', fn ($tenantQuery) => $tenantQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('slug', 'like', "%{$search}%"));
                });
            })
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($status !== '', fn ($query) => $query->where('status', $status === 'active'))
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $categories = TenantTemplate::query()
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('admin.tenant-templates.index', compact('templates', 'categories', 'search', 'category', 'status'));
    }

    public function create(): View
    {
        return view('admin.tenant-templates.create', $this->formData(new TenantTemplate([
            'status' => true,
            'is_default' => false,
            'sort_order' => 0,
        ])));
    }

    public function store(TenantTemplateRequest $request, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->safe()->except('thumbnail');
        $data['created_by'] = Auth::id();

        if ($request->hasFile('thumbnail')) {
            $data['thumbnail'] = PublicImage::store($request->file('thumbnail'), 'tenant-templates');
        }

        $template = TenantTemplate::query()->create($data);
        $this->syncDefaultFlag($template);

        $logger->created('tenant_templates', $template, "Created tenant template {$template->name}.");

        return to_route('admin.tenant-templates.show', $template)
            ->with('success', 'Tenant template created successfully.');
    }

    public function show(TenantTemplate $tenantTemplate, TenantCloneService $cloner): View
    {
        $tenantTemplate->load(['sourceTenant', 'creator']);
        $modules = array_keys($cloner->getCloneableModules());
        $counts = $tenantTemplate->source_tenant_id
            ? $cloner->tenantModuleCounts($tenantTemplate->source_tenant_id, $modules)
            : [];

        $recentLogs = $tenantTemplate->cloneLogs()
            ->with(['targetTenant', 'sourceTenant'])
            ->latest()
            ->limit(8)
            ->get();

        return view('admin.tenant-templates.show', compact('tenantTemplate', 'counts', 'recentLogs'));
    }

    public function edit(TenantTemplate $tenantTemplate): View
    {
        return view('admin.tenant-templates.edit', $this->formData($tenantTemplate));
    }

    public function update(TenantTemplateRequest $request, TenantTemplate $tenantTemplate, ActivityLogger $logger): RedirectResponse
    {
        $oldValues = $tenantTemplate->toArray();
        $data = $request->safe()->except('thumbnail');

        if ($request->hasFile('thumbnail')) {
            $oldThumbnail = $tenantTemplate->thumbnail;
            $data['thumbnail'] = PublicImage::store($request->file('thumbnail'), 'tenant-templates');
        }

        $tenantTemplate->update($data);
        $this->syncDefaultFlag($tenantTemplate);

        if (isset($oldThumbnail)) {
            PublicImage::delete($oldThumbnail);
        }

        $logger->updated(
            'tenant_templates',
            $tenantTemplate,
            $oldValues,
            $tenantTemplate->fresh()->toArray(),
            "Updated tenant template {$tenantTemplate->name}.",
        );

        return to_route('admin.tenant-templates.show', $tenantTemplate)
            ->with('success', 'Tenant template updated successfully.');
    }

    public function destroy(TenantTemplate $tenantTemplate, ActivityLogger $logger): RedirectResponse
    {
        $tenantTemplate->delete();
        $logger->deleted('tenant_templates', $tenantTemplate, "Deleted tenant template {$tenantTemplate->name}.");

        return to_route('admin.tenant-templates.index')
            ->with('success', 'Tenant template moved to deleted records.');
    }

    /** @return array<string, mixed> */
    private function formData(TenantTemplate $tenantTemplate): array
    {
        return [
            'tenantTemplate' => $tenantTemplate,
            'tenants' => Tenant::query()->orderByDesc('is_demo')->orderBy('name')->get(),
            'categories' => TenantTemplate::query()
                ->whereNotNull('category')
                ->distinct()
                ->orderBy('category')
                ->pluck('category'),
        ];
    }

    private function syncDefaultFlag(TenantTemplate $template): void
    {
        if (! $template->is_default) {
            return;
        }

        TenantTemplate::query()
            ->whereKeyNot($template->id)
            ->update(['is_default' => false]);
    }
}
