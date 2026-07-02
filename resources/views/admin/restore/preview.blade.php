@extends('layouts.admin')

@section('title', 'Preview Import')
@section('page-title', 'Preview Import')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.restore.create') }}">&larr; New import</a>
            <h2 class="h5 mt-2 mb-1">Import preview</h2>
            <p class="text-secondary mb-0">{{ $log->file_name ?: 'Import file' }}</p>
        </div>
        @if(auth()->user()->hasPermission('restore.logs'))
            <a class="btn btn-outline-primary" href="{{ route('admin.restore.logs.show', $log) }}">View log</a>
        @endif
    </div>

    @foreach($preview['warnings'] as $warning)
        <div class="alert alert-warning">{{ $warning }}</div>
    @endforeach

    @if($mode === 'replace')
        <div class="alert alert-danger">
            Replace mode will remove existing target content for the selected safe modules before importing. Sensitive system and private customer data are still excluded.
        </div>
    @endif

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header">
                    <h3 class="h6 mb-0">Selected module counts</h3>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Module</th>
                                <th>Tables</th>
                                <th class="text-end">File records</th>
                                <th class="text-end">Target existing</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($preview['file_counts'] as $key => $count)
                                <tr>
                                    <td class="fw-semibold">{{ $count['label'] }}</td>
                                    <td class="small text-secondary">
                                        @foreach($count['tables'] as $table => $tableCount)
                                            <span class="d-inline-block me-2">{{ $table }}: {{ $tableCount }}</span>
                                        @endforeach
                                    </td>
                                    <td class="text-end">{{ $count['total'] }}</td>
                                    <td class="text-end">
                                        @php($targetTotal = $preview['target_counts'][$key]['total'] ?? 0)
                                        <span class="{{ $mode === 'replace' && $targetTotal > 0 ? 'text-danger fw-semibold' : '' }}">{{ $targetTotal }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card content-card h-100">
                        <div class="card-header"><h3 class="h6 mb-0">Modules found</h3></div>
                        <div class="card-body p-4">
                            @forelse($preview['modules_found'] as $label)
                                <span class="badge text-bg-success me-1 mb-1">{{ $label }}</span>
                            @empty
                                <div class="text-secondary">No selected modules were found in the file.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card content-card h-100">
                        <div class="card-header"><h3 class="h6 mb-0">Not found or skipped</h3></div>
                        <div class="card-body p-4">
                            @forelse($preview['modules_not_found'] as $label)
                                <span class="badge text-bg-light border me-1 mb-1">{{ $label }}</span>
                            @empty
                                <div class="text-secondary mb-3">All selected modules were present.</div>
                            @endforelse

                            @if($preview['skipped_modules'])
                                <hr>
                                <ul class="small text-secondary mb-0">
                                    @foreach($preview['skipped_modules'] as $key => $message)
                                        <li><code>{{ $key }}</code>: {{ $message }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card">
                <div class="card-header">
                    <h3 class="h6 mb-0">Restore summary</h3>
                </div>
                <div class="card-body p-4">
                    <dl class="row mb-4">
                        <dt class="col-5 text-secondary fw-normal">File type</dt>
                        <dd class="col-7">{{ strtoupper($preview['source']['type'] ?? 'JSON') }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Mode</dt>
                        <dd class="col-7">{{ \App\Models\RestoreLog::label($mode) }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Tenant</dt>
                        <dd class="col-7">{{ $targetTenant?->name ?: 'Default / Global' }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Exported</dt>
                        <dd class="col-7">{{ $preview['meta']['exported_at'] ?: 'Not specified' }}</dd>
                    </dl>

                    @if($mode === 'preview')
                        <div class="alert alert-info mb-0">Preview only completed. No database changes were made.</div>
                    @elseif(auth()->user()->hasPermission('restore.process'))
                        <form method="POST" action="{{ route('admin.restore.process') }}" onsubmit="return confirm('Run this safe content restore now?')">
                            @csrf
                            <input name="restore_log_id" type="hidden" value="{{ $log->id }}">
                            <input name="mode" type="hidden" value="{{ $mode }}">
                            <input name="target_tenant_id" type="hidden" value="{{ $targetTenantId }}">
                            @foreach($selectedModules as $module)
                                <input name="modules[]" type="hidden" value="{{ $module }}">
                            @endforeach
                            <div class="form-check mb-3">
                                <input class="form-check-input @error('confirm') is-invalid @enderror" id="confirm_restore" name="confirm" type="checkbox" value="1" required>
                                <label class="form-check-label" for="confirm_restore">I reviewed the preview and want to restore these selected modules.</label>
                                @error('confirm')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <button class="btn btn-primary w-100" type="submit">Confirm restore</button>
                        </form>
                    @else
                        <div class="alert alert-warning mb-0">You can preview imports but do not have permission to process restores.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
