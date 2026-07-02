@extends('layouts.admin')

@section('title', $run->run_no ?: $run->title)
@section('page-title', 'QA Run Detail')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.qa-checklist-runs.index') }}">&larr; QA runs</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $run->run_no ?: 'Draft QA' }}</h2>
                <span class="badge {{ $run->statusBadgeClass() }}">{{ \App\Models\QaChecklistRun::label($run->status) }}</span>
                <span class="badge text-bg-light">{{ $run->completionPercent() }}% complete</span>
            </div>
            <p class="text-secondary mb-0 mt-1">{{ $run->title }} &middot; {{ $run->client_name ?: 'No client' }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light" href="{{ route('admin.qa-checklist-runs.index') }}">Back</a>
            <a class="btn btn-outline-primary" href="{{ $healthRoute }}">System Health</a>
            @if(auth()->user()->hasPermission('qa_runs.print'))
                <a class="btn btn-outline-primary" href="{{ route('admin.qa-checklist-runs.print', $run) }}" target="_blank" rel="noopener">Print Report</a>
            @endif
            @if(auth()->user()->hasPermission('qa_runs.edit'))
                <a class="btn btn-primary" href="{{ route('admin.qa-checklist-runs.edit', $run) }}">Edit</a>
            @endif
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><strong>Please check the form errors.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-4 mb-4">
        @foreach([
            ['Total', $run->total_items, 'secondary'],
            ['Passed', $run->passed_items, 'success'],
            ['Failed', $run->failed_items, 'danger'],
            ['Needs Fix', $run->needs_fix_items, 'warning'],
            ['Pending', $run->pending_items, 'info'],
            ['N/A', $run->not_applicable_items, 'secondary'],
        ] as [$label, $value, $tone])
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card content-card h-100">
                    <div class="card-body p-3">
                        <div class="small text-secondary">{{ $label }}</div>
                        <div class="h4 mb-0 text-{{ $tone }}">{{ $value }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card content-card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center gap-3">
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Checklist progress</span>
                        <span>{{ $run->completionPercent() }}%</span>
                    </div>
                    <div class="progress" style="height: 9px;">
                        <div class="progress-bar" style="width: {{ $run->completionPercent() }}%;"></div>
                    </div>
                </div>
                @if(auth()->user()->hasAnyPermission(['qa_runs.status', 'qa_runs.approve']))
                    <div class="d-flex flex-wrap gap-2">
                        @if(auth()->user()->hasPermission('qa_runs.status'))
                            <form method="POST" action="{{ route('admin.qa-checklist-runs.mark-passed', $run) }}" onsubmit="return confirm('Mark this QA run as passed?')">@csrf @method('PATCH')<button class="btn btn-success" type="submit">Mark Passed</button></form>
                            <form method="POST" action="{{ route('admin.qa-checklist-runs.mark-needs-fix', $run) }}" onsubmit="return confirm('Mark this QA run as needs fix?')">@csrf @method('PATCH')<button class="btn btn-warning" type="submit">Mark Needs Fix</button></form>
                        @endif
                        @if(auth()->user()->hasPermission('qa_runs.approve'))
                            <form method="POST" action="{{ route('admin.qa-checklist-runs.approve', $run) }}" onsubmit="return confirm('Approve this QA run for final delivery?')">@csrf @method('PATCH')<button class="btn btn-primary" type="submit">Approve QA</button></form>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            @foreach($groupedItems as $category => $items)
                <div class="card content-card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 class="h6 mb-0">{{ $category }}</h3>
                        <span class="badge text-bg-light">{{ $items->count() }} items</span>
                    </div>
                    <div class="card-body p-4">
                        <div class="vstack gap-4">
                            @foreach($items as $item)
                                <div class="border rounded p-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                                        <div>
                                            <div class="fw-semibold">{{ $item->title }}</div>
                                            @if($item->description)
                                                <div class="small text-secondary mt-1">{{ $item->description }}</div>
                                            @endif
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <span class="badge {{ $item->statusBadgeClass() }}">{{ \App\Models\QaChecklistRunItem::label($item->status) }}</span>
                                            <span class="badge {{ $item->priorityBadgeClass() }}">{{ \App\Models\QaChecklistRunItem::label($item->priority) }}</span>
                                            @if($item->is_required)<span class="badge text-bg-light">Required</span>@endif
                                        </div>
                                    </div>

                                    <form method="POST" action="{{ route('admin.qa-checklist-runs.update-item', [$run, $item]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label small" for="note_{{ $item->id }}">Note</label>
                                                <textarea class="form-control form-control-sm" id="note_{{ $item->id }}" name="note" rows="2">{{ $item->note }}</textarea>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small" for="fix_note_{{ $item->id }}">Fix note</label>
                                                <textarea class="form-control form-control-sm" id="fix_note_{{ $item->id }}" name="fix_note" rows="2">{{ $item->fix_note }}</textarea>
                                            </div>
                                            <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                                                @if($item->tested_at)
                                                    <span class="small text-secondary me-auto">Tested {{ $item->tested_at->format('d M Y h:i A') }}{{ $item->tester ? ' by '.$item->tester->name : '' }}</span>
                                                @else
                                                    <span class="small text-secondary me-auto">Not tested yet</span>
                                                @endif
                                                @if(auth()->user()->hasPermission('qa_runs.edit'))
                                                    <button class="btn btn-sm {{ $item->status === 'pending' ? 'btn-secondary' : 'btn-outline-secondary' }}" name="status" value="pending" type="submit">Pending</button>
                                                    <button class="btn btn-sm {{ $item->status === 'pass' ? 'btn-success' : 'btn-outline-success' }}" name="status" value="pass" type="submit">Pass</button>
                                                    <button class="btn btn-sm {{ $item->status === 'fail' ? 'btn-danger' : 'btn-outline-danger' }}" name="status" value="fail" type="submit">Fail</button>
                                                    <button class="btn btn-sm {{ $item->status === 'needs_fix' ? 'btn-warning' : 'btn-outline-warning' }}" name="status" value="needs_fix" type="submit">Needs Fix</button>
                                                    <button class="btn btn-sm {{ $item->status === 'not_applicable' ? 'btn-dark' : 'btn-outline-dark' }}" name="status" value="not_applicable" type="submit">N/A</button>
                                                @endif
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h5 mb-1">Run Summary</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Template</dt><dd class="col-7">{{ $run->template?->name ?: 'Default/manual' }}</dd>
                        <dt class="col-5">Project</dt><dd class="col-7">{{ $run->project_name ?: ($run->clientProject?->project_title ?: 'Manual') }}</dd>
                        <dt class="col-5">Client</dt><dd class="col-7">{{ $run->client_name ?: 'Not set' }}</dd>
                        <dt class="col-5">Business</dt><dd class="col-7">{{ $run->business_name ?: ($run->tenant?->name ?: 'Not set') }}</dd>
                        <dt class="col-5">Tested by</dt><dd class="col-7">{{ $run->tester?->name ?: 'Not set' }}</dd>
                        <dt class="col-5">Approved by</dt><dd class="col-7">{{ $run->approver?->name ?: 'Not approved' }}</dd>
                        <dt class="col-5">Started</dt><dd class="col-7">{{ $run->started_at?->format('d M Y h:i A') ?: 'Not started' }}</dd>
                        <dt class="col-5">Completed</dt><dd class="col-7">{{ $run->completed_at?->format('d M Y h:i A') ?: 'Not completed' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h5 mb-1">Links</h3></div>
                <div class="card-body p-4">
                    <div class="d-grid gap-2">
                        @if($run->website_url)<a class="btn btn-outline-primary" href="{{ $run->website_url }}" target="_blank" rel="noopener">Open Website</a>@endif
                        @if($run->admin_url)<a class="btn btn-outline-primary" href="{{ $run->admin_url }}" target="_blank" rel="noopener">Open Admin</a>@endif
                        @if($run->clientProject)<a class="btn btn-light" href="{{ route('admin.client-projects.show', $run->clientProject) }}">Project Tracker</a>@endif
                        @if($run->tenant && auth()->user()->hasPermission('tenants.view'))<a class="btn btn-light" href="{{ route('admin.tenants.show', $run->tenant) }}">Tenant Demo</a>@endif
                        <a class="btn btn-light" href="{{ $healthRoute }}">System Health Check</a>
                    </div>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h5 mb-1">Final Notes</h3></div>
                <div class="card-body p-4">
                    <div style="white-space: pre-wrap;">{{ $run->final_notes ?: 'No final notes added.' }}</div>
                </div>
            </div>
        </div>
    </div>
@endsection
