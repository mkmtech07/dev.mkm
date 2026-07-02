<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DemoSetupRequest;
use App\Models\DemoSetupLog;
use App\Models\Tenant;
use App\Services\DemoContentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DemoSetupController extends Controller
{
    public function index(DemoContentService $demoContent): View
    {
        $summary = [
            'total' => DemoSetupLog::query()->count(),
            'completed' => DemoSetupLog::query()->where('status', DemoSetupLog::STATUS_COMPLETED)->count(),
            'failed' => DemoSetupLog::query()->where('status', DemoSetupLog::STATUS_FAILED)->count(),
            'processing' => DemoSetupLog::query()->where('status', DemoSetupLog::STATUS_PROCESSING)->count(),
        ];

        return view('admin.demo-setup.index', [
            'demoTypes' => $demoContent->getDemoTypes(),
            'modules' => $demoContent->getSeedableModules(),
            'summary' => $summary,
            'recentLogs' => DemoSetupLog::query()
                ->with(['targetTenant:id,name,slug,deleted_at', 'creator:id,name'])
                ->latest()
                ->limit(8)
                ->get(),
            'tenantEnabled' => Schema::hasTable('tenants'),
        ]);
    }

    public function create(DemoContentService $demoContent): View
    {
        return view('admin.demo-setup.create', [
            'demoTypes' => $demoContent->getDemoTypes(),
            'modules' => $demoContent->getSeedableModules(),
            'tenants' => $this->tenants(),
            'tenantEnabled' => Schema::hasTable('tenants'),
        ]);
    }

    public function store(DemoSetupRequest $request, DemoContentService $demoContent): RedirectResponse
    {
        if (! $request->boolean('confirm')) {
            return back()
                ->withInput()
                ->with('error', 'Confirm the demo setup before running it.');
        }

        $validated = $request->validated();
        $log = $demoContent->setupDemo(
            $validated['demo_type'],
            $validated['target_tenant_id'] ?? null,
            $validated['mode'],
            $validated['modules'],
        );

        $flashKey = $log->status === DemoSetupLog::STATUS_COMPLETED ? 'success' : 'error';
        $message = $log->status === DemoSetupLog::STATUS_COMPLETED
            ? 'Demo setup completed successfully.'
            : ($log->message ?: 'Demo setup failed.');

        return to_route('admin.demo-setup.logs.show', $log)->with($flashKey, $message);
    }

    public function logs(Request $request, DemoContentService $demoContent): View
    {
        $filters = $this->filters($request, $demoContent);

        $logs = DemoSetupLog::query()
            ->with(['targetTenant:id,name,slug,deleted_at', 'creator:id,name'])
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where('id', $search)
                    ->orWhere('demo_type', 'like', "%{$search}%")
                    ->orWhere('mode', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            }))
            ->when($filters['demoType'] !== '', fn (Builder $query) => $query->where('demo_type', $filters['demoType']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['tenantId'], fn (Builder $query) => $query->where('target_tenant_id', $filters['tenantId']))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.demo-setup.logs', [
            'logs' => $logs,
            'demoTypes' => $demoContent->getDemoTypes(),
            'tenants' => $this->tenants(includeDeleted: true),
            ...$filters,
        ]);
    }

    public function showLog(DemoSetupLog $demoSetupLog): View
    {
        $demoSetupLog->load(['targetTenant', 'creator']);

        return view('admin.demo-setup.show-log', compact('demoSetupLog'));
    }

    /** @return \Illuminate\Support\Collection<int, Tenant> */
    private function tenants(bool $includeDeleted = false): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('tenants')) {
            return collect();
        }

        return Tenant::query()
            ->when($includeDeleted, fn (Builder $query) => $query->withTrashed())
            ->orderByDesc('is_demo')
            ->orderBy('name')
            ->get();
    }

    /** @return array<string, mixed> */
    private function filters(Request $request, DemoContentService $demoContent): array
    {
        $tenantId = $request->query('tenant_id');
        $demoType = (string) $request->query('demo_type');
        $status = (string) $request->query('status');

        return [
            'search' => trim((string) $request->query('search')),
            'demoType' => array_key_exists($demoType, $demoContent->getDemoTypes()) ? $demoType : '',
            'status' => in_array($status, DemoSetupLog::STATUSES, true) ? $status : '',
            'tenantId' => is_numeric($tenantId) ? (int) $tenantId : null,
        ];
    }
}
