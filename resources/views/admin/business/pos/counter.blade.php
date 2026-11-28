@extends('layouts.admin')
@section('page-title', 'POS counter')
@section('content')
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h4 mb-0">{{ $counter->name }}</h2>
        <div><a class="btn btn-light" href="{{ route('admin.business.pos.counters.index', $tenant) }}">Counters</a>
            @if($context->branch)<a class="btn btn-primary" href="{{ route('admin.business.pos.counters.edit', [$tenant, $counter->id]) }}">Edit counter</a>@endif</div>
    </div>
    <div class="card content-card"><div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Counter code</dt><dd class="col-sm-9">{{ $counter->code }}</dd>
            <dt class="col-sm-3">Branch</dt><dd class="col-sm-9">{{ $counter->branch_name }}</dd>
            <dt class="col-sm-3">Warehouse</dt><dd class="col-sm-9">{{ $counter->warehouse_name }} @unless($counter->warehouse_active)(inactive)@endunless</dd>
            <dt class="col-sm-3">Status</dt><dd class="col-sm-9">{{ $counter->active ? 'Active' : 'Inactive' }}</dd>
            <dt class="col-sm-3">Authorized cashiers</dt><dd class="col-sm-9">{{ $assignments->implode(', ') ?: 'No cashiers assigned' }}</dd>
            <dt class="col-sm-3">Open shift</dt><dd class="col-sm-9">@if($openShift)<a href="{{ route('admin.business.pos.shifts.show', [$tenant, $openShift]) }}">Shift #{{ $openShift }}</a>@else None @endif</dd>
            <dt class="col-sm-3">Paper</dt><dd class="col-sm-9">{{ $counter->paper_mm }} mm</dd>
            <dt class="col-sm-3">Receipt header</dt><dd class="col-sm-9 text-break">{{ $counter->receipt_header ?: '—' }}</dd>
            <dt class="col-sm-3">Receipt footer</dt><dd class="col-sm-9 text-break">{{ $counter->receipt_footer ?: '—' }}</dd>
        </dl>
    </div></div>
@endsection
