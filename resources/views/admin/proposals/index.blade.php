@extends('layouts.admin')

@section('title', 'Proposals')
@section('page-title', 'Proposals / Quotations')

@section('content')
    @php($filtersActive = $search !== '' || $status !== '' || $projectType !== '' || $dateFrom !== '' || $dateTo !== '')

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Client Proposals</h2>
            <p class="text-secondary mb-0">Create sales quotations for website, CMS, software, and maintenance services.</p>
        </div>
        @if(auth()->user()->hasPermission('proposals.create'))
            <a class="btn btn-primary" href="{{ route('admin.proposals.create') }}">
                <i class="bi bi-file-earmark-plus me-1"></i>Create Proposal
            </a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.proposals.index') }}">
                <div class="col-lg-3 col-md-6">
                    <input class="form-control" name="search" value="{{ $search }}" placeholder="Search proposal, client, phone, email">
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\Proposal::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\Proposal::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="project_type">
                        <option value="">All project types</option>
                        @foreach(\App\Models\Proposal::PROJECT_TYPES as $item)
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
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.proposals.index') }}">Clear</a></div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Client</th>
                        <th>Project type</th>
                        <th>Status</th>
                        <th>Validity</th>
                        <th>Created</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($proposals as $proposal)
                        <tr>
                            <td>
                                <a class="fw-semibold" href="{{ route('admin.proposals.show', $proposal) }}">{{ $proposal->proposal_no ?: 'Draft proposal' }}</a>
                                <div class="small text-secondary text-truncate" style="max-width: 18rem;">{{ $proposal->title }}</div>
                            </td>
                            <td>
                                {{ $proposal->client_name }}
                                <div class="small text-secondary">{{ $proposal->client_phone ?: $proposal->client_email ?: $proposal->client_business_name }}</div>
                            </td>
                            <td>{{ $proposal->project_type ?: 'Not set' }}</td>
                            <td><span class="badge {{ $proposal->statusBadgeClass() }}">{{ \App\Models\Proposal::label($proposal->status) }}</span></td>
                            <td>{{ $proposal->validity_date?->format('d M Y') ?: 'No date' }}</td>
                            <td>{{ $proposal->created_at?->format('d M Y') }}</td>
                            <td class="text-end">{{ $proposal->currency }} {{ number_format((float) $proposal->total_amount, 2) }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.proposals.show', $proposal) }}">View</a>
                                    @if(auth()->user()->hasPermission('proposals.edit'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.proposals.edit', $proposal) }}">Edit</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('proposals.print'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.proposals.print', $proposal) }}" target="_blank" rel="noopener">Print</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('proposals.create'))
                                        <form method="POST" action="{{ route('admin.proposals.duplicate', $proposal) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Duplicate</button>
                                        </form>
                                    @endif
                                    @if(auth()->user()->hasPermission('proposals.status'))
                                        @if($proposal->status !== 'sent')
                                            <form method="POST" action="{{ route('admin.proposals.mark-sent', $proposal) }}" onsubmit="return confirm('Mark this proposal as sent?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-info" type="submit">Sent</button></form>
                                        @endif
                                        @if($proposal->status !== 'accepted')
                                            <form method="POST" action="{{ route('admin.proposals.mark-accepted', $proposal) }}" onsubmit="return confirm('Mark this proposal as accepted?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-success" type="submit">Accepted</button></form>
                                        @endif
                                        @if($proposal->status !== 'rejected')
                                            <form method="POST" action="{{ route('admin.proposals.mark-rejected', $proposal) }}" onsubmit="return confirm('Mark this proposal as rejected?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-danger" type="submit">Rejected</button></form>
                                        @endif
                                    @endif
                                    @if(auth()->user()->hasPermission('proposals.delete'))
                                        <form method="POST" action="{{ route('admin.proposals.destroy', $proposal) }}" onsubmit="return confirm('Delete this proposal?')">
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
                                {{ $filtersActive ? 'No proposals match the selected filters.' : 'No proposals created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($proposals->hasPages())
            <div class="card-footer py-3">{{ $proposals->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
