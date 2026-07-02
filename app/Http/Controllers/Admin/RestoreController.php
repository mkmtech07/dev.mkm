<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RestoreRequest;
use App\Models\RestoreLog;
use App\Models\Tenant;
use App\Services\ActivityLogger;
use App\Services\ContentRestoreService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class RestoreController extends Controller
{
    public function index(ContentRestoreService $restoreService): View
    {
        $recentLogs = RestoreLog::query()
            ->with(['targetTenant:id,name,slug,deleted_at', 'creator:id,name'])
            ->latest()
            ->limit(8)
            ->get();

        $summary = [
            'total' => RestoreLog::query()->count(),
            'pending' => RestoreLog::query()->where('status', RestoreLog::STATUS_PENDING)->count(),
            'completed' => RestoreLog::query()->where('status', RestoreLog::STATUS_COMPLETED)->count(),
            'failed' => RestoreLog::query()->where('status', RestoreLog::STATUS_FAILED)->count(),
        ];

        return view('admin.restore.index', [
            'recentLogs' => $recentLogs,
            'summary' => $summary,
            'modules' => $restoreService->getImportableModules(),
            'tenantEnabled' => Schema::hasTable('tenants'),
        ]);
    }

    public function create(ContentRestoreService $restoreService): View
    {
        return view('admin.restore.create', [
            'modules' => $restoreService->getImportableModules(),
            'tenants' => $this->tenants(),
            'tenantEnabled' => Schema::hasTable('tenants'),
            'zipAvailable' => class_exists(\ZipArchive::class),
        ]);
    }

    public function preview(
        RestoreRequest $request,
        ContentRestoreService $restoreService,
        ActivityLogger $activityLogger,
    ): View|RedirectResponse {
        $validated = $request->validated();
        $modules = $restoreService->normalizeModules($validated['modules']);

        if ($modules === []) {
            return back()->withInput()->with('error', 'Select at least one importable module.');
        }

        $file = $request->file('import_file');
        if (! $file) {
            return back()->withInput()->with('error', 'Upload a JSON or ZIP import file.');
        }

        $targetTenantId = $restoreService->targetTenantId($validated['target_tenant_id'] ?? null);
        $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $filePath = $this->storeImportFile($file);

        $log = $restoreService->createRestoreLog([
            'file_name' => $originalName,
            'file_path' => $filePath,
            'mode' => $validated['mode'],
            'status' => RestoreLog::STATUS_PROCESSING,
            'target_tenant_id' => $targetTenantId,
            'selected_modules' => $modules,
            'message' => 'Preview generation is in progress.',
            'started_at' => now(),
            'created_by' => $request->user()?->id,
        ]);

        try {
            $absolutePath = Storage::disk(ContentRestoreService::DISK)->path($filePath);
            $data = $restoreService->parseImportFile($absolutePath);
            $preview = $restoreService->previewRestore($data, $modules, $targetTenantId);
            $status = $validated['mode'] === RestoreLog::MODE_PREVIEW
                ? RestoreLog::STATUS_COMPLETED
                : RestoreLog::STATUS_PENDING;

            $restoreService->updateRestoreLog($log, [
                'status' => $status,
                'skipped_modules' => $preview['skipped_modules'],
                'message' => $validated['mode'] === RestoreLog::MODE_PREVIEW
                    ? 'Preview completed. No database changes were made.'
                    : 'Preview generated. Waiting for restore confirmation.',
                'completed_at' => $validated['mode'] === RestoreLog::MODE_PREVIEW ? now() : null,
            ]);

            $activityLogger->log(
                'restore_preview',
                'restore',
                'Generated safe content restore preview.',
                $log->fresh(),
                null,
                ['modules' => $modules, 'mode' => $validated['mode'], 'target_tenant_id' => $targetTenantId],
            );

            return view('admin.restore.preview', [
                'log' => $log->fresh(['targetTenant', 'creator']),
                'preview' => $preview,
                'modules' => $restoreService->moduleLabels($modules),
                'selectedModules' => $modules,
                'mode' => $validated['mode'],
                'targetTenantId' => $targetTenantId,
                'targetTenant' => $targetTenantId ? Tenant::withTrashed()->find($targetTenantId) : null,
            ]);
        } catch (Throwable $exception) {
            $message = $this->safeFailureMessage($exception);
            $restoreService->updateRestoreLog($log, [
                'status' => RestoreLog::STATUS_FAILED,
                'message' => $message,
                'completed_at' => now(),
            ]);

            return to_route('admin.restore.create')
                ->withInput($request->except('import_file'))
                ->with('error', $message);
        }
    }

    public function process(RestoreRequest $request, ContentRestoreService $restoreService): RedirectResponse
    {
        $validated = $request->validated();
        $log = RestoreLog::query()->findOrFail($validated['restore_log_id']);

        if (! $this->validStoredImport($log)) {
            return to_route('admin.restore.logs.show', $log)
                ->with('error', 'The import file is no longer available in private storage.');
        }

        try {
            $absolutePath = Storage::disk(ContentRestoreService::DISK)->path($log->file_path);
            $data = $restoreService->parseImportFile($absolutePath);
        } catch (Throwable $exception) {
            $message = $this->safeFailureMessage($exception);
            $restoreService->updateRestoreLog($log, [
                'status' => RestoreLog::STATUS_FAILED,
                'message' => $message,
                'completed_at' => now(),
            ]);

            return to_route('admin.restore.logs.show', $log)->with('error', $message);
        }

        $restoredLog = $restoreService->restoreContent(
            $data,
            $validated['modules'],
            $validated['target_tenant_id'] ?? $log->target_tenant_id,
            $validated['mode'],
            $log,
        );

        $flashKey = $restoredLog->status === RestoreLog::STATUS_COMPLETED ? 'success' : 'error';
        $message = $restoredLog->status === RestoreLog::STATUS_COMPLETED
            ? 'Content import completed successfully.'
            : ($restoredLog->message ?: 'Content import failed.');

        return to_route('admin.restore.logs.show', $restoredLog)->with($flashKey, $message);
    }

    public function logs(Request $request): View
    {
        $filters = $this->filters($request);
        $logs = $this->applyFilters(
            RestoreLog::query()->with(['targetTenant:id,name,slug,deleted_at', 'creator:id,name']),
            $filters,
        )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.restore.logs', [
            'logs' => $logs,
            'tenants' => $this->tenants(includeDeleted: true),
            ...$filters,
        ]);
    }

    public function showLog(RestoreLog $restoreLog): View
    {
        $restoreLog->load(['targetTenant', 'creator']);

        return view('admin.restore.show-log', compact('restoreLog'));
    }

    private function storeImportFile(\Illuminate\Http\UploadedFile $file): string
    {
        Storage::disk(ContentRestoreService::DISK)->makeDirectory(ContentRestoreService::DIRECTORY);

        $extension = strtolower($file->getClientOriginalExtension());
        $baseName = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'import';
        $baseName = substr($baseName, 0, 80);
        $fileName = (string) Str::uuid().'-'.$baseName.'.'.$extension;
        $path = $file->storeAs(ContentRestoreService::DIRECTORY, $fileName, ContentRestoreService::DISK);

        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('The import file could not be stored in private storage.');
        }

        return $path;
    }

    private function validStoredImport(RestoreLog $log): bool
    {
        $path = str_replace('\\', '/', (string) $log->file_path);

        return $path !== ''
            && str_starts_with($path, ContentRestoreService::DIRECTORY.'/')
            && ! str_contains($path, '..')
            && Storage::disk(ContentRestoreService::DISK)->exists($path);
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
    private function filters(Request $request): array
    {
        $tenantId = $request->query('tenant_id');

        return [
            'search' => trim((string) $request->query('search')),
            'status' => in_array($request->query('status'), RestoreLog::STATUSES, true) ? $request->query('status') : '',
            'restoreType' => in_array($request->query('restore_type'), RestoreLog::TYPES, true) ? $request->query('restore_type') : '',
            'tenantId' => is_numeric($tenantId) ? (int) $tenantId : null,
        ];
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filters) {
                $search = $filters['search'];
                $query->where('file_name', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('restore_type', 'like', "%{$search}%")
                    ->orWhere('mode', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%");
            }))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['restoreType'] !== '', fn (Builder $query) => $query->where('restore_type', $filters['restoreType']))
            ->when($filters['tenantId'], fn (Builder $query) => $query->where('target_tenant_id', $filters['tenantId']));
    }

    private function safeFailureMessage(Throwable $exception): string
    {
        $message = $exception->getMessage();
        $safePrefixes = [
            'The import file could not be read.',
            'Only JSON and ZIP import files are supported.',
            'The import file is empty',
            'ZIP support is unavailable.',
            'The ZIP import file could not be opened.',
            'The ZIP file does not contain',
            'The import JSON could not be parsed.',
            'The import JSON must contain an object.',
            'Select at least one importable module.',
        ];

        foreach ($safePrefixes as $prefix) {
            if (str_starts_with($message, $prefix)) {
                return Str::limit($message, 500, '');
            }
        }

        return 'The import could not be processed safely. Review the file structure and selected modules.';
    }
}
