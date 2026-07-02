@extends('layouts.admin')

@section('title', 'Client Requirements')
@section('page-title', 'Client Requirements')

@section('content')
    @php($filtersActive = $search !== '' || $status !== '' || $projectType !== '' || $dateFrom !== '' || $dateTo !== '')

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Requirement Collection Forms</h2>
            <p class="text-secondary mb-0">Send secure client forms after lead or proposal discussions.</p>
        </div>
        @if(auth()->user()->hasPermission('client_requirements.create'))
            <a class="btn btn-primary" href="{{ route('admin.client-requirements.create') }}">
                <i class="bi bi-file-earmark-plus me-1"></i>Create Requirement
            </a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.client-requirements.index') }}">
                <div class="col-lg-3 col-md-6">
                    <input class="form-control" name="search" value="{{ $search }}" placeholder="Search number, client, phone, business">
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\ClientRequirement::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\ClientRequirement::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="project_type">
                        <option value="">All project types</option>
                        @foreach(\App\Models\ClientRequirement::PROJECT_TYPES as $item)
                            <option value="{{ $item }}" @selected($projectType === $item)>{{ $item }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <input class="form-control" name="date_from" type="date" value="{{ $dateFrom }}">
                </div>
                <div class="col-lg-2 col-md-6">
                    <input class="form-control" name="date_to" type="date" value="{{ $dateTo }}">
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                </div>
                @if($filtersActive)
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.client-requirements.index') }}">Clear</a></div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Requirement</th>
                        <th>Client</th>
                        <th>Project type</th>
                        <th>Status</th>
                        <th>Public link</th>
                        <th>Submitted</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requirements as $requirement)
                        <tr>
                            <td>
                                <a class="fw-semibold" href="{{ route('admin.client-requirements.show', $requirement) }}">{{ $requirement->requirement_no ?: 'Draft requirement' }}</a>
                                @if($requirement->proposal)<div class="small text-secondary">Proposal: {{ $requirement->proposal->proposal_no ?: $requirement->proposal->title }}</div>@endif
                            </td>
                            <td>
                                {{ $requirement->client_name }}
                                <div class="small text-secondary">{{ $requirement->client_business_name ?: ($requirement->client_phone ?: $requirement->client_email) }}</div>
                            </td>
                            <td>{{ $requirement->project_type ?: 'Not set' }}</td>
                            <td><span class="badge {{ $requirement->statusBadgeClass() }}">{{ \App\Models\ClientRequirement::label($requirement->status) }}</span></td>
                            <td>
                                @if($requirement->publicUrl())
                                    <span class="badge text-bg-success">Enabled</span>
                                @elseif($requirement->public_token)
                                    <span class="badge text-bg-secondary">Disabled</span>
                                @else
                                    <span class="badge text-bg-light">Not generated</span>
                                @endif
                            </td>
                            <td>{{ $requirement->submitted_at?->format('d M Y') ?: 'Not submitted' }}</td>
                            <td>{{ $requirement->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.client-requirements.show', $requirement) }}">View</a>
                                    @if(auth()->user()->hasPermission('client_requirements.edit'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.client-requirements.edit', $requirement) }}">Edit</a>
                                        @if($requirement->publicUrl())
                                            <button class="btn btn-sm btn-outline-primary" type="button" data-copy-link data-copy-value="{{ $requirement->publicUrl() }}">Copy link</button>
                                        @else
                                            <form method="POST" action="{{ route('admin.client-requirements.copy-link', $requirement) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Generate link</button></form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.client-requirements.toggle-public', $requirement) }}">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $requirement->is_public_enabled ? 'Disable' : 'Enable' }}</button>
                                        </form>
                                    @endif
                                    @if(auth()->user()->hasPermission('client_requirements.status'))
                                        @if($requirement->status !== 'reviewed')
                                            <form method="POST" action="{{ route('admin.client-requirements.mark-reviewed', $requirement) }}" onsubmit="return confirm('Mark this requirement as reviewed?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-info" type="submit">Reviewed</button></form>
                                        @endif
                                        @if($requirement->status !== 'completed')
                                            <form method="POST" action="{{ route('admin.client-requirements.mark-completed', $requirement) }}" onsubmit="return confirm('Mark this requirement as completed?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-success" type="submit">Completed</button></form>
                                        @endif
                                    @endif
                                    @if(auth()->user()->hasPermission('client_requirements.delete'))
                                        <form method="POST" action="{{ route('admin.client-requirements.destroy', $requirement) }}" onsubmit="return confirm('Delete this requirement form?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="8">
                                {{ $filtersActive ? 'No requirement forms match the selected filters.' : 'No client requirement forms created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requirements->hasPages())
            <div class="card-footer py-3">{{ $requirements->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-copy-link]').forEach((button) => {
            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(button.dataset.copyValue || '');
                    button.textContent = 'Copied';
                    setTimeout(() => { button.textContent = 'Copy link'; }, 1600);
                } catch {
                    window.prompt('Copy requirement link', button.dataset.copyValue || '');
                }
            });
        });
    </script>
@endpush
