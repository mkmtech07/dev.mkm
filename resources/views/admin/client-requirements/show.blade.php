@extends('layouts.admin')

@section('title', $requirement->requirement_no)
@section('page-title', 'Requirement Details')

@section('content')
    @php
        $list = fn ($items) => collect($items ?: [])->filter()->values();
        $socialLinks = collect($requirement->social_links ?: [])->filter();
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.client-requirements.index') }}">&larr; Client requirements</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $requirement->requirement_no }}</h2>
                <span class="badge {{ $requirement->statusBadgeClass() }}">{{ \App\Models\ClientRequirement::label($requirement->status) }}</span>
                @if($requirement->publicUrl())<span class="badge text-bg-light">Public link enabled</span>@endif
            </div>
            <p class="text-secondary mb-0 mt-1">{{ $requirement->client_name }}{{ $requirement->client_business_name ? ' - '.$requirement->client_business_name : '' }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($requirement->publicUrl())
                <a class="btn btn-outline-primary" href="{{ $requirement->publicUrl() }}" target="_blank" rel="noopener">Open public form</a>
                <button class="btn btn-outline-secondary" type="button" data-copy-link data-copy-value="{{ $requirement->publicUrl() }}">Copy link</button>
            @elseif(auth()->user()->hasPermission('client_requirements.edit'))
                <form method="POST" action="{{ route('admin.client-requirements.copy-link', $requirement) }}">@csrf<button class="btn btn-outline-primary" type="submit">Generate link</button></form>
            @endif
            <a class="btn btn-outline-primary" href="{{ route('admin.client-requirements.print', $requirement) }}" target="_blank" rel="noopener">Print summary</a>
            @if(auth()->user()->hasPermission('client_projects.create'))
                <a class="btn btn-outline-primary" href="{{ route('admin.client-projects.create', ['client_requirement_id' => $requirement->id]) }}">Create Project</a>
            @endif
            @if(auth()->user()->hasPermission('client_requirements.edit'))
                <a class="btn btn-primary" href="{{ route('admin.client-requirements.edit', $requirement) }}">Edit</a>
            @endif
            @if(auth()->user()->hasPermission('client_requirements.delete'))
                <form method="POST" action="{{ route('admin.client-requirements.destroy', $requirement) }}" onsubmit="return confirm('Delete this requirement form?')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete</button></form>
            @endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Client and Project</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Client</dt><dd class="col-sm-8">{{ $requirement->client_name }}@if($requirement->client_business_name)<div class="small text-secondary">{{ $requirement->client_business_name }}</div>@endif</dd>
                        <dt class="col-sm-4">Contact</dt><dd class="col-sm-8">{{ $requirement->client_phone ?: 'No phone' }}@if($requirement->client_email)<div><a href="mailto:{{ $requirement->client_email }}">{{ $requirement->client_email }}</a></div>@endif</dd>
                        <dt class="col-sm-4">Business type</dt><dd class="col-sm-8">{{ $requirement->business_type ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Project type</dt><dd class="col-sm-8">{{ $requirement->project_type ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Package</dt><dd class="col-sm-8">{{ $requirement->package_name ?: ($requirement->servicePackage?->name ?: 'Not attached') }}</dd>
                        <dt class="col-sm-4">Budget</dt><dd class="col-sm-8">{{ $requirement->project_budget ?: 'Not specified' }}</dd>
                        <dt class="col-sm-4">Timeline</dt><dd class="col-sm-8 mb-0">{{ $requirement->expected_timeline ?: 'Not specified' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Business Details</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Business name</dt><dd class="col-sm-8">{{ $requirement->business_name ?: 'Not submitted' }}</dd>
                        <dt class="col-sm-4">Description</dt><dd class="col-sm-8"><div style="white-space: pre-wrap;">{{ $requirement->business_description ?: 'Not submitted' }}</div></dd>
                        <dt class="col-sm-4">Address</dt><dd class="col-sm-8"><div style="white-space: pre-wrap;">{{ $requirement->business_address ?: 'Not submitted' }}</div></dd>
                        <dt class="col-sm-4">Phone / WhatsApp</dt><dd class="col-sm-8">{{ $requirement->business_phone ?: 'No phone' }}@if($requirement->business_whatsapp)<div class="small text-secondary">WhatsApp: {{ $requirement->business_whatsapp }}</div>@endif</dd>
                        <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $requirement->business_email ?: 'Not submitted' }}</dd>
                        <dt class="col-sm-4">Website</dt><dd class="col-sm-8">@if($requirement->business_website)<a href="{{ $requirement->business_website }}" target="_blank" rel="noopener">{{ $requirement->business_website }}</a>@else Not submitted @endif</dd>
                        <dt class="col-sm-4">Map link</dt><dd class="col-sm-8 mb-0">@if($requirement->google_map_link)<a href="{{ $requirement->google_map_link }}" target="_blank" rel="noopener">Open map</a>@else Not submitted @endif</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Branding Preferences</h3></div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6"><h4 class="h6">Preferred colors</h4>@forelse($list($requirement->preferred_colors) as $item)<span class="badge text-bg-light border me-1 mb-1">{{ $item }}</span>@empty<div class="text-secondary">Not submitted</div>@endforelse</div>
                        <div class="col-md-6"><h4 class="h6">Design style</h4><div>{{ $requirement->design_style ?: 'Not submitted' }}</div></div>
                        <div class="col-md-6"><h4 class="h6">Reference websites</h4>@forelse($list($requirement->reference_websites) as $item)<div class="text-break"><a href="{{ $item }}" target="_blank" rel="noopener">{{ $item }}</a></div>@empty<div class="text-secondary">Not submitted</div>@endforelse</div>
                        <div class="col-md-6"><h4 class="h6">Logo notes</h4><div class="text-secondary" style="white-space: pre-wrap;">{{ $requirement->logo_notes ?: 'Not submitted' }}</div></div>
                    </div>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Website Content</h3></div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6"><h4 class="h6">Required pages</h4>@forelse($list($requirement->required_pages) as $item)<span class="badge text-bg-light border me-1 mb-1">{{ $item }}</span>@empty<div class="text-secondary">Not submitted</div>@endforelse</div>
                        <div class="col-md-6"><h4 class="h6">Special features</h4>@forelse($list($requirement->special_features) as $item)<span class="badge text-bg-light border me-1 mb-1">{{ $item }}</span>@empty<div class="text-secondary">Not submitted</div>@endforelse</div>
                        <div class="col-md-6"><h4 class="h6">Services</h4>@forelse($list($requirement->services_list) as $item)<div class="mb-2">{{ $item }}</div>@empty<div class="text-secondary">Not submitted</div>@endforelse</div>
                        <div class="col-md-6"><h4 class="h6">Product categories</h4>@forelse($list($requirement->product_categories) as $item)<div class="mb-2">{{ $item }}</div>@empty<div class="text-secondary">Not submitted</div>@endforelse</div>
                        <div class="col-12"><h4 class="h6">Content notes</h4><div class="text-secondary" style="white-space: pre-wrap;">{{ $requirement->content_notes ?: 'Not submitted' }}</div></div>
                    </div>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Files</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>File</th><th>Type</th><th>Size</th><th>Uploaded</th><th class="text-end">Action</th></tr></thead>
                        <tbody>
                            @forelse($requirement->files as $file)
                                <tr>
                                    <td class="text-break">{{ $file->original_name ?: basename($file->file_path) }}<div class="small text-secondary">{{ $file->mime_type ?: 'Unknown MIME' }}</div></td>
                                    <td>{{ \App\Models\ClientRequirement::label($file->file_type) }}</td>
                                    <td>{{ $file->formattedSize() }}</td>
                                    <td>{{ $file->uploaded_by_client ? 'Client' : 'Admin' }}<div class="small text-secondary">{{ $file->created_at?->format('d M Y, h:i A') }}</div></td>
                                    <td class="text-end">
                                        @if(auth()->user()->hasPermission('client_requirements.files'))
                                            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.client-requirements.files.download', [$requirement, $file]) }}">Download</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-secondary" colspan="5">No files uploaded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            @if(auth()->user()->hasPermission('client_requirements.status'))
                <div class="card content-card mb-4">
                    <div class="card-header"><h3 class="h6 mb-0">Quick Status</h3></div>
                    <div class="card-body p-4 d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.client-requirements.mark-reviewed', $requirement) }}" onsubmit="return confirm('Mark this requirement as reviewed?')">@csrf @method('PATCH')<button class="btn btn-outline-info" type="submit">Mark reviewed</button></form>
                        <form method="POST" action="{{ route('admin.client-requirements.mark-completed', $requirement) }}" onsubmit="return confirm('Mark this requirement as completed?')">@csrf @method('PATCH')<button class="btn btn-outline-success" type="submit">Mark completed</button></form>
                    </div>
                </div>
            @endif

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Public Link</h3></div>
                <div class="card-body p-4">
                    @if($requirement->publicUrl())
                        <label class="form-label" for="requirement_public_link">Share URL</label>
                        <input class="form-control mb-3" id="requirement_public_link" value="{{ $requirement->publicUrl() }}" readonly>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-outline-primary" type="button" data-copy-link data-copy-value="{{ $requirement->publicUrl() }}">Copy link</button>
                            @if(auth()->user()->hasPermission('client_requirements.edit'))
                                <form method="POST" action="{{ route('admin.client-requirements.toggle-public', $requirement) }}">@csrf @method('PATCH')<button class="btn btn-outline-danger" type="submit">Disable</button></form>
                            @endif
                        </div>
                    @else
                        <p class="text-secondary">Public sharing is disabled or not generated.</p>
                        @if(auth()->user()->hasPermission('client_requirements.edit'))
                            <form method="POST" action="{{ route('admin.client-requirements.copy-link', $requirement) }}">@csrf<button class="btn btn-outline-primary" type="submit">Generate link</button></form>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Domain and Hosting</h3></div>
                <div class="card-body p-4">
                    <dl class="mb-0">
                        <dt class="small text-secondary fw-normal">Domain status</dt><dd class="mb-3">{{ $requirement->domain_status ?: 'Not submitted' }}</dd>
                        <dt class="small text-secondary fw-normal">Domain name</dt><dd class="mb-3">{{ $requirement->domain_name ?: 'Not submitted' }}</dd>
                        <dt class="small text-secondary fw-normal">Hosting status</dt><dd class="mb-3">{{ $requirement->hosting_status ?: 'Not submitted' }}</dd>
                        <dt class="small text-secondary fw-normal">Hosting provider</dt><dd class="mb-3">{{ $requirement->hosting_provider ?: 'Not submitted' }}</dd>
                        <dt class="small text-secondary fw-normal">Existing website</dt><dd class="mb-3">@if($requirement->existing_website_url)<a href="{{ $requirement->existing_website_url }}" target="_blank" rel="noopener">{{ $requirement->existing_website_url }}</a>@else Not submitted @endif</dd>
                        <dt class="small text-secondary fw-normal">Access notes</dt><dd class="mb-0"><div style="white-space: pre-wrap;">{{ $requirement->admin_access_notes ?: 'Not submitted' }}</div></dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Social Links</h3></div>
                <div class="card-body p-4">
                    @forelse($socialLinks as $label => $url)
                        <div class="mb-2"><span class="small text-secondary">{{ \App\Models\ClientRequirement::label($label) }}:</span> <span class="text-break">{{ $url }}</span></div>
                    @empty
                        <div class="text-secondary">Not submitted</div>
                    @endforelse
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">References</h3></div>
                <div class="card-body p-4">
                    <dl class="mb-0">
                        <dt class="small text-secondary fw-normal">Lead</dt><dd class="mb-3">@if($requirement->lead)<a href="{{ route('admin.leads.show', $requirement->lead) }}">{{ $requirement->lead->name }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Proposal</dt><dd class="mb-3">@if($requirement->proposal)<a href="{{ route('admin.proposals.show', $requirement->proposal) }}">{{ $requirement->proposal->proposal_no ?: $requirement->proposal->title }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Package</dt><dd class="mb-3">{{ $requirement->servicePackage?->name ?: 'Not attached' }}</dd>
                        <dt class="small text-secondary fw-normal">Tenant</dt><dd class="mb-3">{{ $requirement->tenant?->name ?: 'Not attached' }}</dd>
                        <dt class="small text-secondary fw-normal">Created by</dt><dd class="mb-0">{{ $requirement->creator?->name ?: 'System' }} on {{ $requirement->created_at?->format('d M Y, h:i A') }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Status Timeline</h3></div>
                <div class="card-body p-4">
                    <div class="mb-3"><span class="badge text-bg-light">Created</span><div class="small text-secondary mt-1">{{ $requirement->created_at?->format('d M Y, h:i A') }}</div></div>
                    @if($requirement->submitted_at)<div class="mb-3"><span class="badge text-bg-warning">Submitted</span><div class="small text-secondary mt-1">{{ $requirement->submitted_at->format('d M Y, h:i A') }}</div></div>@endif
                    @if($requirement->reviewed_at)<div class="mb-3"><span class="badge text-bg-primary">Reviewed</span><div class="small text-secondary mt-1">{{ $requirement->reviewed_at->format('d M Y, h:i A') }}</div></div>@endif
                    @if($requirement->completed_at)<div><span class="badge text-bg-success">Completed</span><div class="small text-secondary mt-1">{{ $requirement->completed_at->format('d M Y, h:i A') }}</div></div>@endif
                </div>
            </div>
        </div>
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
