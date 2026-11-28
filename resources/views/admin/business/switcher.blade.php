@if($currentBusinessMembership && $businessMemberships->count() === 1 && !$adminUser->isSuperAdmin())
    <span class="badge text-bg-light text-truncate" style="max-width: 8rem;" title="{{ $currentBusinessMembership->tenant->name }}">{{ $currentBusinessMembership->tenant->name }}</span>
@elseif($businessMemberships->isNotEmpty())
    @php($workspaceLabel = $currentBusinessMembership?->tenant->name ?? ($adminUser->isSuperAdmin() ? 'Platform workspace' : 'Business workspace'))
    <div class="dropdown">
        <button class="btn btn-light admin-icon-button dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Switch workspace. Current workspace: {{ $workspaceLabel }}">
            <i class="bi bi-building d-none d-sm-inline" aria-hidden="true"></i>
            <span class="text-truncate" style="max-width: 8rem;" title="{{ $workspaceLabel }}">{{ $workspaceLabel }}</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            @if($adminUser->isSuperAdmin())
                <li>
                    <form method="POST" action="{{ route('admin.business.switch') }}">
                        @csrf
                        <button class="dropdown-item" name="workspace" value="platform" type="submit" @disabled(!$businessWorkspace)>Platform workspace</button>
                    </form>
                </li>
                <li><hr class="dropdown-divider"></li>
            @endif
            @foreach($businessMemberships as $option)
                <li>
                    <form method="POST" action="{{ route('admin.business.switch') }}">
                        @csrf
                        <button class="dropdown-item text-wrap" name="workspace" value="{{ $option->tenant_id }}" type="submit" @disabled($currentBusinessMembership?->tenant_id === $option->tenant_id)>{{ $option->tenant->name }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </div>
@elseif($adminUser->isSuperAdmin())
    <span class="badge text-bg-light d-none d-sm-inline">Platform workspace</span>
@endif
