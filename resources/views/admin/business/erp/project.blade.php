@extends('layouts.admin')
@section('title', $project->name)
@section('page-title', $project->name)
@section('content')
@include('admin.business.erp.feedback')
<a href="{{ route('admin.business.erp.projects', $tenant) }}">Projects and Tasks</a>
<p class="mt-2">{{ $project->code }} · {{ str($project->status)->headline() }} · {{ ucfirst($project->priority) }} priority</p>
<p>{{ $project->description }}</p>
<p>{{ $project->starts_on }} to {{ $project->target_on }} · Progress {{ $progress }}% @if($project->completed_on) · Completed {{ $project->completed_on }} @endif</p>
<p>@if($canSeeCustomer && $project->customer_id) Customer #{{ $project->customer_id }} · @endif @if($project->cost_center_id) Cost center #{{ $project->cost_center_id }} @endif</p>
@php($editable = $canManage && !in_array($project->status, ['completed','cancelled'], true))
@if($editable)
    <form class="d-flex flex-wrap align-items-end gap-2 mb-3" method="post" action="{{ route('admin.business.erp.projects.change', [$tenant, $project->id, 'status']) }}">
        @include('admin.business.erp.scope')
        <label>Move project to <select class="form-select" name="status">@foreach(\App\Services\Erp\Projects::PROJECT_STATES[$project->status] as $state)<option value="{{ $state }}">{{ str($state)->headline() }}</option>@endforeach</select></label>
        <button class="btn btn-outline-primary">Update project</button>
    </form>
@endif
@if($task)
    <section class="card content-card p-3 mb-3">
        <a href="{{ route('admin.business.erp.projects.show', [$tenant, $project->id, 'view' => request('view')]) }}">Back to project</a>
        <h2 class="h5 mt-2">{{ $task->title }}</h2>
        <p>{{ $task->description }}</p>
        <p>{{ str($task->status)->headline() }} · {{ $task->starts_on }} to {{ $task->due_on }} · {{ $task->progress }}%
            @if($task->effort_minutes) · {{ $task->effort_minutes }} estimated minutes @endif
            @if($task->completed_on) · Completed {{ $task->completed_on }} @endif
        </p>
        @if($canSeeActivity && $task->crm_activity_id)
            <p><a href="{{ route('admin.business.crm.activity.show', [$tenant, $task->crm_activity_id]) }}">Open linked CRM activity</a></p>
        @endif
        @if($editable && !in_array($task->status, ['done','cancelled'], true))
            <div class="d-flex flex-wrap gap-3">
                <form method="post" action="{{ route('admin.business.erp.projects.task', [$tenant, $project->id, $task->id, 'dependency']) }}">
                    @include('admin.business.erp.scope')
                    <label>Prerequisite task ID <input class="form-control" name="requires_id" type="number" required min="1"></label>
                    <button class="btn btn-outline-primary">Add dependency</button>
                </form>
                <form method="post" action="{{ route('admin.business.erp.projects.task', [$tenant, $project->id, $task->id, 'reassign']) }}">
                    @include('admin.business.erp.scope')
                    <label>Team member <select class="form-select" name="assignee_id">@foreach($members as $member)<option value="{{ $member->id }}" @selected($member->id === $task->assignee_id)>{{ $member->name }}</option>@endforeach</select></label>
                    <button class="btn btn-outline-primary">Reassign</button>
                </form>
                @if($canSeeActivity)
                    <form method="post" action="{{ route('admin.business.erp.projects.task', [$tenant, $project->id, $task->id, 'crm']) }}">
                        @include('admin.business.erp.scope')
                        <label>Existing CRM activity ID <input class="form-control" name="activity_id" type="number" required min="1"></label>
                        <button class="btn btn-outline-primary">Link CRM activity</button>
                    </form>
                @endif
            </div>
        @endif
    </section>
@endif
<section class="mb-3">
    <h2 class="h5">Tasks</h2>
    <nav aria-label="Task views" class="nav nav-pills mb-2">
        @foreach(['list' => 'List', 'board' => 'Board'] as $view => $label)
            <a class="nav-link {{ request('view', 'list') === $view ? 'active' : '' }}" @if(request('view', 'list') === $view) aria-current="page" @endif href="{{ route('admin.business.erp.projects.show', [$tenant, $project->id, 'view' => $view]) }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if(request('view') === 'board')
        <div class="row g-3">
            @foreach($rows as $status => $items)
                <section class="col-lg-4"><h3 class="h6">{{ str($status)->headline() }}</h3><ul class="list-group">
                    @forelse($items as $row) @include('admin.business.erp.task-row') @empty <li class="list-group-item">No tasks.</li> @endforelse
                </ul>{{ $items->links() }}</section>
            @endforeach
        </div>
    @else
        <ul class="list-group">@forelse($rows as $row) @include('admin.business.erp.task-row') @empty <li class="list-group-item">No tasks.</li> @endforelse</ul>
        {{ $rows->links() }}
    @endif
