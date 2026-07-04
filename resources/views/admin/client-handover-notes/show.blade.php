@extends('layouts.admin')

@section('title', $note->handover_no)
@section('page-title', 'Client Handover Details')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.client-handover-notes.index') }}">&larr; Handover notes</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $note->handover_no }}</h2>
                <span class="badge {{ $note->statusBadgeClass() }}">{{ \App\Models\ClientHandoverNote::label($note->status) }}</span>
                @if($note->is_public_enabled)<span class="badge text-bg-light">Public link enabled</span>@endif
            </div>
            <p class="text-secondary mb-0 mt-1">{{ $note->project_title }} &middot; {{ $note->client_name }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('client_handover_notes.print'))
                <a class="btn btn-outline-primary" href="{{ route('admin.client-handover-notes.print', $note) }}" target="_blank" rel="noopener">Print / Save as PDF</a>
            @endif
            @if(auth()->user()->hasPermission('client_handover_notes.edit'))
                <a class="btn btn-primary" href="{{ route('admin.client-handover-notes.edit', $note) }}">Edit</a>
            @endif
            @if(auth()->user()->hasPermission('client_handover_notes.create'))
                <form method="POST" action="{{ route('admin.client-handover-notes.duplicate', $note) }}">@csrf<button class="btn btn-outline-secondary" type="submit">Duplicate</button></form>
            @endif
            @if(auth()->user()->hasPermission('client_handover_notes.delete'))
                <form method="POST" action="{{ route('admin.client-handover-notes.destroy', $note) }}" onsubmit="return confirm('Delete this handover note?')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete</button></form>
            @endif
        </div>
    </div>

    @if($latestQaRun)
        <div class="alert alert-light border d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
                <strong>Latest QA:</strong>
                <span class="badge {{ $latestQaRun->statusBadgeClass() }}">{{ \App\Models\QaChecklistRun::label($latestQaRun->status) }}</span>
                <span class="text-secondary">{{ $latestQaRun->run_no }} - {{ $latestQaRun->completionPercent() }}% complete</span>
                @if(in_array($latestQaRun->status, ['passed', 'approved'], true))
                    <span class="badge text-bg-success ms-2">Final QA completed</span>
                @endif
            </div>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.qa-checklist-runs.show', $latestQaRun) }}">Open QA Run</a>
        </div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Status</div><div class="h5 mb-0">{{ \App\Models\ClientHandoverNote::label($note->status) }}</div><div class="small text-secondary mt-2">{{ $note->delivered_at?->format('d M Y') ?: 'Not delivered' }}</div></div></div></div>
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Client</div><div class="h5 mb-0 text-truncate">{{ $note->client_name }}</div><div class="small text-secondary mt-2">{{ $note->client_business_name ?: 'No business name' }}</div></div></div></div>
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Support End</div><div class="h5 mb-0">{{ $note->support_end_date?->format('d M Y') ?: 'Not set' }}</div><div class="small text-secondary mt-2">{{ $note->support_period ?: 'No support period' }}</div></div></div></div>
        <div class="col-md-3"><div class="card content-card"><div class="card-body p-4"><div class="small text-secondary">Website</div><div class="text-truncate">@if($note->website_url)<a href="{{ $note->website_url }}" target="_blank" rel="noopener">{{ $note->website_url }}</a>@else Not set @endif</div><div class="small text-secondary mt-2">{{ $note->domain_name ?: 'No domain recorded' }}</div></div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Client and Project</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Client</dt><dd class="col-sm-8">{{ $note->client_name }}@if($note->client_business_name)<div class="small text-secondary">{{ $note->client_business_name }}</div>@endif</dd>
                        <dt class="col-sm-4">Contact</dt><dd class="col-sm-8">{{ $note->client_phone ?: 'No phone' }}@if($note->client_email)<div><a href="mailto:{{ $note->client_email }}">{{ $note->client_email }}</a></div>@endif</dd>
                        <dt class="col-sm-4">Project title</dt><dd class="col-sm-8">{{ $note->project_title }}</dd>
                        <dt class="col-sm-4">Project type</dt><dd class="col-sm-8">{{ $note->project_type ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Domain / Hosting</dt><dd class="col-sm-8">{{ $note->domain_name ?: 'No domain' }}@if($note->hosting_provider)<div class="small text-secondary">{{ $note->hosting_provider }}</div>@endif</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Delivery Links and Admin Access</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        @foreach(['website_url' => 'Website URL', 'demo_url' => 'Demo URL', 'final_url' => 'Final URL', 'admin_url' => 'Admin URL'] as $field => $label)
                            <dt class="col-sm-4">{{ $label }}</dt>
                            <dd class="col-sm-8">@if($note->{$field})<a href="{{ $note->{$field} }}" target="_blank" rel="noopener">{{ $note->{$field} }}</a>@else Not set @endif</dd>
                        @endforeach
                        <dt class="col-sm-4">Admin username</dt><dd class="col-sm-8">{{ $note->admin_username ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Admin email</dt><dd class="col-sm-8">{{ $note->admin_email ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Password note</dt><dd class="col-sm-8"><div style="white-space: pre-wrap;">{{ $note->password_note ?: 'Password has been shared separately for security reasons.' }}</div>@if($note->password_sent_separately)<span class="badge text-bg-light mt-2">Password sent separately</span>@endif</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Delivered Features</h3></div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        @forelse($note->delivered_features ?: [] as $feature)
                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="fw-semibold">{{ data_get($feature, 'name', $feature) }}</div>
                                    @if(data_get($feature, 'note'))<div class="small text-secondary mt-1">{{ data_get($feature, 'note') }}</div>@endif
                                </div>
                            </div>
                        @empty
                            <div class="col-12 text-secondary">No delivered features recorded.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Instructions</h3></div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        @foreach([
                            'login_instructions' => 'Login Instructions',
                            'content_update_instructions' => 'Content Update Instructions',
                            'backup_instructions' => 'Backup Instructions',
                            'maintenance_terms' => 'Maintenance Terms',
                        ] as $field => $label)
                            <div class="col-md-6">
                                <h4 class="h6">{{ $label }}</h4>
                                <div class="text-secondary" style="white-space: pre-wrap;">{{ $note->{$field} ?: 'Not added.' }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Payment, Pending Items, and Final Notes</h3></div>
                <div class="card-body p-4">
                    <h4 class="h6">Payment Summary</h4>
                    <div class="text-secondary mb-4" style="white-space: pre-wrap;">{{ $note->payment_summary ?: 'No payment summary added.' }}</div>
                    <h4 class="h6">Pending Items</h4>
                    @if($note->pending_items)
                        <ul class="text-secondary">
                            @foreach($note->pending_items as $item)<li>{{ $item }}</li>@endforeach
                        </ul>
                    @else
                        <p class="text-secondary">No pending items recorded.</p>
                    @endif
                    <h4 class="h6 mt-4">Final Notes</h4>
                    <div class="text-secondary" style="white-space: pre-wrap;">{{ $note->final_notes ?: 'No final notes added.' }}</div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            @if(auth()->user()->hasPermission('client_handover_notes.status'))
                <div class="card content-card mb-4">
                    <div class="card-header"><h3 class="h6 mb-0">Quick Status</h3></div>
                    <div class="card-body p-4 d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.client-handover-notes.mark-ready', $note) }}" onsubmit="return confirm('Mark this handover note as ready?')">@csrf @method('PATCH')<button class="btn btn-outline-info" type="submit">Mark ready</button></form>
                        <form method="POST" action="{{ route('admin.client-handover-notes.mark-delivered', $note) }}" onsubmit="return confirm('Mark this handover note as delivered?')">@csrf @method('PATCH')<button class="btn btn-outline-primary" type="submit">Mark delivered</button></form>
                        <form method="POST" action="{{ route('admin.client-handover-notes.mark-accepted', $note) }}" onsubmit="return confirm('Mark this handover note as accepted by client?')">@csrf @method('PATCH')<button class="btn btn-outline-success" type="submit">Mark accepted</button></form>
                    </div>
                </div>
            @endif

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Support / Maintenance</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Period</dt><dd class="col-7">{{ $note->support_period ?: 'Not set' }}</dd>
                        <dt class="col-5">Start</dt><dd class="col-7">{{ $note->support_start_date?->format('d M Y') ?: 'Not set' }}</dd>
                        <dt class="col-5">End</dt><dd class="col-7">{{ $note->support_end_date?->format('d M Y') ?: 'Not set' }}</dd>
                        <dt class="col-5">Plan</dt><dd class="col-7 mb-0">{{ $note->maintenance_plan ?: 'Not set' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Delivered Pages</h3></div>
                <div class="card-body p-4">
                    @if($note->delivered_pages)
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($note->delivered_pages as $page)<span class="badge text-bg-light border">{{ $page }}</span>@endforeach
                        </div>
                    @else
                        <div class="text-secondary">No delivered pages recorded.</div>
                    @endif
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Client Responsibilities</h3></div>
                <div class="card-body p-4">
                    @if($note->client_responsibilities)
                        <ul class="mb-0">
                            @foreach($note->client_responsibilities as $item)<li>{{ $item }}</li>@endforeach
                        </ul>
                    @else
                        <div class="text-secondary">No client responsibilities recorded.</div>
                    @endif
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Security Notes</h3></div>
                <div class="card-body p-4">
                    <div style="white-space: pre-wrap;">{{ $note->security_notes ?: 'No security notes added.' }}</div>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Public Link</h3></div>
                <div class="card-body p-4">
                    @if($note->publicUrl())
                        <label class="form-label" for="public_url">Secure URL</label>
                        <input class="form-control mb-3" id="public_url" value="{{ $note->publicUrl() }}" readonly>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-outline-primary" href="{{ $note->publicUrl() }}" target="_blank" rel="noopener">Open public view</a>
                            @if(auth()->user()->hasPermission('client_handover_notes.public_link'))
                                <form method="POST" action="{{ route('admin.client-handover-notes.regenerate-token', $note) }}" onsubmit="return confirm('Regenerate this public link? The old link will stop working.')">@csrf @method('PATCH')<button class="btn btn-outline-secondary" type="submit">Regenerate</button></form>
                                <form method="POST" action="{{ route('admin.client-handover-notes.toggle-public', $note) }}" onsubmit="return confirm('Disable public sharing?')">@csrf @method('PATCH')<button class="btn btn-outline-danger" type="submit">Disable</button></form>
                            @endif
                        </div>
                    @else
                        <p class="text-secondary">Public sharing is disabled for this handover note.</p>
                        @if(auth()->user()->hasPermission('client_handover_notes.public_link'))
                            <form method="POST" action="{{ route('admin.client-handover-notes.toggle-public', $note) }}">@csrf @method('PATCH')<button class="btn btn-outline-primary" type="submit">Enable sharing</button></form>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">References</h3></div>
                <div class="card-body p-4">
                    <dl class="mb-0">
                        <dt class="small text-secondary fw-normal">Project</dt><dd class="mb-3">@if($note->clientProject)<a href="{{ route('admin.client-projects.show', $note->clientProject) }}">{{ $note->clientProject->project_no ?: $note->clientProject->project_title }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Proposal</dt><dd class="mb-3">@if($note->proposal)<a href="{{ route('admin.proposals.show', $note->proposal) }}">{{ $note->proposal->proposal_no ?: $note->proposal->title }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Requirement</dt><dd class="mb-3">@if($note->clientRequirement)<a href="{{ route('admin.client-requirements.show', $note->clientRequirement) }}">{{ $note->clientRequirement->requirement_no ?: $note->clientRequirement->client_name }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Package</dt><dd class="mb-3">{{ $note->servicePackage?->name ?: 'Not attached' }}</dd>
                        <dt class="small text-secondary fw-normal">Created by</dt><dd class="mb-0">{{ $note->creator?->name ?: 'System' }} on {{ $note->created_at?->format('d M Y, h:i A') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
