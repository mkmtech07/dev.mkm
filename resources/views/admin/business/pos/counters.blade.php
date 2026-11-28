@extends('layouts.admin')
@section('page-title', 'POS counters')
@section('content')
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-end mb-3">
        <form class="d-flex flex-wrap gap-2 align-items-end" method="GET">
            <label class="form-label mb-0">Counter name or code<input name="search" class="form-control" value="{{ $filters['search'] ?? '' }}"></label>
            <label class="form-label mb-0">Status<select name="status" class="form-select"><option value="">Any</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option></select></label>
            <button class="btn btn-outline-primary">Filter</button>
        </form>
        @if($context->branch)<a class="btn btn-primary" href="{{ route('admin.business.pos.counters.create', $tenant) }}">New counter</a>@endif
    </div>
    @unless($context->branch)<p class="text-secondary">Select an active branch to create or edit a counter.</p>@endunless
    <div class="card content-card"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Counter</th><th>Branch</th><th>Warehouse</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($counters as $counter)
                <tr><td><a href="{{ route('admin.business.pos.counters.show', [$tenant, $counter->id]) }}">{{ $counter->name }}</a><div class="small text-secondary">{{ $counter->code }}</div></td>
                    <td>{{ $counter->branch_name }}</td><td>{{ $counter->warehouse_name }} @unless($counter->warehouse_active)<span class="text-secondary">(inactive)</span>@endunless</td>
                    <td>{{ $counter->active ? 'Active' : 'Inactive' }}</td></tr>
            @empty<tr><td colspan="4">No matching counters.</td></tr>@endforelse
        </tbody>
    </table></div></div>
    <div class="mt-3">{{ $counters->links() }}</div>
@endsection
