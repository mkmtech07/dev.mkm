@extends('layouts.admin')
@section('page-title', $counter ? 'Edit POS counter' : 'New POS counter')
@section('content')
    @include('admin.business.billing.errors')
    @if($warehouses->isEmpty())<p class="alert alert-info">Create an active warehouse in {{ $branch->name }} before configuring a counter.</p>@endif
    <form method="POST" action="{{ $counter ? route('admin.business.pos.counters.update', [$tenant, $counter->id]) : route('admin.business.pos.counters.store', $tenant) }}" class="card content-card">
        @csrf
        @if($counter)@method('PUT')@endif
        <input type="hidden" name="branch_id" value="{{ $branch->id }}">
        <div class="card-body row g-3">
            <div class="col-12 text-secondary">{{ $branch->name }}</div>
            <label class="col-md-7 form-label">Counter name<input class="form-control" name="name" value="{{ old('name', $counter?->name) }}" maxlength="255" required></label>
            <label class="col-md-5 form-label">Counter code<input class="form-control" name="code" value="{{ old('code', $counter?->code) }}" maxlength="32" required></label>
            <label class="col-md-6 form-label">Warehouse<select class="form-select" name="warehouse_id" required>
                <option value="">Choose warehouse</option>
                @foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $counter?->warehouse_id) == $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->code }}) @unless($warehouse->active) · Inactive @endunless</option>@endforeach
            </select></label>
            <label class="col-md-3 form-label">Status<select name="active" class="form-select"><option value="1" @selected(old('active', $counter?->active ?? 1))>Active</option><option value="0" @selected(!old('active', $counter?->active ?? 1))>Inactive</option></select></label>
            <label class="col-md-3 form-label">Receipt paper<select class="form-select" name="paper_mm">
                @foreach([80, 58] as $size)<option value="{{ $size }}" @selected(old('paper_mm', $counter?->paper_mm ?? 80) == $size)>{{ $size }} mm</option>@endforeach
            </select></label>
            @if($canAssign)<div class="col-12"><fieldset>
                <legend class="fs-6 mb-2">Authorized cashiers</legend>
                @forelse($cashiers as $cashier)
                    <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="assignments[]" value="{{ $cashier->id }}" @checked(in_array($cashier->id, old('assignments', $errors->any() ? [] : $assigned)))>{{ $cashier->user->name }}</label>
                @empty<p class="text-secondary mb-0">No active cashier memberships are assigned to this branch.</p>@endforelse
            </fieldset></div>@endif
            <label class="col-md-6 form-label">Receipt header<textarea class="form-control" name="receipt_header" maxlength="500" rows="3">{{ old('receipt_header', $counter?->receipt_header) }}</textarea></label>
            <label class="col-md-6 form-label">Receipt footer<textarea class="form-control" name="receipt_footer" maxlength="500" rows="3">{{ old('receipt_footer', $counter?->receipt_footer) }}</textarea></label>
        </div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-primary" @disabled($warehouses->isEmpty())>Save counter</button>
            <a class="btn btn-light" href="{{ route('admin.business.pos.counters.index', $tenant) }}">Cancel</a>
        </div>
    </form>
@endsection
