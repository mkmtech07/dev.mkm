@php($branchLabel = $currentBranch?->name ?? 'All Branches')
<div class="dropdown">
    <button class="btn btn-light admin-icon-button dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Switch branch. Current branch: {{ $branchLabel }}" title="{{ $branchLabel }}">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        <span class="d-none d-sm-inline text-truncate" style="max-width: 8rem;">{{ $branchLabel }}</span>
    </button>
    <form class="dropdown-menu dropdown-menu-end shadow-sm" style="max-height: 50vh; overflow-y: auto;" method="POST" action="{{ route('admin.business.branch.switch', $currentBusinessMembership->tenant) }}">
        @csrf
        <ul class="list-unstyled mb-0">
            @if($currentBusinessMembership->hasBusinessWideAccess())
                <li><button class="dropdown-item" type="submit" name="branch" value="all" @disabled(!$currentBranch)>All Branches</button></li>
                <li><hr class="dropdown-divider"></li>
            @endif
            @foreach($availableBranches as $option)
                <li>
                    <button class="dropdown-item text-wrap" type="submit" name="branch" value="{{ $option->id }}" @disabled($currentBranch?->id === $option->id)>
                        {{ $option->name }} ({{ $option->code }})
                    </button>
                </li>
            @endforeach
        </ul>
    </form>
</div>
