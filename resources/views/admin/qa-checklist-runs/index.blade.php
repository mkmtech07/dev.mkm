@extends('layouts.admin')

@section('title', 'QA Runs')
@section('page-title', 'QA Runs')

@section('content')
    @php($filtersActive = $search !== '' || $status !== '' || $projectType !== '' || $dateFrom !== '' || $dateTo !== '')

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Final QA checklist runs</h2>
            <p class="text-secondary mb-0">Track delivery readiness before handing a website or CMS to a client.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('qa_templates.view'))
                <a class="btn btn-light" href="{{ route('admin.qa-checklist-templates.index') }}">Templates</a>
            @endif
            @if(auth()->user()->hasPermission('qa_runs.create'))
                <a class="btn btn-primary" href="{{ route('admin.qa-checklist-runs.create') }}">Create QA Run</a>
            @endif
        </div>
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.qa-checklist-runs.index') }}">
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <input class="form-control" name="search" value="{{ $search }}" placeholder="Search run, project, client">
                </div>
                <div class="col-xl-2 col-lg-3 col-md-6">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\QaChecklistRun::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\QaChecklistRun::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-3 col-md-6">
                    <select class="form-select" name="project_type">
                        <option value="">All project types</option>
                        @foreach($projectTypes as $type)
                            <option value="{{ $type }}" @selected($projectType === $type)>{{ \App\Models\QaChecklistTemplate::label($type) }}</option>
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
                    <div class="col-auto">
                        <a class="btn btn-light" href="{{ route('admin.qa-checklist-runs.index') }}">Clear</a>
                    </div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Run</th>
                        <th>Client / Business</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Fixes</th>
                        <th>Dates</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($runs as $run)
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.qa-checklist-runs.show', $run) }}">{{ $run->run_no ?: 'Draft QA' }}</a>
                                <div class="small text-secondary">{{ $run->title }}</div>
                                <div class="small text-secondary">{{ $run->project_name ?: ($run->clientProject?->project_title ?: 'Manual project') }}</div>
                            </td>
                            <td>
                                {{ $run->client_name ?: 'No client' }}
                                <div class="small text-secondary">{{ $run->business_name ?: ($run->tenant?->name ?: 'No business') }}</div>
                            </td>
                            <td><span class="badge {{ $run->statusBadgeClass() }}">{{ \App\Models\QaChecklistRun::label($run->status) }}</span></td>
                            <td style="min-width: 11rem;">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span>{{ $run->completionPercent() }}%</span>
                                    <span>{{ $run->passed_items + $run->failed_items + $run->needs_fix_items + $run->not_applicable_items }}/{{ $run->total_items }}</span>
                                </div>
                                <div class="progress" style="height: 7px;">
                                    <div class="progress-bar" style="width: {{ $run->completionPercent() }}%;"></div>
                                </div>
                            </td>
                            <td>
                                <span class="badge {{ $run->failed_items > 0 ? 'text-bg-danger' : 'text-bg-light' }}">{{ $run->failed_items }} failed</span>
                                <span class="badge {{ $run->needs_fix_items > 0 ? 'text-bg-warning' : 'text-bg-light' }}">{{ $run->needs_fix_items }} needs fix</span>
                            </td>
                            <td>
                                <div class="small">Created {{ $run->created_at?->format('d M Y') }}</div>
                                <div class="small text-secondary">{{ $run->completed_at ? 'Completed '.$run->completed_at->format('d M Y') : 'Not completed' }}</div>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.qa-checklist-runs.show', $run) }}">View</a>
                                    @if(auth()->user()->hasPermission('qa_runs.edit'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.qa-checklist-runs.edit', $run) }}">Edit</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('qa_runs.print'))
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.qa-checklist-runs.print', $run) }}" target="_blank" rel="noopener">Print</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('qa_runs.delete'))
                                        <form method="POST" action="{{ route('admin.qa-checklist-runs.destroy', $run) }}" onsubmit="return confirm('Delete this QA run?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="7">
                                {{ $filtersActive ? 'No QA runs match these filters.' : 'No QA checklist runs have been created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($runs->hasPages())
            <div class="card-footer py-3">{{ $runs->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
