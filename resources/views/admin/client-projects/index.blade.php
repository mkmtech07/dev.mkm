@extends('layouts.admin')

@section('title', 'Project Delivery')
@section('page-title', 'Project Delivery')

@section('content')
    @php($filtersActive = $search !== '' || $status !== '' || $stage !== '' || $priority !== '' || $paymentStatus !== '' || $dateFrom !== '' || $dateTo !== '' || $dueFilter !== '')

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Delivery Tracker</h2>
            <p class="text-secondary mb-0">Track website/service delivery from lead acceptance through final handover.</p>
        </div>
        @if(auth()->user()->hasPermission('client_projects.create'))
            <a class="btn btn-primary" href="{{ route('admin.client-projects.create') }}">
                <i class="bi bi-kanban me-1"></i>Create Project
            </a>
        @endif
    </div>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.client-projects.index') }}">
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <input class="form-control" name="search" value="{{ $search }}" placeholder="Search project, client, phone">
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <select class="form-select" name="stage">
                        <option value="">All stages</option>
                        @foreach(\App\Models\ClientProject::STAGES as $item)
                            <option value="{{ $item }}" @selected($stage === $item)>{{ \App\Models\ClientProject::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\ClientProject::STATUSES as $item)
                            <option value="{{ $item }}" @selected($status === $item)>{{ \App\Models\ClientProject::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <select class="form-select" name="payment_status">
                        <option value="">All payments</option>
                        @foreach(\App\Models\ClientProject::PAYMENT_STATUSES as $item)
                            <option value="{{ $item }}" @selected($paymentStatus === $item)>{{ \App\Models\ClientProject::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <select class="form-select" name="priority">
                        <option value="">All priorities</option>
                        @foreach(\App\Models\ClientProject::PRIORITIES as $item)
                            <option value="{{ $item }}" @selected($priority === $item)>{{ \App\Models\ClientProject::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-4 col-md-6">
                    <select class="form-select" name="due">
                        <option value="">All due states</option>
                        <option value="due_soon" @selected($dueFilter === 'due_soon')>Due in 7 days</option>
                        <option value="overdue" @selected($dueFilter === 'overdue')>Overdue</option>
                        <option value="pending_payment" @selected($dueFilter === 'pending_payment')>Pending payment</option>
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
                    <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.client-projects.index') }}">Clear</a></div>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>Client</th>
                        <th>Stage</th>
                        <th>Delivery</th>
                        <th>Tasks</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($projects as $project)
                        @php($percent = $project->tasks_count > 0 ? (int) round($project->completed_tasks_count * 100 / $project->tasks_count) : 0)
                        <tr>
                            <td>
                                <a class="fw-semibold" href="{{ route('admin.client-projects.show', $project) }}">{{ $project->project_no ?: 'Draft project' }}</a>
                                <div class="small text-secondary">{{ $project->project_title }}</div>
                                @if($project->proposal)<div class="small text-secondary">Proposal: {{ $project->proposal->proposal_no ?: $project->proposal->title }}</div>@endif
                            </td>
                            <td>
                                {{ $project->client_name }}
                                <div class="small text-secondary">{{ $project->client_business_name ?: ($project->client_phone ?: $project->client_email) }}</div>
                            </td>
                            <td>
                                <span class="badge {{ $project->stageBadgeClass() }}">{{ \App\Models\ClientProject::label($project->current_stage) }}</span>
                                <div class="small text-secondary mt-1"><span class="badge {{ $project->priorityBadgeClass() }}">{{ \App\Models\ClientProject::label($project->priority) }}</span></div>
                            </td>
                            <td>
                                {{ $project->expected_delivery_date?->format('d M Y') ?: 'No date' }}
                                @if($project->expected_delivery_date && $project->status === 'active' && $project->expected_delivery_date->isPast())
                                    <div class="small text-danger">Overdue</div>
                                @endif
                            </td>
                            <td>
                                <div class="small">{{ $project->completed_tasks_count }}/{{ $project->tasks_count }} completed</div>
                                <div class="progress mt-1" style="height: 6px;"><div class="progress-bar" style="width: {{ $percent }}%;"></div></div>
                            </td>
                            <td>
                                <span class="badge {{ $project->paymentBadgeClass() }}">{{ \App\Models\ClientProject::label($project->payment_status) }}</span>
                                <div class="small text-secondary mt-1">Due: INR {{ number_format((float) $project->due_amount, 2) }}</div>
                            </td>
                            <td><span class="badge {{ $project->statusBadgeClass() }}">{{ \App\Models\ClientProject::label($project->status) }}</span></td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.client-projects.show', $project) }}">View</a>
                                    @if(auth()->user()->hasPermission('client_projects.edit'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.client-projects.edit', $project) }}">Edit</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('client_projects.print'))
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.client-projects.print', $project) }}" target="_blank" rel="noopener">Print</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('client_projects.delete'))
                                        <form method="POST" action="{{ route('admin.client-projects.destroy', $project) }}" onsubmit="return confirm('Delete this project tracker?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="py-5 text-center text-secondary" colspan="8">
                                {{ $filtersActive ? 'No projects match the selected filters.' : 'No project delivery records created yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($projects->hasPages())
            <div class="card-footer py-3">{{ $projects->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
