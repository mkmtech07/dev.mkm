<fieldset class="mt-3" aria-describedby="{{ $fieldPrefix }}_branch_help">
    <legend class="form-label fs-6 mb-1">Branch assignments</legend>
    @if($branches->isEmpty())
        <p class="form-text mb-0" id="{{ $fieldPrefix }}_branch_help">Create a branch before assigning members to it.</p>
    @else
        <p class="form-text mt-0 mb-2" id="{{ $fieldPrefix }}_branch_help">Select all branches this member can access. Owners and Business Admins have access to every active branch.</p>
        <div class="border rounded p-2" style="max-height: 13rem; overflow-y: auto;">
            @foreach($branches as $branch)
                <div class="form-check">
                    <input class="form-check-input" id="{{ $fieldPrefix }}_branch_{{ $branch->id }}" type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" @checked(in_array($branch->id, $selectedBranchIds))>
                    <label class="form-check-label" for="{{ $fieldPrefix }}_branch_{{ $branch->id }}">
                        {{ $branch->name }} ({{ $branch->code }})
                        @if($branch->status === \App\Models\TenantBranch::INACTIVE)<span class="badge text-bg-secondary">Inactive</span>@endif
                    </label>
                </div>
            @endforeach
        </div>
    @endif
    @error('branch_ids', $errorBag) <div class="text-danger small mt-1" role="alert">{{ $message }}</div> @enderror
    @error('branch_ids.*', $errorBag) <div class="text-danger small mt-1" role="alert">{{ $message }}</div> @enderror
</fieldset>
