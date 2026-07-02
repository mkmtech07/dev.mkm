@extends('layouts.admin')

@section('title', 'Import Content')
@section('page-title', 'Import Content')

@section('content')
    @php
        $selectedModules = old('modules', array_keys($modules));
        $selectedModules = is_array($selectedModules) ? $selectedModules : [];
    @endphp

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.restore.index') }}">&larr; Import / Restore</a>
            <h2 class="h5 mt-2 mb-1">Upload content import</h2>
            <p class="text-secondary mb-0">Choose a JSON export or a ZIP backup containing a safe content export.</p>
        </div>
        @if(auth()->user()->hasPermission('restore.logs'))
            <a class="btn btn-outline-primary" href="{{ route('admin.restore.logs') }}">Restore logs</a>
        @endif
    </div>

    @unless($zipAvailable)
        <div class="alert alert-warning">ZIP support is unavailable on this server. JSON imports still work.</div>
    @endunless

    @if($errors->any())
        <div class="alert alert-danger">Please review the highlighted import fields.</div>
    @endif

    <form method="POST" action="{{ route('admin.restore.preview') }}" enctype="multipart/form-data">
        @csrf
        <div class="row g-4">
            <div class="col-xl-8">
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h3 class="h6 mb-0">Upload import file</h3>
                    </div>
                    <div class="card-body p-4">
                        <label class="form-label" for="import_file">Import file <span class="text-danger">*</span></label>
                        <input class="form-control @error('import_file') is-invalid @enderror" id="import_file" name="import_file" type="file" accept=".json,.zip,application/json,application/zip" required>
                        @error('import_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Maximum size: 50 MB. Backup ZIP files are read from private storage and only whitelisted content tables are used.</div>
                    </div>
                </div>

                @if($tenantEnabled && $tenants->isNotEmpty())
                    <div class="card content-card mb-4">
                        <div class="card-header">
                            <h3 class="h6 mb-0">Target tenant</h3>
                        </div>
                        <div class="card-body p-4">
                            <label class="form-label" for="target_tenant_id">Tenant</label>
                            <select class="form-select @error('target_tenant_id') is-invalid @enderror" id="target_tenant_id" name="target_tenant_id">
                                <option value="">Current / default tenant</option>
                                @foreach($tenants as $tenant)
                                    <option value="{{ $tenant->id }}" @selected((string) old('target_tenant_id') === (string) $tenant->id)>
                                        {{ $tenant->name }} ({{ $tenant->slug }}){{ $tenant->is_demo ? ' - Demo' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('target_tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endif

                <div class="card content-card">
                    <div class="card-header">
                        <h3 class="h6 mb-0">Select modules</h3>
                    </div>
                    <div class="card-body p-4">
                        @if($modules === [])
                            <div class="text-secondary">No importable content modules were detected.</div>
                        @else
                            <div class="row g-2">
                                @foreach($modules as $key => $module)
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input" id="module_{{ $key }}" name="modules[]" type="checkbox" value="{{ $key }}" @checked(in_array($key, $selectedModules, true))>
                                            <label class="form-check-label" for="module_{{ $key }}">{{ $module['label'] }}</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        @error('modules')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                        @error('modules.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h3 class="h6 mb-0">Restore mode</h3>
                    </div>
                    <div class="card-body p-4">
                        <div class="form-check mb-2">
                            <input class="form-check-input" id="mode_preview" name="mode" type="radio" value="preview" @checked(old('mode', 'preview') === 'preview')>
                            <label class="form-check-label" for="mode_preview">Preview only</label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" id="mode_append" name="mode" type="radio" value="append" @checked(old('mode') === 'append')>
                            <label class="form-check-label" for="mode_append">Append</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" id="mode_replace" name="mode" type="radio" value="replace" @checked(old('mode') === 'replace')>
                            <label class="form-check-label" for="mode_replace">Replace selected modules</label>
                        </div>
                        @error('mode')<div class="text-danger small mt-2">{{ $message }}</div>@enderror

                        <div class="alert alert-warning small mt-4 mb-0">
                            Replace mode can remove existing content for selected modules. Users, roles, permissions, and private data will not be restored.
                        </div>
                    </div>
                </div>

                <div class="card content-card">
                    <div class="card-body p-4">
                        <div class="form-check mb-4">
                            <input class="form-check-input" id="confirm" name="confirm" type="checkbox" value="1" @checked(old('confirm'))>
                            <label class="form-check-label" for="confirm">I understand this tool imports safe CMS content only.</label>
                        </div>
                        <button class="btn btn-primary w-100" type="submit" @disabled($modules === [])>Preview import</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection
