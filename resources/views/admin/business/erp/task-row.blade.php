<li class="list-group-item">
    <a href="{{ route('admin.business.erp.projects.show', [$tenant, $project->id, 'task' => $row->id, 'view' => request('view')]) }}">{{ $row->title }}</a> (#{{ $row->id }})
    <div>{{ str($row->status)->headline() }} · Due {{ $row->due_on }} · {{ $row->progress }}%</div>
    @if(($canManage || (int) $row->assignee_id === $context->membership->id) && !in_array($project->status, ['completed', 'cancelled'], true) && !in_array($row->status, ['done','cancelled'], true))
        <form class="d-flex flex-wrap align-items-end gap-2" method="post" action="{{ route('admin.business.erp.projects.task', [$tenant, $project->id, $row->id, 'status']) }}">
            @include('admin.business.erp.scope')
            <label>Status <select class="form-select form-select-sm" name="status">
                @foreach([$row->status, ...\App\Services\Erp\Projects::TASK_STATES[$row->status]] as $state)
                    <option value="{{ $state }}">{{ str($state)->headline() }}</option>
                @endforeach
            </select></label>
            <label>Progress (%) <input class="form-control form-control-sm" name="progress" min="0" max="100" type="number" value="{{ $row->progress }}" required></label>
            <button class="btn btn-sm btn-outline-primary">Update task</button>
        </form>
    @endif
</li>
