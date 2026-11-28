@extends('layouts.admin')
@section('page-title', ucfirst($kind))
@section('content')
    @include('admin.business.billing.errors')
    @foreach(collect([null])->concat($records) as $record)
        <form class="card content-card p-3 mb-3" method="POST" action="{{ route('admin.business.hr.category.save', [$tenant, $kind, $record?->id]) }}">
            @csrf
            <div class="row g-2 align-items-end">
                <label class="col-md-2">Code <input class="form-control" name="code" required maxlength="32" value="{{ $record?->code }}"></label>
                <label class="col-md-3">Name <input class="form-control" name="name" required maxlength="100" value="{{ $record?->name }}"></label>
                <label class="col-md-3">Branch <select class="form-select" name="branch_id"><option value="">All branches</option>
                    @foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($record?->branch_id === $branch->id)>{{ $branch->name }}</option>@endforeach
                    @if($record?->branch_id && !$branches->contains('id', $record->branch_id))<option value="{{ $record->branch_id }}" selected>Inactive branch</option>@endif
                </select></label>
                @if($kind === 'departments' && $record)
                    <label class="col-md-3">Department manager <select class="form-select" name="department_manager"><option value="">Unassigned</option>
                        @foreach($managers->get($record->id, []) as $manager)
                            <option value="{{ $manager->id }}" @selected($record->department_manager === $manager->id)>{{ $manager->name }}</option>
                        @endforeach
                        @if($record->department_manager && !$managers->get($record->id, collect())->contains('id', $record->department_manager))
                            <option value="{{ $record->department_manager }}" selected>Current manager (outside current branch)</option>
                        @endif
                    </select></label>
                @endif
                <label class="col-auto"><input type="hidden" name="active" value="0"><input type="checkbox" class="form-check-input" name="active" value="1" @checked($record?->active ?? true)> Active</label>
                <div class="col-auto"><button class="btn btn-outline-primary">{{ $record ? 'Save' : 'Add' }}</button></div>
            </div>
        </form>
    @endforeach
    {{ $records->links() }}
@endsection
