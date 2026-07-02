<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantCloneRequest;
use App\Models\Tenant;
use App\Models\TenantCloneLog;
use App\Models\TenantTemplate;
use App\Services\TenantCloneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantClonerController extends Controller
{
    public function create(TenantCloneService $cloner): View
    {
        return view('admin.tenant-cloner.create', $this->formData($cloner));
    }

    public function preview(TenantCloneRequest $request, TenantCloneService $cloner): View
    {
        $validated = $request->validated();
        $preview = $cloner->previewClone(
            (int) $validated['tenant_template_id'],
            (int) $validated['target_tenant_id'],
            $validated['modules'],
            $validated['clone_mode'],
            $validated['media_mode'],
        );

        return view('admin.tenant-cloner.preview', [
            ...$this->formData($cloner),
            'preview' => $preview,
            'selectedModules' => $validated['modules'],
            'cloneMode' => $validated['clone_mode'],
            'mediaMode' => $validated['media_mode'],
            'tenantTemplateId' => (int) $validated['tenant_template_id'],
            'targetTenantId' => (int) $validated['target_tenant_id'],
        ]);
    }

    public function clone(TenantCloneRequest $request, TenantCloneService $cloner): RedirectResponse
    {
        if (! $request->boolean('confirm')) {
            return to_route('admin.tenant-cloner.create')
                ->with('error', 'Preview and confirm the clone before running it.');
        }

        $validated = $request->validated();
        $log = $cloner->cloneTemplateToTenant(
            (int) $validated['tenant_template_id'],
            (int) $validated['target_tenant_id'],
            $validated['modules'],
            $validated['clone_mode'],
            $validated['media_mode'],
        );

        $flashKey = $log->status === TenantCloneLog::STATUS_COMPLETED ? 'success' : 'error';

        return to_route('admin.tenant-cloner.logs.show', $log)
            ->with($flashKey, $log->message);
    }

    public function logs(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $status = in_array($request->query('status'), TenantCloneLog::STATUSES, true) ? $request->query('status') : '';

        $logs = TenantCloneLog::query()
            ->with(['tenantTemplate', 'sourceTenant', 'targetTenant', 'creator'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('id', $search)
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhereHas('tenantTemplate', fn ($templateQuery) => $templateQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('slug', 'like', "%{$search}%"))
                        ->orWhereHas('sourceTenant', fn ($tenantQuery) => $tenantQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('slug', 'like', "%{$search}%"))
                        ->orWhereHas('targetTenant', fn ($tenantQuery) => $tenantQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('slug', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.tenant-cloner.logs', compact('logs', 'search', 'status'));
    }

    public function showLog(TenantCloneLog $tenantCloneLog): View
    {
        $tenantCloneLog->load(['tenantTemplate', 'sourceTenant', 'targetTenant', 'creator']);

        return view('admin.tenant-cloner.show-log', compact('tenantCloneLog'));
    }

    /** @return array<string, mixed> */
    private function formData(TenantCloneService $cloner): array
    {
        return [
            'templates' => TenantTemplate::query()
                ->with('sourceTenant')
                ->active()
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'tenants' => Tenant::query()->orderByDesc('is_demo')->orderBy('name')->get(),
            'cloneableModules' => $cloner->getCloneableModules(),
        ];
    }
}