</section>
<div class="row g-3">
    <section class="col-lg-6">
        <h2 class="h5">Milestones</h2>
        <ul>@forelse($milestones as $milestone)<li>{{ $milestone->name }} (#{{ $milestone->id }}) · {{ $milestone->due_on }} · {{ (int) round($milestoneProgress[$milestone->id] ?? 0) }}%</li>@empty<li>No milestones.</li>@endforelse</ul>
        {{ $milestones->links() }}
        @if($editable)
            <details><summary>Add milestone</summary>
                <form method="post" class="row g-2 my-2" action="{{ route('admin.business.erp.projects.change', [$tenant, $project->id, 'milestone']) }}">
                    @include('admin.business.erp.scope')
                    @include('admin.business.erp.fields', ['fields' => ['name' => ['Milestone name', 'text'], 'due_on' => ['Due date', 'date']]])
                    <div><button class="btn btn-primary">Save milestone</button></div>
                </form>
            </details>
            <details><summary>Add task</summary>
                <form method="post" class="row g-2 my-2" action="{{ route('admin.business.erp.projects.change', [$tenant, $project->id, 'task']) }}">
                    @include('admin.business.erp.scope')
                    @include('admin.business.erp.fields', ['fields' => [
                        'title' => ['Title', 'text'], 'description' => ['Description', 'textarea'],
                        'assignee_id' => ['Assignee', $members->pluck('name','id')->all()],
                        'starts_on' => ['Start date', 'date', $project->starts_on], 'due_on' => ['Due date', 'date', $project->target_on],
                        'priority' => ['Priority', ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'], 'normal'],
                        'effort_minutes' => ['Estimated minutes (optional)', 'number'], 'milestone_id' => ['Milestone ID (optional)', 'number'],
                    ]])
                    <div><button class="btn btn-primary">Create task</button></div>
                </form>
            </details>
        @endif
    </section>
    <section class="col-lg-6">
        <h2 class="h5">Team</h2>
        <ul>@foreach($members as $member)<li>{{ $member->name }} (#{{ $member->id }}) @if($member->id === $project->manager_id) · Project manager @endif</li>@endforeach</ul>
        @if($editable)
            @foreach(['assign' => 'Add member', 'remove' => 'Remove member'] as $action => $label)
                <form method="post" class="mb-2" action="{{ route('admin.business.erp.projects.change', [$tenant, $project->id, $action]) }}">
                    @include('admin.business.erp.scope')
                    <label>Workspace membership ID <input class="form-control" type="number" name="membership_id" required min="1"></label>
                    <button class="btn btn-outline-primary">{{ $label }}</button>
                </form>
            @endforeach
        @endif
    </section>
    <section class="col-lg-6">
        <h2 class="h5">{{ $task ? 'Task comments' : 'Project comments' }}</h2>
        <ul>@forelse($comments as $comment)<li>{{ $comment->body }} <small>· {{ $comment->created_at }}</small></li>@empty<li>No comments.</li>@endforelse</ul>
        {{ $comments->links() }}
        <form method="post" action="{{ route('admin.business.erp.projects.change', [$tenant, $project->id, 'comment']) }}">
            @include('admin.business.erp.scope')
            @if($task)<input type="hidden" name="task_id" value="{{ $task->id }}">@endif
            <label class="d-block">Comment <textarea class="form-control" name="body" required maxlength="5000"></textarea></label>
            <button class="btn btn-outline-primary mt-2">Add comment</button>
        </form>
    </section>
    <section class="col-lg-6">
        @include('admin.business.erp.documents', ['attachmentUrl' => route('admin.business.erp.projects.change', [$tenant, $project->id, 'attach'])])
    </section>
    @if($canFinance)
        <section class="col-lg-6">
            <h2 class="h5">Project finances</h2>
            <p>Costs include explicitly attributed Accounting lines. The full project cost may be higher.</p>
            <dl>@foreach($financial as $metric => $value)<dt>{{ str($metric)->replace('_minor', ' (paise)')->headline() }}</dt><dd>{{ $value }}</dd>@endforeach</dl>
            @if($financialSources)
                <form method="post" class="row g-2" action="{{ route('admin.business.erp.projects.change', [$tenant, $project->id, 'link']) }}">
                    @include('admin.business.erp.scope')
                    @include('admin.business.erp.fields', ['fields' => [
                        'source_type' => ['Source type', collect($financialSources)->mapWithKeys(fn ($source, $key) => [$key => str($key)->headline()])->all()],
                        'source_id' => ['Source ID', 'number'],
                    ]])
                    <div><button class="btn btn-outline-primary">Link source record</button></div>
                </form>
            @endif
        </section>
    @endif
    <section class="col-lg-6">
        <h2 class="h5">Status and audit history</h2>
        <ul>@forelse($audit as $event)<li>{{ $event->created_at }} · {{ str($event->action)->headline() }} · Operator #{{ $event->actor_id }}</li>@empty<li>No events.</li>@endforelse</ul>
        {{ $audit->links() }}
    </section>
</div>
@endsection
