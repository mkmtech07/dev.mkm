@extends('layouts.admin')
@section('page-title', 'Customers and segments')
@section('content')
    @include('admin.business.billing.errors')
    <form method="GET" action="{{ route('admin.business.crm.segments', $tenant) }}" class="card content-card p-3 mb-3">
        <div class="d-flex gap-2 flex-wrap align-items-end">
            <label>Segment <select class="form-select" name="segment" required>
                <option value="">Choose a segment</option>
                @foreach($segments as $segment)<option value="{{ $segment->id }}" @selected($selected?->id === $segment->id)>{{ $segment->name }}</option>@endforeach
            </select></label>
            <button class="btn btn-outline-primary">View matching customers</button>
        </div>
    </form>
    @if($customers)
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">{{ $selected->name }}</h2>
            <div class="table-responsive"><table class="table"><thead><tr><th>Customer</th><th>Code</th><th>Type</th><th>Status</th></tr></thead><tbody>
                @forelse($customers as $row)
                    <tr><td><a href="{{ route('admin.business.customers.show', [$tenant, $row->id]) }}">{{ $row->name }}</a></td><td>{{ $row->code }}</td><td>{{ $row->type->label() }}</td><td>{{ ucfirst($row->status) }}</td></tr>
                @empty<tr><td colspan="4">No matching customers in this scope.</td></tr>@endforelse
            </tbody></table></div>
            {{ $customers->links() }}
        </section>
    @endif
    @if($manage)
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">{{ $selected ? 'Edit segment' : 'Create segment' }}</h2>
            @if($selected)<p><a href="{{ route('admin.business.crm.segments', $tenant) }}">Create another segment</a></p>@endif
            <form method="POST" action="{{ route('admin.business.crm.segment.save', [$tenant, $selected?->id]) }}" class="row g-2 align-items-end">
                @csrf
                <label class="col-md-4">Name <input name="name" class="form-control" value="{{ old('name', $selected?->name) }}" required maxlength="100"></label>
                <label class="col-md-4">Rule <select name="rule" class="form-select" required>
                    @foreach($rules as $rule => $label)<option value="{{ $rule }}" @selected(old('rule', $selected?->rule) === $rule)>{{ $label }}</option>@endforeach
                </select></label>
                <label class="col-md-4">Tag for assigned tag rule <select name="tag_id" class="form-select">
                    <option value="">Choose a tag</option>
                    @foreach($tags->where('active', true) as $tag)<option value="{{ $tag->id }}" @selected((int) old('tag_id', $selected?->tag_id) === (int) $tag->id)>{{ $tag->name }}</option>@endforeach
                </select></label>
                <label class="col-md-4">Lead source for source rule <select name="source_id" class="form-select">
                    <option value="">Choose a source</option>
                    @foreach($sources as $source)<option value="{{ $source->id }}" @selected((int) old('source_id', $selected?->source_id) === (int) $source->id)>{{ $source->name }}</option>@endforeach
                </select></label>
                <label class="col-md-4">State or type <input name="match_text" class="form-control" value="{{ old('match_text', $selected?->match_text) }}" maxlength="120" placeholder="State name, individual or business"></label>
                @if(isset($rules['high_value']))
                    <label class="col-md-4">High-value threshold (INR) <input name="threshold" inputmode="decimal" class="form-control" value="{{ old('threshold', $selected?->threshold_minor === null ? '' : \App\Services\Billing\BillingAmounts::format((int) $selected->threshold_minor)) }}"></label>
                @endif
                <div class="col-12"><button class="btn btn-primary">Save segment</button></div>
            </form>
        </section>
        <section class="card content-card p-3">
            <h2 class="h5">Customer tags</h2>
            <p>Assign tags on customer detail pages.</p>
            @foreach([...$tags, null] as $tag)
                <form method="POST" action="{{ route('admin.business.crm.tag.save', [$tenant, $tag?->id]) }}" class="d-flex gap-2 flex-wrap align-items-end mb-2">
                    @csrf
                    <label>Tag name <input class="form-control" name="name" value="{{ $tag?->name }}" maxlength="80" required></label>
                    <label>Status <select class="form-select" name="active"><option value="1" @selected($tag?->active ?? true)>Active</option><option value="0" @selected($tag && ! $tag->active)>Retired</option></select></label>
                    <button class="btn btn-outline-primary">{{ $tag ? 'Save tag' : 'Create tag' }}</button>
                </form>
            @endforeach
        </section>
    @endif
@endsection
