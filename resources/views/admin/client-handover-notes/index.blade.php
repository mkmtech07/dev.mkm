@extends('layouts.admin')

@section('title', 'Handover Notes')
@section('page-title', 'Client Handover Notes')

@section('content')
    @php($filtersActive = $search !== '' || $status !== '' || $projectType !== '' || $dateFrom !== '' || $dateTo !== '')

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Project Handover Documents</h2>
            <p class="text-secondary mb-0">Prepare final website, CMS, or software handover notes for clients.</p>
        </div>
        @if(auth()->user()->hasPermission('client_handover_notes.create'))
            <a class="btn btn-primary" href="{{ route('admin.client-handover-notes.create') }}">
                <i class="bi bi-file-earmark-plus me-1"></i>Create Handover Note
            </a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.client-handover-notes.index') }}">
                <div class="col-lg-3 col-md-6">
                    <input class="form-control" name="search" value="{{ $search }}" placeholder="Search handover, client, project, URL">
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\ClientHandoverNote::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\ClientHandoverNote::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <input class="form-control" name="project_type" value="{{ $projectType }}" placeholder="Project type">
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
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.client-handover-notes.index') }}">Clear</a></div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Handover</th>
                        <th>Client</th>
                        <th>Project</th>
                        <th>Website</th>
                        <th>Status</th>
                        <th>Delivered</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($notes as $handover)
                        <tr>
                            <td>
                                <a class="fw-semibold" href="{{ route('admin.client-handover-notes.show', $handover) }}">{{ $handover->handover_no ?: 'Draft handover' }}</a>
                                @if($handover->is_public_enabled)<div class="small text-success">Public link enabled</div>@endif
                            </td>
                            <td>
                                {{ $handover->client_name }}
                                <div class="small text-secondary">{{ $handover->client_business_name ?: ($handover->client_email ?: $handover->client_phone) }}</div>
                            </td>
                            <td>
                                <div class="text-truncate" style="max-width: 17rem;">{{ $handover->project_title }}</div>
                                <div class="small text-secondary">{{ $handover->project_type ?: 'No project type' }}</div>
                            </td>
                            <td class="text-truncate" style="max-width: 14rem;">
                                @if($handover->website_url)
                                    <a href="{{ $handover->website_url }}" target="_blank" rel="noopener">{{ $handover->website_url }}</a>
                                @elseif($handover->final_url)
                                    <a href="{{ $handover->final_url }}" target="_blank" rel="noopener">{{ $handover->final_url }}</a>
                                @else
                                    <span class="text-secondary">Not set</span>
                                @endif
                            </td>
                            <td><span class="badge {{ $handover->statusBadgeClass() }}">{{ \App\Models\ClientHandoverNote::label($handover->status) }}</span></td>
                            <td>{{ $handover->delivered_at?->format('d M Y') ?: 'Not delivered' }}</td>
                            <td>{{ $handover->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.client-handover-notes.show', $handover) }}">View</a>
                                    @if(auth()->user()->hasPermission('client_handover_notes.edit'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.client-handover-notes.edit', $handover) }}">Edit</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('client_handover_notes.print'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.client-handover-notes.print', $handover) }}" target="_blank" rel="noopener">Print</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('client_handover_notes.create'))
                                        <form method="POST" action="{{ route('admin.client-handover-notes.duplicate', $handover) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Duplicate</button>
                                        </form>
                                    @endif
                                    @if(auth()->user()->hasPermission('client_handover_notes.status'))
                                        @if($handover->status !== 'ready')
                                            <form method="POST" action="{{ route('admin.client-handover-notes.mark-ready', $handover) }}" onsubmit="return confirm('Mark this handover note as ready?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-info" type="submit">Ready</button></form>
                                        @endif
                                        @if($handover->status !== 'delivered')
                                            <form method="POST" action="{{ route('admin.client-handover-notes.mark-delivered', $handover) }}" onsubmit="return confirm('Mark this handover note as delivered?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-primary" type="submit">Delivered</button></form>
                                        @endif
                                        @if($handover->status !== 'accepted')
                                            <form method="POST" action="{{ route('admin.client-handover-notes.mark-accepted', $handover) }}" onsubmit="return confirm('Mark this handover note as accepted by client?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-success" type="submit">Accepted</button></form>
                                        @endif
                                    @endif
                                    @if(auth()->user()->hasPermission('client_handover_notes.delete'))
                                        <form method="POST" action="{{ route('admin.client-handover-notes.destroy', $handover) }}" onsubmit="return confirm('Delete this handover note?')">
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
                            <td class="py-5 text-center text-secondary" colspan="8">
                                {{ $filtersActive ? 'No handover notes match the selected filters.' : 'No client handover notes created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($notes->hasPages())
            <div class="card-footer py-3">{{ $notes->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
