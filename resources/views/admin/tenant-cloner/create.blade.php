@extends('layouts.admin')

@section('title', 'Site Cloner')
@section('page-title', 'Site Cloner')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Clone template to tenant</h2>
            <p class="text-secondary mb-0">Select a source template, target tenant, modules, and clone mode.</p>
        </div>
        @if(auth()->user()->hasPermission('tenant_clone_logs.view'))
            <a class="btn btn-outline-primary" href="{{ route('admin.tenant-cloner.logs') }}">Clone logs</a>
        @endif
    </div>

    @if($templates->isEmpty() || $tenants->count() < 2 || $cloneableModules === [])
        <div class="alert alert-warning">
            Add an active template, keep at least two tenants available, and run migrations for cloneable modules before cloning.
        </div>
    @endif

    @php
        $selectedModules = old('modules', array_keys($cloneableModules));
        $selectedModules = is_array($selectedModules) ? $selectedModules : [];
        $selectedTemplateId = (int) old('tenant_template_id', request('tenant_template_id'));
    @endphp

    <form method="POST" action="{{ route('admin.tenant-cloner.preview') }}">
        @csrf
        <div class="row g-4">
            <div class="col-xl-8">
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Select template</h2>
                    </div>
                    <div class="card-body p-4">
                        <label class="form-label" for="tenant_template_id">Tenant template <span class="text-danger">*</span></label>
                        <select class="form-select @error('tenant_template_id') is-invalid @enderror" id="tenant_template_id" name="tenant_template_id" required>
                            <option value="">Select template</option>
                            @foreach($templates as $template)
                                <option value="{{ $template->id }}" @selected($selectedTemplateId === $template->id)>
                                    {{ $template->name }} - {{ $template->sourceTenant?->name ?: 'Missing source' }}
                                </option>
                            @endforeach
                        </select>
                        @error('tenant_template_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Select target tenant</h2>
                    </div>
                    <div class="card-body p-4">
                        <label class="form-label" for="target_tenant_id">Target tenant <span class="text-danger">*</span></label>
                        <select class="form-select @error('target_tenant_id') is-invalid @enderror" id="target_tenant_id" name="target_tenant_id" required>
                            <option value="">Select target tenant</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((int) old('target_tenant_id') === $tenant->id)>
                                    {{ $tenant->name }} ({{ $tenant->slug }}){{ $tenant->is_demo ? ' - Demo' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('target_tenant_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="card content-card">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Select modules</h2>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-2">
                            @foreach($cloneableModules as $key => $module)
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" id="module_{{ $key }}" name="modules[]" type="checkbox" value="{{ $key }}" @checked(in_array($key, $selectedModules, true))>
                                        <label class="form-check-label" for="module_{{ $key }}">{{ $module['label'] }}</label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @error('modules') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                        @error('modules.*') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Clone options</h2>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-4">
                            <label class="form-label d-block">Clone mode <span class="text-danger">*</span></label>
                            <div class="form-check">
                                <input class="form-check-input" id="clone_mode_replace" name="clone_mode" type="radio" value="replace" @checked(old('clone_mode', 'replace') === 'replace')>
                                <label class="form-check-label" for="clone_mode_replace">Replace existing target content</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" id="clone_mode_append" name="clone_mode" type="radio" value="append" @checked(old('clone_mode') === 'append')>
                                <label class="form-check-label" for="clone_mode_append">Append to existing target content</label>
                            </div>
                            @error('clone_mode') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                        </div>

                        <div class="alert alert-warning small">
                            Replace mode can remove existing target tenant content for selected modules.
                        </div>

                        <div>
                            <label class="form-label d-block">Media mode <span class="text-danger">*</span></label>
                            <div class="form-check">
                                <input class="form-check-input" id="media_mode_reuse" name="media_mode" type="radio" value="reuse" @checked(old('media_mode', 'reuse') === 'reuse')>
                                <label class="form-check-label" for="media_mode_reuse">Reuse existing media file paths</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" id="media_mode_duplicate" name="media_mode" type="radio" value="duplicate" @checked(old('media_mode') === 'duplicate')>
                                <label class="form-check-label" for="media_mode_duplicate">Duplicate media records only</label>
                            </div>
                            @error('media_mode') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <button class="btn btn-primary w-100" type="submit" @disabled($templates->isEmpty() || $tenants->count() < 2 || $cloneableModules === [])>Preview clone</button>
            </div>
        </div>
    </form>
@endsection
