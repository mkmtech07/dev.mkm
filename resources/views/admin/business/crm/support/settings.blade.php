@extends('layouts.admin')
@section('page-title', 'Support categories and SLA settings')
@section('content')
    @include('admin.business.billing.errors')
    @if(!$settings)
        <form action="{{ route('admin.business.crm.support.initialize', $tenant) }}" method="post">@csrf
            <button class="btn btn-primary">Initialize support settings</button>
        </form>
    @else
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">Support availability and routing</h2>
            <form action="{{ route('admin.business.crm.support.save', $tenant) }}" method="post" class="row g-3">@csrf
                <label class="col-md-4">Support <select class="form-select" name="enabled"><option value="0">Existing tickets only</option><option value="1" @selected(old('enabled', $settings->enabled))>Accept new tickets</option></select></label>
                <label class="col-md-4">Storefront <select class="form-select" name="storefront_enabled"><option value="0">Existing tickets only</option><option value="1" @selected(old('storefront_enabled', $settings->storefront_enabled))>Accept new tickets</option></select></label>
                <label class="col-md-4">Default priority <select class="form-select" name="priority">
                    @foreach($slas as $priority => $sla)<option value="{{ $priority }}" @selected(old('priority', $settings->priority) === $priority)>{{ ucfirst($priority) }}</option>@endforeach
                </select></label>
                @foreach(['default_user_id' => 'Default assignee', 'escalation_user_id' => 'Escalation recipient'] as $name => $label)
                    <label class="col-md-6">{{ $label }} <select class="form-select" name="{{ $name }}"><option value="">None</option>
                        @foreach($users as $member)<option value="{{ $member->user_id }}" @selected(old($name, $settings->{$name}) == $member->user_id)>{{ $member->user->name }}</option>@endforeach
                    </select></label>
                @endforeach
                <fieldset class="col-12"><legend class="h5">SLA deadlines in elapsed minutes</legend>
                    <p class="text-body-secondary">These deadlines apply to new tickets. A default or escalation recipient must have access to the ticket’s branch.</p>
                    @foreach($slas as $priority => $sla)
                        <div class="row g-2 align-items-center mb-2">
                            <strong class="col-md-2">{{ ucfirst($priority) }}</strong>
                            <label class="col-md-5">First response <input class="form-control" name="sla[{{ $priority }}][response]" type="number" min="1" max="525600" required value="{{ old('sla.'.$priority.'.response', $sla->response_minutes) }}"></label>
                            <label class="col-md-5">Resolution <input class="form-control" name="sla[{{ $priority }}][resolution]" type="number" min="1" max="525600" required value="{{ old('sla.'.$priority.'.resolution', $sla->resolution_minutes) }}"></label>
                        </div>
                    @endforeach
                </fieldset>
                <div class="col-12"><button class="btn btn-primary">Save support settings</button></div>
            </form>
        </section>
        <section class="card content-card p-3" id="categories">
            <h2 class="h5">Ticket categories</h2>
            @foreach([null, ...$categories->items()] as $category)
                <form action="{{ route('admin.business.crm.support.category', [$tenant, $category?->id]) }}" method="post" class="row g-2 align-items-end mb-3">@csrf
                    <label class="col-sm-5">Name <input class="form-control" name="name" maxlength="80" required value="{{ $category?->name }}"></label>
                    <label class="col-sm-4">Availability <select class="form-select" name="active"><option value="1">Active</option><option value="0" @selected($category && !$category->active)>Retired</option></select></label>
                    <div class="col-sm-3"><button class="btn btn-outline-primary">{{ $category ? 'Save category' : 'Add category' }}</button></div>
                </form>
            @endforeach
            {{ $categories->links() }}
        </section>
    @endif
@endsection
