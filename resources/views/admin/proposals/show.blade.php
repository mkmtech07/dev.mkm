@extends('layouts.admin')

@section('title', $proposal->proposal_no)
@section('page-title', 'Proposal Details')

@section('content')
    @php($money = fn ($value) => ($proposal->currency ?: 'INR').' '.number_format((float) $value, 2))

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.proposals.index') }}">&larr; Proposals</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $proposal->proposal_no }}</h2>
                <span class="badge {{ $proposal->statusBadgeClass() }}">{{ \App\Models\Proposal::label($proposal->status) }}</span>
                @if($proposal->is_public)<span class="badge text-bg-light">Public sharing on</span>@endif
            </div>
            <p class="text-secondary mb-0 mt-1">{{ $proposal->title }} &middot; {{ $proposal->client_name }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('follow_up_templates.use'))
                <a class="btn btn-outline-success" href="{{ route('admin.proposals.follow-up', $proposal) }}">Follow-up Message</a>
            @endif
            @if(auth()->user()->hasPermission('client_requirements.create'))
                <a class="btn btn-outline-primary" href="{{ route('admin.client-requirements.create', ['proposal_id' => $proposal->id]) }}">Create Requirement Form</a>
            @endif
            @if(auth()->user()->hasPermission('client_projects.create') && $proposal->status === 'accepted')
                <a class="btn btn-outline-primary" href="{{ route('admin.client-projects.create', ['proposal_id' => $proposal->id]) }}">Create Project</a>
            @endif
            @if(auth()->user()->hasPermission('proposals.print'))
                <a class="btn btn-outline-primary" href="{{ route('admin.proposals.print', $proposal) }}" target="_blank" rel="noopener">Print / Save as PDF</a>
            @endif
            @if(auth()->user()->hasPermission('proposals.edit'))
                <a class="btn btn-primary" href="{{ route('admin.proposals.edit', $proposal) }}">Edit</a>
            @endif
            @if(auth()->user()->hasPermission('proposals.create'))
                <form method="POST" action="{{ route('admin.proposals.duplicate', $proposal) }}">@csrf<button class="btn btn-outline-secondary" type="submit">Duplicate</button></form>
            @endif
            @if(auth()->user()->hasPermission('proposals.delete'))
                <form method="POST" action="{{ route('admin.proposals.destroy', $proposal) }}" onsubmit="return confirm('Delete this proposal?')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete</button></form>
            @endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Client and project</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Client</dt><dd class="col-sm-8">{{ $proposal->client_name }}@if($proposal->client_business_name)<div class="small text-secondary">{{ $proposal->client_business_name }}</div>@endif</dd>
                        <dt class="col-sm-4">Contact</dt><dd class="col-sm-8">{{ $proposal->client_phone ?: 'No phone' }}@if($proposal->client_email)<div><a href="mailto:{{ $proposal->client_email }}">{{ $proposal->client_email }}</a></div>@endif</dd>
                        <dt class="col-sm-4">Address</dt><dd class="col-sm-8"><div style="white-space: pre-wrap;">{{ $proposal->client_address ?: 'No address.' }}</div></dd>
                        <dt class="col-sm-4">Project type</dt><dd class="col-sm-8">{{ $proposal->project_type ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Timeline</dt><dd class="col-sm-8">{{ $proposal->timeline ?: 'Not set' }}</dd>
                        <dt class="col-sm-4">Validity date</dt><dd class="col-sm-8">{{ $proposal->validity_date?->format('d M Y') ?: 'No validity date' }}</dd>
                        <dt class="col-sm-4">Summary</dt><dd class="col-sm-8 mb-0"><div style="white-space: pre-wrap;">{{ $proposal->short_summary ?: 'No summary.' }}</div></dd>
                    </dl>
                </div>
            </div>

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Proposal items</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Unit</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            @foreach($proposal->items as $item)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $item->title }}</div>
                                        @if($item->description)<div class="small text-secondary" style="white-space: pre-wrap;">{{ $item->description }}</div>@endif
                                        @if($item->features)
                                            <ul class="small text-secondary mt-2 mb-0 ps-3">
                                                @foreach($item->features as $feature)
                                                    <li>{{ $feature }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $item->quantity }}</td>
                                    <td class="text-end">{{ $money($item->unit_price) }}</td>
                                    <td class="text-end">{{ $money($item->total_price) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Terms and notes</h3></div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6"><h4 class="h6">Payment terms</h4><div class="text-secondary" style="white-space: pre-wrap;">{{ $proposal->payment_terms ?: 'No payment terms.' }}</div></div>
                        <div class="col-md-6"><h4 class="h6">Support terms</h4><div class="text-secondary" style="white-space: pre-wrap;">{{ $proposal->support_terms ?: 'No support terms.' }}</div></div>
                        <div class="col-md-6"><h4 class="h6">Terms & conditions</h4><div class="text-secondary" style="white-space: pre-wrap;">{{ $proposal->terms_conditions ?: 'No terms.' }}</div></div>
                        <div class="col-md-6"><h4 class="h6">Notes</h4><div class="text-secondary" style="white-space: pre-wrap;">{{ $proposal->notes ?: 'No notes.' }}</div></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Amounts</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-6 fw-normal text-secondary">Subtotal</dt><dd class="col-6 text-end">{{ $money($proposal->subtotal) }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Discount</dt><dd class="col-6 text-end">{{ $money($proposal->discount_amount) }}</dd>
                        <dt class="col-6 fw-normal text-secondary">{{ $proposal->tax_type ?: 'Tax' }} {{ (float) $proposal->tax_percent > 0 ? '('.number_format((float) $proposal->tax_percent, 2).'%)' : '' }}</dt><dd class="col-6 text-end">{{ $money($proposal->tax_amount) }}</dd>
                        <dt class="col-6">Total</dt><dd class="col-6 text-end fw-semibold">{{ $money($proposal->total_amount) }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Advance</dt><dd class="col-6 text-end">{{ $proposal->advance_amount === null ? 'Not set' : $money($proposal->advance_amount) }}</dd>
                        <dt class="col-6">Due</dt><dd class="col-6 text-end fw-semibold mb-0">{{ $money($proposal->due_amount) }}</dd>
                    </dl>
                </div>
            </div>

            @if(auth()->user()->hasPermission('proposals.status'))
                <div class="card content-card mb-4">
                    <div class="card-header"><h3 class="h6 mb-0">Quick status</h3></div>
                    <div class="card-body p-4 d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.proposals.mark-sent', $proposal) }}" onsubmit="return confirm('Mark this proposal as sent?')">@csrf @method('PATCH')<button class="btn btn-outline-info" type="submit">Mark sent</button></form>
                        <form method="POST" action="{{ route('admin.proposals.mark-accepted', $proposal) }}" onsubmit="return confirm('Mark this proposal as accepted?')">@csrf @method('PATCH')<button class="btn btn-outline-success" type="submit">Mark accepted</button></form>
                        <form method="POST" action="{{ route('admin.proposals.mark-rejected', $proposal) }}" onsubmit="return confirm('Mark this proposal as rejected?')">@csrf @method('PATCH')<button class="btn btn-outline-danger" type="submit">Mark rejected</button></form>
                    </div>
                </div>
            @endif

            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Public share link</h3></div>
                <div class="card-body p-4">
                    @if($proposal->publicUrl())
                        <label class="form-label" for="share_url">Share URL</label>
                        <input class="form-control mb-3" id="share_url" value="{{ $proposal->publicUrl() }}" readonly>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-outline-primary" href="{{ $proposal->publicUrl() }}" target="_blank" rel="noopener">Open public view</a>
                            @if(auth()->user()->hasPermission('proposals.edit'))
                                <form method="POST" action="{{ route('admin.proposals.regenerate-token', $proposal) }}" onsubmit="return confirm('Regenerate this share link? The old link will stop working.')">@csrf @method('PATCH')<button class="btn btn-outline-secondary" type="submit">Regenerate</button></form>
                                <form method="POST" action="{{ route('admin.proposals.toggle-public', $proposal) }}" onsubmit="return confirm('Disable public sharing?')">@csrf @method('PATCH')<button class="btn btn-outline-danger" type="submit">Disable</button></form>
                            @endif
                        </div>
                    @else
                        <p class="text-secondary">Public sharing is disabled for this proposal.</p>
                        @if(auth()->user()->hasPermission('proposals.edit'))
                            <form method="POST" action="{{ route('admin.proposals.toggle-public', $proposal) }}">@csrf @method('PATCH')<button class="btn btn-outline-primary" type="submit">Enable sharing</button></form>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">References</h3></div>
                <div class="card-body p-4">
                    <dl class="mb-0">
                        <dt class="small text-secondary fw-normal">Lead</dt>
                        <dd class="mb-3">@if($proposal->lead)<a href="{{ route('admin.leads.show', $proposal->lead) }}">{{ $proposal->lead->name }}</a>@else Not attached @endif</dd>
                        <dt class="small text-secondary fw-normal">Tenant</dt>
                        <dd class="mb-3">{{ $proposal->tenant?->name ?: 'Not attached' }}</dd>
                        <dt class="small text-secondary fw-normal">Created by</dt>
                        <dd class="mb-0">{{ $proposal->creator?->name ?: 'System' }} on {{ $proposal->created_at?->format('d M Y, h:i A') }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
