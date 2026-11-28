@extends('layouts.admin')
@section('title', $title)
@section('page-title', $title)
@section('content')
@include('admin.business.billing.errors')
@if($section === 'components')
    <form class="card content-card p-3 mb-3" method="post" action="{{ route('admin.business.payroll.configuration.save', [$tenant, $section]) }}">
        @include('admin.business.payroll.scope')
        @include('admin.business.payroll.component-fields', ['item' => null])
        <button class="btn btn-primary mt-2 align-self-start">Add component</button>
    </form>
    @foreach($page as $item)
        <form class="card content-card p-3 mb-2" method="post" action="{{ route('admin.business.payroll.configuration.save', [$tenant, $section, $item->id]) }}">
            @include('admin.business.payroll.scope')
            @include('admin.business.payroll.component-fields')
            <button class="btn btn-outline-primary mt-2 align-self-start">Save {{ $item->code }}</button>
        </form>
    @endforeach
@elseif($section === 'structures')
    <form class="card content-card p-3 mb-3" method="post" action="{{ route('admin.business.payroll.configuration.save', [$tenant, $section]) }}">
        @include('admin.business.payroll.scope')
        <div class="row g-2">
            <label class="col-sm-6">Template name <input name="name" class="form-control" required maxlength="100"></label>
            <label class="col-sm-6">Effective date <input name="effective_on" class="form-control" type="date" required></label>
        </div>
        <p class="small mt-2">Fixed and hourly amounts use paise. Percentage rates use basis points. Add a fixed Basic salary row.</p>
        @for($i = 0; $i < 16; $i++)
            <div class="row g-2 mb-2">
                <label class="col-sm-5">Component <select name="lines[{{ $i }}][component_id]" class="form-select"><option value="">Select</option>
                    @foreach($components as $component)<option value="{{ $component->id }}">{{ $component->name }}</option>@endforeach
                </select></label>
                <label class="col-sm-4">Basis <select name="lines[{{ $i }}][basis]" class="form-select">
                    <option value="fixed">Monthly fixed</option><option value="basic">% of basic</option><option value="gross">% of gross</option><option value="hourly">Approved overtime hourly</option>
                </select></label>
                <label class="col-sm-3">Value <input name="lines[{{ $i }}][value]" type="number" min="0" class="form-control"></label>
            </div>
        @endfor
        <button class="btn btn-primary align-self-start">Create template revision</button>
    </form>
    @foreach($page as $item)
        <div class="card content-card p-3 mb-2">
            <h2 class="h5">{{ $item->name }} · {{ $item->effective_on }}</h2>
            <ul class="mb-2">@foreach($lines->get($item->id, []) as $line)<li>{{ $line->name }} · {{ $line->basis }} · {{ $line->value }}</li>@endforeach</ul>
            <form method="post" action="{{ route('admin.business.payroll.configuration.save', [$tenant, $section, $item->id]) }}">
                @include('admin.business.payroll.scope')
                <input type="hidden" name="active" value="{{ $item->active ? 0 : 1 }}">
                <button class="btn btn-outline-secondary">{{ $item->active ? 'Retire template' : 'Reactivate template' }}</button>
            </form>
        </div>
    @endforeach
@elseif($section === 'settings')
    <form class="card content-card p-3 mb-3" method="post" action="{{ route('admin.business.payroll.configuration.save', [$tenant, $section]) }}">
        @include('admin.business.payroll.scope')
        <div class="row g-2">
            <label class="col-md-4">Proration <select class="form-select" name="proration"><option value="calendar" @selected($settings->proration === 'calendar')>Calendar days</option><option value="working" @selected($settings->proration === 'working')>Scheduled working days</option></select></label>
            <label class="col-md-4">Independent approval <select class="form-select" name="separate_approval"><option value="1" @selected($settings->separate_approval)>Required</option><option value="0" @selected(! $settings->separate_approval)>Optional</option></select></label>
            <label class="col-md-4">Manually confirmed UPI <select class="form-select" name="allow_upi"><option value="0" @selected(! $settings->allow_upi)>Disabled</option><option value="1" @selected($settings->allow_upi)>Enabled</option></select></label>
        </div>
        <button class="btn btn-primary mt-3 align-self-start">Save settings</button>
    </form>
@else
    <form class="card content-card p-3 mb-3" method="post" action="{{ route('admin.business.payroll.configuration.save', [$tenant, $section]) }}">
        @include('admin.business.payroll.scope')
        <div class="row g-2">
            @include('admin.business.payroll.employee-select')
            <label class="col-md-4">{{ $section === 'salaries' ? 'Salary template' : 'Statutory component' }}
                <select class="form-select" name="{{ $section === 'salaries' ? 'structure_id' : 'component_id' }}" required>
                    <option value="">Select</option>
                    @foreach($structures ?? $components as $choice)<option value="{{ $choice->id }}">{{ $choice->name }}{{ isset($choice->effective_on) ? ' · '.$choice->effective_on : '' }}</option>@endforeach
                </select>
            </label>
            <label class="col-md-4">Effective date <input name="effective_on" class="form-control" type="date" required></label>
            @if($section === 'statutory')
                <label class="col-md-4">Eligibility <select name="eligible" class="form-select"><option value="1">Eligible</option><option value="0">Ineligible</option></select></label>
            @endif
            <label class="col-md">Reason or basis <input name="{{ $section === 'salaries' ? 'reason' : 'basis' }}" class="form-control" required maxlength="{{ $section === 'salaries' ? 500 : 250 }}"></label>
        </div>
        <button class="btn btn-primary mt-3 align-self-start">Save effective-dated record</button>
    </form>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Employee</th><th>Configuration</th><th>Effective date</th><th>Reason or basis</th></tr></thead>
        <tbody>@foreach($page as $item)<tr><td>{{ $item->employee_name }}</td><td>{{ $item->subject }}</td><td>{{ $item->effective_on }}</td>
            <td>{{ isset($item->eligible) ? ($item->eligible ? 'Eligible · ' : 'Ineligible · ') : '' }}{{ $item->reason ?? $item->basis }}</td></tr>@endforeach</tbody>
    </table></div>
@endif
@if(isset($page)){{ $page->links() }}@endif
@endsection
