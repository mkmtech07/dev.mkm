@extends('layouts.admin')
@section('page-title', $report ? 'Support reports' : 'Support dashboard')
@section('content')
    @include('admin.business.billing.errors')
    @php($base = 'admin.business.crm.support.')
    @php($viewOptions = ['mine' => 'My assigned tickets', 'unassigned' => 'Unassigned', 'open' => 'Open', 'response' => 'Overdue first response', 'resolution' => 'Overdue resolution', 'overdue' => 'All overdue', 'resolved' => 'Recently resolved', 'escalations' => 'Escalations', 'reopened' => 'Reopened'])
    <div class="d-flex gap-3 align-items-center flex-wrap mb-3">
        <a href="{{ route($base.'index', $tenant) }}">All tickets</a>
        <a href="{{ route($base.'reports', [$tenant, ...$filters]) }}">Support reports</a>
        <a href="{{ route($base.'export', [$tenant, ...$filters]) }}">Export CSV</a>
        @if($enabled)<a class="btn btn-primary" href="{{ route($base.'create', [$tenant, ...request()->only('customer_id')]) }}">Create ticket</a>@endif
    </div>
    <form method="get" class="card content-card p-3 mb-3"><div class="row g-2 align-items-end">
        @if(isset($filters['customer_id']))<input type="hidden" name="customer_id" value="{{ $filters['customer_id'] }}">@endif
        <label class="col-md-3">Search <input class="form-control" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}"></label>
        <label class="col-md-3">From (IST) <input class="form-control" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></label>
        <label class="col-md-3">Through (IST) <input class="form-control" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></label>
        @foreach(['view' => ['Queue', $viewOptions], 'branch_id' => ['Branch', $branches], 'category_id' => ['Category', $categories],
            'assigned_user_id' => ['Assigned user', $users], 'priority' => ['Priority', array_combine(\App\Services\Crm\CrmSales::PRIORITIES, array_map('ucfirst', \App\Services\Crm\CrmSales::PRIORITIES))],
            'status' => ['Status', array_combine(array_keys(\App\Services\Crm\SupportTickets::STATES), array_map(\App\Services\Crm\SupportTickets::label(...), array_keys(\App\Services\Crm\SupportTickets::STATES)))]] as $name => [$label, $items])
            <label class="col-md-3">{{ $label }} <select class="form-select" name="{{ $name }}"><option value="">All</option>
                @foreach($items as $id => $item)<option value="{{ $id }}" @selected(($filters[$name] ?? null) == $id)>{{ $item }}</option>@endforeach
            </select></label>
        @endforeach
        <div class="col-md-3"><button class="btn btn-outline-primary">Apply filters</button></div>
    </div></form>
    <div class="row g-2 mb-3">
        @foreach(['open' => ['Open', $totals->open_total], 'unassigned' => ['Unassigned', $totals->unassigned], 'response' => ['Overdue first response', $totals->overdue_response],
            'resolution' => ['Overdue resolution', $totals->overdue_resolution], 'resolved' => ['Resolved in the last seven days', $totals->recently_resolved]] as $view => [$name, $value])
            <div class="col-6 col-lg"><div class="card content-card p-2 h-100"><a href="{{ route($base.'index', [$tenant, ...$filters, 'view' => $view]) }}">{{ $name }}</a><strong>{{ $value }}</strong></div></div>
        @endforeach
    </div>
    @if($report)
        <div class="card content-card p-3 mb-3">
            <h2 class="h5">SLA performance</h2>
            <dl class="row mb-0">
                <dt class="col-sm-6">First response within SLA</dt><dd class="col-sm-6">{{ $totals->response_observed ? $totals->response_met.' / '.$totals->response_observed.' ('.number_format(100 * $totals->response_met / $totals->response_observed, 1).'%)' : '—' }}</dd>
                <dt class="col-sm-6">Resolution within SLA</dt><dd class="col-sm-6">{{ $totals->resolution_observed ? $totals->resolution_met.' / '.$totals->resolution_observed.' ('.number_format(100 * $totals->resolution_met / $totals->resolution_observed, 1).'%)' : '—' }}</dd>
                <dt class="col-sm-6">Average first response (minutes)</dt><dd class="col-sm-6">{{ $totals->average_response !== null ? number_format($totals->average_response, 1) : '—' }}</dd>
                <dt class="col-sm-6">Average resolution (minutes)</dt><dd class="col-sm-6">{{ $totals->average_resolution !== null ? number_format($totals->average_resolution, 1) : '—' }}</dd>
            </dl>
        </div>
        <div class="row g-3 mb-3">
            @foreach($groups as $label => $items)
                <section class="col-md-4"><div class="card content-card p-3 h-100"><h2 class="h6">By {{ strtolower($label) }}</h2><ul class="mb-0">
                    @forelse($items as $item)<li>{{ $label === 'Status' ? \App\Services\Crm\SupportTickets::label($item->name) : ($item->name ?? 'Unassigned') }} · {{ $item->total }}</li>
                    @empty<li>No matching tickets</li>@endforelse
                </ul></div></section>
            @endforeach
        </div>
    @endif
    <div class="card content-card p-3"><div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Ticket</th><th>Status</th><th>Category</th><th>Priority</th><th>Branch</th><th>Assigned user</th><th>Opened (IST)</th></tr></thead>
        <tbody>@forelse($rows as $row)
            <tr><td><a href="{{ route($base.'show', [$tenant, $row->id]) }}">{{ $row->reference }}</a><div class="text-break">{{ $row->subject }}</div></td>
                <td>{{ \App\Services\Crm\SupportTickets::label($row->status) }}</td><td>{{ $row->category }}</td><td>{{ ucfirst($row->priority) }}</td>
                <td>{{ $row->branch }}</td><td>{{ $row->assignee ?? 'Unassigned' }}</td><td>{{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($row->created_at)) }}</td></tr>
        @empty<tr><td colspan="7">No tickets match this view.</td></tr>@endforelse</tbody>
    </table></div>{{ $rows->links() }}</div>
@endsection
