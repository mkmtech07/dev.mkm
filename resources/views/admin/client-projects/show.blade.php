@extends('layouts.admin')

@section('title', $project->project_no)
@section('page-title', 'Project Delivery Details')

@section('content')
    @php
        $money = fn ($value) => $value === null ? 'Not set' : 'INR '.number_format((float) $value, 2);
        $taskPercent = $project->taskCompletionPercent();
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.client-projects.index') }}">&larr; Project delivery</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $project->project_no }}</h2>
                <span class="badge {{ $project->stageBadgeClass() }}">{{ \App\Models\ClientProject::label($project->current_stage) }}</span>
                <span class="badge {{ $project->statusBadgeClass() }}">{{ \App\Models\ClientProject::label($project->status) }}</span>
            </div>
            <p class="text-secondary mb-0 mt-1">{{ $project->project_title }} &middot; {{ $project->client_name }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('qa_runs.create'))
                <a class="btn btn-outline-warning" href="{{ route('admin.qa-checklist-runs.create', ['client_project_id' => $project->id]) }}">Create QA Checklist</a>
            @endif
            @if(auth()->user()->hasPermission('portfolios.create') && $project->status === 'completed')
                <a class="btn btn-outline-success" href="{{ route('admin.portfolios.create', ['client_project_id' => $project->id]) }}">Create Portfolio Case Study</a>
            @endif
            @if($latestHandoverNote && auth()->user()->hasPermission('client_handover_notes.view'))
                <a class="btn btn-outline-success" href="{{ route('admin.client-handover-notes.show', $latestHandoverNote) }}">Open Handover Note</a>
            @elseif(auth()->user()->hasPermission('client_handover_notes.create') && in_array($project->status, ['completed'], true))
                <a class="btn btn-outline-success" href="{{ route('admin.client-handover-notes.create', ['client_project_id' => $project->id]) }}">Create Handover Note</a>
            @endif
            @if(auth()->user()->hasPermission('client_projects.print'))
                <a class="btn btn-outline-primary" href="{{ route('admin.client-projects.print', $project) }}" target="_blank" rel="noopener">Print summary</a>
            @endif
            @if(auth()->user()->hasPermission('client_projects.edit'))
                <a class="btn btn-primary" href="{{ route('admin.client-projects.edit', $project) }}">Edit</a>
            @endif
            @if(auth()->user()->hasPermission('client_projects.delete'))
                <form method="POST" action="{{ route('admin.client-projects.destroy', $project) }}" onsubmit="return confirm('Delete this project tracker?')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete</button></form>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><strong>Please check the form errors.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if($latestQaRun)
        <div class="alert alert-light border d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
                <strong>Latest QA:</strong>
                <span class="badge {{ $latestQaRun->statusBadgeClass() }}">{{ \App\Models\QaChecklistRun::label($latestQaRun->status) }}</span>
                <span class="text-secondary">{{ $latestQaRun->run_no }} - {{ $latestQaRun->completionPercent() }}% complete</span>
            </div>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.qa-checklist-runs.show', $latestQaRun) }}">Open QA Run</a>
        </div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Task completion</div><div class="h3 mb-2">{{ $taskPercent }}%</div><div class="progress" style="height: 7px;"><div class="progress-bar" style="width: {{ $taskPercent }}%;"></div></div></div></div></div>
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Expected delivery</div><div class="h5 mb-0">{{ $project->expected_delivery_date?->format('d M Y') ?: 'Not set' }}</div><div class="small text-secondary mt-2">{{ $project->priority ? \App\Models\ClientProject::label($project->priority).' priority' : 'No priority' }}</div></div></div></div>
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Payment status</div><div class="h5 mb-0">{{ \App\Models\ClientProject::label($project->payment_status) }}</div><div class="small text-secondary mt-2">Due {{ $money($project->due_amount) }}</div></div></div></div>
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Delivery URL</div><div class="text-truncate">@if($project->final_url)<a href="{{ $project->final_url }}" target="_blank" rel="noopener">{{ $project->final_url }}</a>@elseif($project->demo_url)<a href="{{ $project->demo_url }}" target="_blank" rel="noopener">{{ $project->demo_url }}</a>@else Not set @endif</div><div class="small text-secondary mt-2">{{ $project->domain_name ?: 'No domain recorded' }}</div></div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Client and Project</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Client</dt><dd class="col-sm-8">{{ $project->client_name }}@if($project->client_business_name)<div class="small text-secondary">{{ $project->client_business_name }}</div>@endif</dd>
                        <dt class="col-sm-4">Contact</dt><dd class="col-sm-8">{{ $project->client_phone ?: 'No phone' }}@if($project->client_email)<div><a href="mailto:{{ $project->client_email }}">{{ $project->client_email }}</a></div>@endif</dd>
                        <dt class="col-sm-4">Project type</dt><dd class="col-sm-8">{{ $project->project_type ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Package</dt><dd class="col-sm-8">{{ $project->package_name ?: ($project->servicePackage?->name ?: 'Not attached') }}</dd>
                        <dt class="col-sm-4">Summary</dt><dd class="col-sm-8 mb-0"><div style="white-space: pre-wrap;">{{ $project->project_summary ?: 'No project summary.' }}</div></dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header d-flex flex-column flex-md-row justify-content-between gap-2">
                    <div>
                        <h3 class="h6 mb-1">Delivery Checklist</h3>
                        <p class="small text-secondary mb-0">{{ $project->tasks->where('status', 'completed')->count() }} of {{ $project->tasks->count() }} tasks completed</p>
                    </div>
                    <span class="badge text-bg-light align-self-start">{{ $taskPercent }}%</span>
                </div>
                <div class="card-body p-4">
                    @forelse($project->tasks as $task)
                        <div class="{{ $loop->last ? '' : 'border-bottom pb-4 mb-4' }}">
                            <form method="POST" action="{{ route('admin.client-projects.update-task', [$project, $task]) }}">
                                @csrf
                                @method('PATCH')
                                <div class="row g-2 align-items-end">
                                    <div class="col-lg-4">
                                        <label class="form-label small" for="task_title_{{ $task->id }}">Task</label>
                                        <input class="form-control form-control-sm" id="task_title_{{ $task->id }}" name="title" value="{{ old('title', $task->title) }}" required>
                                    </div>
                                    <div class="col-lg-2 col-md-4">
                                        <label class="form-label small" for="task_stage_{{ $task->id }}">Stage</label>
                                        <select class="form-select form-select-sm" id="task_stage_{{ $task->id }}" name="stage">
                                            <option value="">No stage</option>
                                            @foreach(\App\Models\ClientProject::STAGES as $stage)
                                                <option value="{{ $stage }}" @selected($task->stage === $stage)>{{ \App\Models\ClientProject::label($stage) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-2 col-md-4">
                                        <label class="form-label small" for="task_status_{{ $task->id }}">Status</label>
                                        <select class="form-select form-select-sm" id="task_status_{{ $task->id }}" name="status">
                                            @foreach(\App\Models\ClientProjectTask::STATUSES as $status)
                                                <option value="{{ $status }}" @selected($task->status === $status)>{{ \App\Models\ClientProjectTask::label($status) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-2 col-md-4">
                                        <label class="form-label small" for="task_due_{{ $task->id }}">Due</label>
                                        <input class="form-control form-control-sm" id="task_due_{{ $task->id }}" name="due_date" type="date" value="{{ $task->due_date?->format('Y-m-d') }}">
                                    </div>
                                    <div class="col-lg-2 col-md-6">
                                        <label class="form-label small" for="task_assigned_{{ $task->id }}">Assigned</label>
                                        <select class="form-select form-select-sm" id="task_assigned_{{ $task->id }}" name="assigned_to">
                                            <option value="">Unassigned</option>
                                            @foreach($users as $user)
                                                <option value="{{ $user->id }}" @selected($task->assigned_to === $user->id)>{{ $user->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small" for="task_description_{{ $task->id }}">Description</label>
                                        <textarea class="form-control form-control-sm" id="task_description_{{ $task->id }}" name="description" rows="2">{{ $task->description }}</textarea>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small" for="task_sort_{{ $task->id }}">Sort</label>
                                        <input class="form-control form-control-sm" id="task_sort_{{ $task->id }}" name="sort_order" type="number" value="{{ $task->sort_order }}">
                                    </div>
                                    <div class="col-md-9 d-flex justify-content-md-end gap-2">
                                        @if($task->completed_at)<span class="small text-secondary align-self-center">Completed {{ $task->completed_at->format('d M Y') }}</span>@endif
                                        @if(auth()->user()->hasPermission('client_projects.tasks'))
                                            <button class="btn btn-sm btn-outline-primary" type="submit">Save task</button>
                                        @endif
                                    </div>
                                </div>
                            </form>
                            @if(auth()->user()->hasPermission('client_projects.tasks'))
                                <form class="mt-2" method="POST" action="{{ route('admin.client-projects.delete-task', [$project, $task]) }}" onsubmit="return confirm('Delete this task?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger p-0" type="submit">Delete task</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="text-center text-secondary py-4">No tasks added yet.</div>
                    @endforelse
                </div>
            </div>

            @if(auth()->user()->hasPermission('client_projects.tasks'))
                <div class="card content-card mb-4">
                    <div class="card-header"><h3 class="h6 mb-0">Add Task</h3></div>
                    <div class="card-body p-4">
                        <form method="POST" action="{{ route('admin.client-projects.add-task', $project) }}">
                            @csrf
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label" for="title">Task title</label>
                                    <input class="form-control" id="title" name="title" required maxlength="255">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="task_status">Status</label>
                                    <select class="form-select" id="task_status" name="status">
                                        @foreach(\App\Models\ClientProjectTask::STATUSES as $status)
                                            <option value="{{ $status }}">{{ \App\Models\ClientProjectTask::label($status) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="task_stage">Stage</label>
                                    <select class="form-select" id="task_stage" name="stage">
                                        <option value="">No stage</option>
                                        @foreach(\App\Models\ClientProject::STAGES as $stage)
                                            <option value="{{ $stage }}" @selected($project->current_stage === $stage)>{{ \App\Models\ClientProject::label($stage) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="assigned_to">Assigned to</label>
                                    <select class="form-select" id="assigned_to" name="assigned_to">
                                        <option value="">Unassigned</option>
                                        @foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="due_date">Due date</label>
                                    <input class="form-control" id="due_date" name="due_date" type="date">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="description">Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="sort_order">Sort order</label>
                                    <input class="form-control" id="sort_order" name="sort_order" type="number" value="{{ $project->tasks->count() + 1 }}">
                                </div>
                                <div class="col-12"><button class="btn btn-primary" type="submit">Add Task</button></div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Delivery Links and Notes</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Demo URL</dt><dd class="col-sm-8">@if($project->demo_url)<a href="{{ $project->demo_url }}" target="_blank" rel="noopener">{{ $project->demo_url }}</a>@else Not set @endif</dd>
                        <dt class="col-sm-4">Final URL</dt><dd class="col-sm-8">@if($project->final_url)<a href="{{ $project->final_url }}" target="_blank" rel="noopener">{{ $project->final_url }}</a>@else Not set @endif</dd>
                        <dt class="col-sm-4">Admin URL</dt><dd class="col-sm-8">@if($project->admin_url)<a href="{{ $project->admin_url }}" target="_blank" rel="noopener">{{ $project->admin_url }}</a>@else Not set @endif</dd>
                        <dt class="col-sm-4">Domain / Hosting</dt><dd class="col-sm-8">{{ $project->domain_name ?: 'No domain' }}@if($project->hosting_provider)<div class="small text-secondary">{{ $project->hosting_provider }}</div>@endif</dd>
                        <dt class="col-sm-4">Maintenance</dt><dd class="col-sm-8">{{ $project->maintenance_start_date?->format('d M Y') ?: 'Not started' }} @if($project->maintenance_end_date) to {{ $project->maintenance_end_date->format('d M Y') }} @endif</dd>
                        <dt class="col-sm-4">Internal notes</dt><dd class="col-sm-8"><div style="white-space: pre-wrap;">{{ $project->internal_notes ?: 'No internal notes.' }}</div></dd>
                        <dt class="col-sm-4">Client notes</dt><dd class="col-sm-8 mb-0"><div style="white-space: pre-wrap;">{{ $project->client_notes ?: 'No client notes.' }}</div></dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            @if(auth()->user()->hasPermission('client_projects.status'))
                <div class="card content-card mb-4">
                    <div class="card-header"><h3 class="h6 mb-0">Quick Stage</h3></div>
                    <div class="card-body p-4">
                        <form method="POST" action="{{ route('admin.client-projects.change-stage', $project) }}">
                            @csrf
                            @method('PATCH')
                            <label class="form-label" for="stage">Move to stage</label>
                            <select class="form-select mb-3" id="stage" name="stage">
                                @foreach(\App\Models\ClientProject::STAGES as $stage)
                                    <option value="{{ $stage }}" @selected($project->current_stage === $stage)>{{ \App\Models\ClientProject::label($stage) }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="stage_note">Stage note</label>
                            <textarea class="form-control mb-3" id="stage_note" name="stage_note" rows="3"></textarea>
                            <button class="btn btn-outline-primary" type="submit">Update Stage</button>
                        </form>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <form method="POST" action="{{ route('admin.client-projects.mark-completed', $project) }}" onsubmit="return confirm('Mark this project as completed?')">@csrf @method('PATCH')<button class="btn btn-outline-success" type="submit">Mark completed</button></form>
                            <form method="POST" action="{{ route('admin.client-projects.cancel', $project) }}" onsubmit="return confirm('Cancel this project?')">@csrf @method('PATCH')<button class="btn btn-outline-danger" type="submit">Cancel</button></form>
                        </div>
                    </div>
                </div>
            @endif

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Payment</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-6 fw-normal text-secondary">Total</dt><dd class="col-6 text-end">{{ $money($project->total_amount) }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Advance</dt><dd class="col-6 text-end">{{ $money($project->advance_amount) }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Paid</dt><dd class="col-6 text-end">{{ $money($project->paid_amount) }}</dd>
                        <dt class="col-6">Due</dt><dd class="col-6 text-end fw-semibold">{{ $money($project->due_amount) }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Status</dt><dd class="col-6 text-end mb-0"><span class="badge {{ $project->paymentBadgeClass() }}">{{ \App\Models\ClientProject::label($project->payment_status) }}</span></dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">References</h3></div>
                <div class="card-body p-4">
                    <dl class="mb-0">
                        <dt class="small text-secondary fw-normal">Lead</dt><dd class="mb-3">@if($project->lead)<a href="{{ route('admin.leads.show', $project->lead) }}">{{ $project->lead->name }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Proposal</dt><dd class="mb-3">@if($project->proposal)<a href="{{ route('admin.proposals.show', $project->proposal) }}">{{ $project->proposal->proposal_no ?: $project->proposal->title }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Requirement</dt><dd class="mb-3">@if($project->clientRequirement)<a href="{{ route('admin.client-requirements.show', $project->clientRequirement) }}">{{ $project->clientRequirement->requirement_no ?: $project->clientRequirement->client_name }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Handover Note</dt><dd class="mb-3">@if($latestHandoverNote)<a href="{{ route('admin.client-handover-notes.show', $latestHandoverNote) }}">{{ $latestHandoverNote->handover_no ?: $latestHandoverNote->project_title }}</a>@elseif(auth()->user()->hasPermission('client_handover_notes.create') && $project->status === 'completed')<a href="{{ route('admin.client-handover-notes.create', ['client_project_id' => $project->id]) }}">Create handover note</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Package</dt><dd class="mb-3">{{ $project->servicePackage?->name ?: 'Not attached' }}</dd>
                        <dt class="small text-secondary fw-normal">Tenant</dt><dd class="mb-3">{{ $project->tenant?->name ?: 'Not attached' }}</dd>
                        <dt class="small text-secondary fw-normal">Created by</dt><dd class="mb-0">{{ $project->creator?->name ?: 'System' }} on {{ $project->created_at?->format('d M Y, h:i A') }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Notes</h3></div>
                <div class="card-body p-4">
                    @if(auth()->user()->hasPermission('client_projects.notes'))
                        <form class="mb-4" method="POST" action="{{ route('admin.client-projects.add-note', $project) }}">
                            @csrf
                            <label class="form-label" for="note_type">Note type</label>
                            <select class="form-select mb-3" id="note_type" name="note_type">
                                @foreach(\App\Models\ClientProjectNote::TYPES as $type)
                                    <option value="{{ $type }}">{{ \App\Models\ClientProjectNote::label($type) }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="note">Note</label>
                            <textarea class="form-control mb-3" id="note" name="note" rows="4" required></textarea>
                            <button class="btn btn-outline-primary" type="submit">Add Note</button>
                        </form>
                    @endif

                    @forelse($project->notes as $note)
                        <div class="{{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="badge text-bg-light">{{ \App\Models\ClientProjectNote::label($note->note_type) }}</span>
                                <span class="small text-secondary">{{ $note->created_at?->format('d M Y, h:i A') }}</span>
                            </div>
                            <div class="small text-secondary mt-1">{{ $note->creator?->name ?: 'System' }}</div>
                            <div class="mt-2" style="white-space: pre-wrap;">{{ $note->note }}</div>
                            @if(auth()->user()->hasPermission('client_projects.notes'))
                                <form class="mt-2" method="POST" action="{{ route('admin.client-projects.delete-note', [$project, $note]) }}" onsubmit="return confirm('Delete this note?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0" type="submit">Delete note</button></form>
                            @endif
                        </div>
                    @empty
                        <div class="text-secondary">No project notes yet.</div>
                    @endforelse
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Stage Timeline</h3></div>
                <div class="card-body p-4">
                    @forelse($project->stageLogs as $log)
                        <div class="{{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                            <div class="fw-semibold">{{ $log->from_stage ? \App\Models\ClientProject::label($log->from_stage).' to ' : '' }}{{ \App\Models\ClientProject::label($log->to_stage) }}</div>
                            <div class="small text-secondary">{{ $log->changer?->name ?: 'System' }} &middot; {{ $log->created_at?->format('d M Y, h:i A') }}</div>
                            @if($log->note)<div class="mt-2" style="white-space: pre-wrap;">{{ $log->note }}</div>@endif
                        </div>
                    @empty
                        <div class="text-secondary">No stage changes recorded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
