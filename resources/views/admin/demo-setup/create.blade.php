@extends('layouts.admin')

@section('title', 'Run Demo Setup')
@section('page-title', 'Run Demo Setup')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.demo-setup.index') }}">&larr; Demo setup</a>
            <h2 class="h5 mt-2 mb-1">Create demo content</h2>
            <p class="text-secondary mb-0">Demo setup will create sample public website content. Replace mode can remove existing selected content.</p>
        </div>
        @if(auth()->user()->hasPermission('demo_setup.logs'))
            <a class="btn btn-outline-primary" href="{{ route('admin.demo-setup.logs') }}">Demo logs</a>
        @endif
    </div>

    @php
        $selectedType = old('demo_type', 'business');
        $selectedModules = old('modules', array_keys($modules));
        $selectedModules = is_array($selectedModules) ? $selectedModules : [];
        $selectedMode = old('mode', 'append');
    @endphp

    <form method="POST" action="{{ route('admin.demo-setup.store') }}">
        @csrf
        <div class="row g-4">
            <div class="col-xl-8">
                <div class="card content-card mb-4">
                    <div class="card-header"><h2 class="h5 mb-0">Select demo type</h2></div>
                    <div class="card-body p-4">
                        <div class="row g-3">
                            @foreach($demoTypes as $key => $type)
                                <div class="col-md-6">
                                    <label class="border rounded p-3 h-100 d-block" for="demo_type_{{ $key }}">
                                        <div class="form-check">
                                            <input class="form-check-input" id="demo_type_{{ $key }}" name="demo_type" type="radio" value="{{ $key }}" @checked($selectedType === $key)>
                                            <span class="form-check-label fw-semibold">{{ $type['label'] }}</span>
                                        </div>
                                        <div class="small text-secondary mt-2">{{ $type['description'] }}</div>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @error('demo_type') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="card content-card">
                    <div class="card-header"><h2 class="h5 mb-0">Select modules</h2></div>
                    <div class="card-body p-4">
                        <div class="row g-2">
                            @foreach($modules as $key => $module)
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" id="module_{{ $key }}" name="modules[]" type="checkbox" value="{{ $key }}" @checked(in_array($key, $selectedModules, true))>
                                        <label class="form-check-label" for="module_{{ $key }}">
                                            <span class="fw-semibold">{{ $module['label'] }}</span>
                                            <span class="d-block small text-secondary">{{ $module['description'] }}</span>
                                        </label>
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
                @if($tenantEnabled)
                    <div class="card content-card mb-4">
                        <div class="card-header"><h2 class="h5 mb-0">Target tenant</h2></div>
                        <div class="card-body p-4">
                            <label class="form-label" for="target_tenant_id">Tenant</label>
                            <select class="form-select @error('target_tenant_id') is-invalid @enderror" id="target_tenant_id" name="target_tenant_id">
                                <option value="">Default selected tenant</option>
                                @foreach($tenants as $tenant)
                                    <option value="{{ $tenant->id }}" @selected((string) old('target_tenant_id') === (string) $tenant->id)>
                                        {{ $tenant->name }} ({{ $tenant->slug }}){{ $tenant->is_demo ? ' - Demo' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('target_tenant_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                @endif

                <div class="card content-card mb-4">
                    <div class="card-header"><h2 class="h5 mb-0">Setup mode</h2></div>
                    <div class="card-body p-4">
                        <div class="form-check mb-2">
                            <input class="form-check-input" id="mode_append" name="mode" type="radio" value="append" @checked($selectedMode === 'append')>
                            <label class="form-check-label" for="mode_append">Append demo content</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" id="mode_replace" name="mode" type="radio" value="replace" @checked($selectedMode === 'replace')>
                            <label class="form-check-label" for="mode_replace">Replace selected modules</label>
                        </div>
                        @error('mode') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                        <div class="alert alert-warning small mt-4 mb-0">
                            Replace mode can remove existing public content in selected safe modules for the target tenant.
                        </div>
                    </div>
                </div>

                <div class="card content-card">
                    <div class="card-body p-4">
                        <div class="form-check mb-3">
                            <input class="form-check-input @error('confirm') is-invalid @enderror" id="confirm" name="confirm" type="checkbox" value="1" @checked(old('confirm'))>
                            <label class="form-check-label" for="confirm">I understand this will create demo public website content.</label>
                            @error('confirm') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <button class="btn btn-primary w-100" type="submit" @disabled($modules === [])>Run Demo Setup</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection
