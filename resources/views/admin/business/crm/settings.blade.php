@extends('layouts.admin')
@section('page-title', 'CRM settings')
@section('content')
    @include('admin.business.billing.errors')
    @if($pipelines->isEmpty())
        <form method="POST" class="mb-3" action="{{ route('admin.business.crm.initialize', $tenant) }}">@csrf
            <button class="btn btn-primary">Initialize lead sources and sales pipeline</button>
        </form>
    @endif
    <h2 class="h5">Lead sources</h2>
    <div class="card content-card p-3 mb-4">
        @foreach(collect([null])->concat($sources) as $source)
            <form method="POST" class="row g-2 align-items-end mb-2" action="{{ route('admin.business.crm.source.save', [$tenant, $source?->id]) }}">
                @csrf
                <label class="col-md-6">{{ $source ? 'Source name' : 'New source name' }}<input class="form-control" name="name" maxlength="100" required value="{{ $source?->name }}"></label>
                <label class="col-auto"><input type="hidden" name="active" value="0"><input type="checkbox" class="form-check-input" name="active" value="1" @checked($source?->active ?? true)> Active</label>
                <div class="col-auto"><button class="btn btn-outline-primary">{{ $source ? 'Save source' : 'Add source' }}</button></div>
            </form>
        @endforeach
    </div>
    <h2 class="h5">Sales pipelines</h2>
    @foreach(collect([null])->concat($pipelines) as $pipeline)
        <section class="card content-card p-3 mb-3">
            <form method="POST" class="row g-2 align-items-end" action="{{ route('admin.business.crm.pipeline.save', [$tenant, $pipeline?->id]) }}">
                @csrf
                <label class="col-md-4">{{ $pipeline ? 'Pipeline name' : 'New pipeline name' }}<input class="form-control" name="name" maxlength="100" required value="{{ $pipeline?->name }}"></label>
                <label class="col-md-4">Description<input class="form-control" name="description" maxlength="500" value="{{ $pipeline?->description }}"></label>
                <label class="col-auto"><input type="hidden" name="active" value="0"><input type="checkbox" class="form-check-input" name="active" value="1" @checked($pipeline?->active ?? true)> Active</label>
                <div class="col-auto"><button class="btn btn-outline-primary">{{ $pipeline ? 'Save pipeline' : 'Add pipeline' }}</button></div>
            </form>
            @if($pipeline)
                <details class="mt-3"><summary>Stages for {{ $pipeline->name }}</summary>
                @foreach(collect($stages[$pipeline->id] ?? [])->concat([null]) as $stage)
                    @php($terminal = $stage && $stage->kind !== 'open')
                    <form method="POST" class="row g-2 align-items-end mt-2" action="{{ route('admin.business.crm.stage.save', [$tenant, $pipeline->id, $stage?->id]) }}">
                        @csrf
                        <label class="col-md-4">{{ $stage ? ucfirst($stage->kind).' stage name' : 'New stage name' }}<input class="form-control" name="name" maxlength="100" required value="{{ $stage?->name }}"></label>
                        <label class="col-md-2">Position<input class="form-control" name="position" type="number" min="1" max="10001" required value="{{ $stage?->position ?? 20 }}" @readonly($terminal)></label>
                        <label class="col-md-2">Probability (%)<input class="form-control" name="probability" type="number" min="0" max="100" required value="{{ $stage?->probability ?? 30 }}" @readonly($terminal)></label>
                        @if($terminal)<input type="hidden" name="active" value="1">
                        @else<label class="col-auto"><input type="hidden" name="active" value="0"><input type="checkbox" class="form-check-input" name="active" value="1" @checked($stage?->active ?? true)> Active</label>@endif
                        <div class="col-auto"><button class="btn btn-outline-primary">{{ $stage ? 'Save stage' : 'Add stage' }}</button></div>
                    </form>
                @endforeach
                </details>
            @endif
        </section>
    @endforeach
@endsection
