@extends('layouts.admin')

@section('title', 'Preview Clone')
@section('page-title', 'Preview Clone')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Clone plan</h2>
            <p class="text-secondary mb-0">{{ $preview['sourceTenant']->name }} to {{ $preview['targetTenant']->name }}</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.tenant-cloner.create', ['tenant_template_id' => $tenantTemplateId]) }}">Back</a>
    </div>

    @foreach($preview['warnings'] as $warning)
        <div class="alert alert-warning">{{ $warning }}</div>
    @endforeach

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card">
                <div class="card-header">
                    <h2 class="h5 mb-1">Selected modules</h2>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Module</th>
                                <th class="text-end" scope="col">Source records</th>
                                <th class="text-end" scope="col">Target existing</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($preview['modules'] as $key => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td class="text-end">{{ $preview['source_counts'][$key]['total'] ?? 0 }}</td>
                                    <td class="text-end">
                                        @php($targetCount = $preview['target_counts'][$key]['total'] ?? 0)
                                        <span class="{{ $targetCount > 0 && $cloneMode === 'replace' ? 'text-danger fw-semibold' : '' }}">{{ $targetCount }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header">
                    <h2 class="h5 mb-1">Confirmation</h2>
                </div>
                <div class="card-body p-4">
                    <dl class="row mb-4">
                        <dt class="col-5 text-secondary fw-normal">Template</dt>
                        <dd class="col-7">{{ $preview['template']->name }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Source</dt>
                        <dd class="col-7">{{ $preview['sourceTenant']->name }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Target</dt>
                        <dd class="col-7">{{ $preview['targetTenant']->name }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Clone mode</dt>
                        <dd class="col-7">{{ str($cloneMode)->title() }}</dd>
                        <dt class="col-5 text-secondary fw-normal">Media mode</dt>
                        <dd class="col-7">{{ str($mediaMode)->title() }}</dd>
                    </dl>

                    <form method="POST" action="{{ route('admin.tenant-cloner.clone') }}" onsubmit="return confirm('Run this clone now?')">
                        @csrf
                        <input name="tenant_template_id" type="hidden" value="{{ $tenantTemplateId }}">
                        <input name="target_tenant_id" type="hidden" value="{{ $targetTenantId }}">
                        <input name="clone_mode" type="hidden" value="{{ $cloneMode }}">
                        <input name="media_mode" type="hidden" value="{{ $mediaMode }}">
                        <input name="confirm" type="hidden" value="1">
                        @foreach($selectedModules as $module)
                            <input name="modules[]" type="hidden" value="{{ $module }}">
                        @endforeach
                        <button class="btn btn-primary w-100" type="submit">Run clone</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
