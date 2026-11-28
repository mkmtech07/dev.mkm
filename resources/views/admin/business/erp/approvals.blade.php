@extends('layouts.admin')
@section('title', 'Approval Inbox')
@section('page-title', 'Approval Inbox')
@section('content')
@include('admin.business.billing.errors')
@if(session('success'))<p class="alert alert-success" role="status">{{ session('success') }}</p>@endif
<form method="get" class="card content-card p-3 mb-3">
    <div class="row g-3 align-items-end">
        <div class="col-sm-3">
            <label class="form-label" for="approval-view">Queue</label>
            <select class="form-select" id="approval-view" name="view">
                <option value="pending" @selected(!$history)>Awaiting review</option>
                <option value="history" @selected($history)>Approval history</option>
            </select>
        </div>
        <div class="col-sm-4">
            <label class="form-label" for="approval-kind">Workflow</label>
            <select class="form-select" id="approval-kind" name="kind">
                <option value="">All authorized workflows</option>
                @foreach($kinds as $key => $label)<option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label" for="approval-branch">Branch</label>
            <select class="form-select" id="approval-branch" name="branch">
                <option value="">Current workspace scope</option>
                @foreach($branches as $id => $name)<option value="{{ $id }}" @selected($branch === $id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-auto"><button class="btn btn-primary">Filter</button></div>
    </div>
</form>
<div class="table-responsive">
    <table class="table align-middle">
        <thead><tr><th scope="col">Workflow and reference</th><th scope="col">Branch</th><th scope="col">State</th>
            <th scope="col">{{ $history ? 'Decision recorded' : 'Age' }}</th><th scope="col">Payment due</th><th scope="col">Review</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            @php
                $link = match ($row->kind) {
                    'leave' => route('admin.business.hr.leave', [$tenant, 'status' => $row->status]),
                    'attendance' => route('admin.business.hr.attendance.corrections', [$tenant, 'status' => $row->status]),
                    'expense' => route('admin.business.expenses.show', [$tenant, 'expense', $row->id]),
                    'payroll' => route('admin.business.payroll.run', [$tenant, $row->id]),
                    'financing' => route('admin.business.payroll.financing', [$tenant, $row->id]),
                    'budget' => route('admin.business.erp.budgets.show', [$tenant, $row->id]),
                    'depreciation' => route('admin.business.erp.depreciation.show', [$tenant, $row->id]),
                    'purchase' => route('admin.business.purchases.documents.show', [$tenant, 'orders', $row->id]),
                    'requisition' => route('admin.business.erp.requisitions.show', [$tenant, $row->id]),
                    'pos_discount' => route('admin.business.pos.approvals.index', $tenant),
                };
            @endphp
            <tr>
                <th scope="row"><a href="{{ $link }}">{{ $kinds[$row->kind] }} #{{ $row->id }}</a></th>
                <td>{{ $row->branch_name ?? 'Business-wide' }}</td>
                <td>{{ \Illuminate\Support\Str::headline($row->status) }}</td>
                <td>{{ $history ? $row->decided_at : ($row->opened_at ? \Illuminate\Support\Carbon::parse($row->opened_at)->diffForHumans() : 'Unavailable') }}</td>
                <td>{{ $row->due_on ?? '—' }}</td>
                <td>
                    @if($history)
                        {{ $row->note ?? 'See source history' }}
                    @elseif(in_array($row->kind, ['leave', 'attendance', 'budget'], true))
                        <details>
                            <summary>Record a decision</summary>
                            <form method="post" class="mt-2" action="{{ route('admin.business.erp.approvals.decide', [$tenant, $row->kind, $row->id]) }}">
                                @csrf
                                <input type="hidden" name="scope_id" value="{{ $context->branch?->id ?? 0 }}">
                                <label for="reason-{{ $row->kind }}-{{ $row->id }}" class="form-label">Decision reason</label>
                                <textarea class="form-control mb-2" id="reason-{{ $row->kind }}-{{ $row->id }}" required name="reason" maxlength="500"></textarea>
                                <button class="btn btn-sm btn-primary" name="decision" value="approved">Approve</button>
                                <button class="btn btn-sm btn-outline-danger" name="decision" value="rejected">Reject</button>
                            </form>
                        </details>
                    @elseif($row->kind === 'pos_discount' && $context->branch)
                        <form method="post" action="{{ route('admin.business.erp.approvals.decide', [$tenant, $row->kind, $row->id]) }}">
                            @include('admin.business.erp.scope')
                            <button class="btn btn-sm btn-primary" name="decision" value="approved">Approve quoted discount</button>
                        </form>
                    @else
                        <a href="{{ $link }}">Review source</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6">No records match these filters.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $rows->links() }}
@if($stockAdjustments)
    <p><a href="{{ route('admin.business.inventory.adjustments.index', $tenant) }}">Review stock adjustments in Inventory</a></p>
@endif
@endsection
