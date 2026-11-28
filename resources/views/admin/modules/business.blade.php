<form id="business-modules" class="card content-card mb-4" method="POST" action="{{ route('admin.tenants.modules.update', $tenant) }}">
    @csrf
    @method('PUT')
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <h3 class="h5 mb-0">Business modules</h3>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.modules.index') }}">Module registry</a>
    </div>
    <div class="card-body">
        <p class="mb-1">Overrides take precedence over the plan. Leaving the limit blank on an explicit grant gives unlimited use.</p>
        @if($moduleAccess['plan'] && !$moduleAccess['plan']->trashed())
            <a href="{{ route('admin.subscription-plans.modules.edit', $moduleAccess['plan']) }}">Configure {{ $moduleAccess['plan']->name }}</a>
        @endif
        @error('modules') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
    </div>
    @include('admin.modules.fields', [
        'registry' => $moduleRegistry, 'settings' => $tenant->module_overrides ?? [],
        'isBusiness' => true, 'effectiveModules' => $moduleAccess['modules'],
    ])
    <div class="card-footer"><button class="btn btn-primary" type="submit">Save business overrides</button></div>
</form>
