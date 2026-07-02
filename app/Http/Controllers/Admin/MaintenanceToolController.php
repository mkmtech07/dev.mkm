<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceLog;
use App\Services\InstallerService;
use App\Services\MaintenanceToolService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaintenanceToolController extends Controller
{
    public function index(MaintenanceToolService $tools, InstallerService $installer): View
    {
        return view('admin.maintenance-tools.index', [
            'cacheStatus' => $tools->getCacheStatus(),
            'storageStatus' => $tools->getStorageStatus(),
            'performanceInfo' => $tools->getBasicPerformanceInfo(),
            'allowedCommands' => $tools->allowedCommands(),
            'blockedCommandExamples' => $tools->blockedCommandExamples(),
            'latestLog' => $tools->latestLog(),
            'installed' => $installer->hasAdminUser(),
            'installerLocked' => $installer->isLocked(),
        ]);
    }

    public function clearCache(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->clearApplicationCache());
    }

    public function clearConfig(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->clearConfigCache());
    }

    public function clearRoute(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->clearRouteCache());
    }

    public function clearView(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->clearViewCache());
    }

    public function optimizeClear(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->optimizeClear());
    }

    public function clearCompiled(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->clearCompiled());
    }

    public function checkStorage(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->checkStorageLink());
    }

    public function createStorageLink(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->createStorageLink());
    }

    public function rebuildConfigCache(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->rebuildConfigCache());
    }

    public function rebuildRouteCache(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->rebuildRouteCache());
    }

    public function rebuildViewCache(MaintenanceToolService $tools): RedirectResponse
    {
        return $this->respond($tools->rebuildViewCache());
    }

    public function logs(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $status = in_array($status, MaintenanceLog::STATUSES, true) ? $status : '';

        $logs = MaintenanceLog::query()
            ->with('executor:id,name,email')
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('action', 'like', "%{$search}%")
                        ->orWhere('command', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhere('status', 'like', "%{$search}%")
                        ->orWhereHas('executor', fn (Builder $query) => $query
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latestFirst()
            ->paginate(15)
            ->withQueryString();

        return view('admin.maintenance-tools.logs', [
            'logs' => $logs,
            'search' => $search,
            'status' => $status,
        ]);
    }

    /**
     * @param array<string, mixed> $result
     */
    private function respond(array $result): RedirectResponse
    {
        $flash = ($result['ok'] ?? false) ? 'success' : 'error';
        $message = (string) ($result['message'] ?? 'Maintenance action completed.');
        $response = back()->with($flash, $message);

        if (! empty($result['output'])) {
            $response->with('maintenance_output', $result['output']);
        }

        return $response;
    }
}
