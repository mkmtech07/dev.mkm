@extends('layouts.admin')
@section('title', 'Projects and Tasks')
@section('page-title', 'Projects and Tasks')
@section('content')
@include('admin.business.erp.feedback')
<nav aria-label="Project views" class="nav nav-pills mb-3">
    @foreach(['all' => 'Projects', 'assigned' => 'Assigned projects', 'mine' => 'My tasks'] as $key => $label)
        <a class="nav-link {{ $mode === $key ? 'active' : '' }}" @if($mode === $key) aria-current="page" @endif href="{{ route('admin.business.erp.projects', [$tenant, 'view' => $key]) }}">{{ $label }}</a>
    @endforeach
</nav>
<div class="table-responsive">
    <table class="table"><thead><tr><th scope="col">{{ $mode === 'mine' ? 'Task' : 'Project' }}</th><th scope="col">Priority</th><th scope="col">Status</th><th scope="col">Target date</th></tr></thead>
        <tbody>
        @forelse($rows as $item)
            <tr><th scope="row"><a href="{{ route('admin.business.erp.projects.show', $mode === 'mine' ? [$tenant, $item->project_id, 'task' => $item->id] : [$tenant, $item->id]) }}">{{ $mode === 'mine' ? $item->title : $item->code.' · '.$item->name }}</a></th>
                <td>{{ ucfirst($item->priority) }}</td><td>{{ str($item->status)->headline() }}</td><td>{{ $item->due_on ?? $item->target_on }}</td></tr>
        @empty<tr><td colspan="4">No records in this view.</td></tr>@endforelse
        </tbody>
    </table>
</div>
{{ $rows->links() }}
@if($canCreate)
    <details @if($errors->any()) open @endif><summary>Add project</summary>
        <form method="post" class="row g-2 mt-2" action="{{ route('admin.business.erp.projects.store', $tenant) }}">
            @include('admin.business.erp.scope')
            @include('admin.business.erp.fields', ['fields' => [
                'name' => ['Project name', 'text'], 'code' => ['Code (optional)', 'text'], 'description' => ['Description', 'textarea'],
                'manager_id' => ['Project manager membership ID', 'number', $context->membership->id],
                'starts_on' => ['Start date', 'date'], 'target_on' => ['Target date', 'date'], 'priority' => ['Priority', ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'], 'normal'],
                ...($canUseCustomer ? ['customer_id' => ['Customer ID (optional)', 'number']] : []),
                'cost_center_id' => ['Cost center ID (optional)', 'number'], ...($canUseBudget ? ['budget_revision_id' => ['Approved budget revision ID (optional)', 'number']] : []),
            ]])
            <div><button class="btn btn-primary">Create project</button></div>
        </form>
    </details>
@endif
@endsection
