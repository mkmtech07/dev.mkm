@extends('layouts.admin')
@section('title', 'Budgets and Cost Centers')
@section('page-title', 'Budgets and Cost Centers')
@section('content')
@include('admin.business.erp.feedback')
@if($revision)
    <h2 class="h4">{{ $revision->center_name }} · Version {{ $revision->version }}</h2>
    <p>{{ $revision->starts_on }} to {{ $revision->ends_on }} · {{ str($revision->status)->headline() }}</p>
    @if($revision->decision_reason)<p>{{ $revision->decision_reason }}</p>@endif
    <dl class="row">
        @foreach($amounts as $name => $amount)
            @continue($name === 'warning' || $amount === null)
            <dt class="col-sm-5">{{ str($name)->replace('_minor', ' (paise)')->headline() }}</dt><dd class="col-sm-7">{{ $amount }}</dd>
        @endforeach
    </dl>
    @if($amounts['warning'])<p class="alert alert-warning">Utilization has reached the configured warning threshold.</p>@endif
    <h3 class="h6">Annual category totals</h3>
    <div class="table-responsive">
        <table class="table"><thead><tr><th scope="col">Category</th><th scope="col">Planned paise</th>@if($sources['accounting'])<th scope="col">Posted actual paise</th>@endif</tr></thead>
            <tbody>@foreach($categories as $category => $totals)
                <tr><th scope="row">{{ $category }}</th><td>{{ $totals['planned_minor'] }}</td>@if($sources['accounting'])<td>{{ $totals['actual_minor'] }}</td>@endif</tr>
            @endforeach</tbody>
        </table>
    </div>
    <div class="table-responsive">
        <table class="table"><thead><tr><th>Category</th><th>Fiscal month</th><th>Planned paise</th>@if($sources['accounting'])<th>Account ID</th>@endif @if($sources['expenses'] && $sources['accounting'])<th>Expense category ID</th>@endif</tr></thead>
            <tbody>@foreach($allocations as $row)<tr><td>{{ $row->category }}</td><td>{{ $row->month }}</td><td>{{ $row->amount_minor }}</td>
                @if($sources['accounting'])<td>{{ $row->account_id }}</td>@endif @if($sources['expenses'] && $sources['accounting'])<td>{{ $row->expense_category_id }}</td>@endif</tr>@endforeach</tbody>
        </table>
    </div>
    {{ $allocations->links() }}
    @php($canPrepare = (int) $revision->prepared_by === $context->membership->user_id)
    @foreach(['submit' => $canPrepare && $revision->status === 'draft', 'activate' => $canReview && $revision->status === 'approved',
        'withdraw' => ($canPrepare || $canReview) && in_array($revision->status, ['draft','in_review','approved'], true),
        'approved' => $canReview && !$canPrepare && $revision->status === 'in_review', 'rejected' => $canReview && !$canPrepare && $revision->status === 'in_review'] as $action => $allowed)
        @continue(!$allowed)
        <form class="d-inline-block mb-2" method="post" action="{{ route('admin.business.erp.budgets.transition', [$tenant, $revision->id, $action]) }}">
            @include('admin.business.erp.scope')
            @if(in_array($action, ['approved', 'rejected'], true))<label>Decision reason <input class="form-control" name="reason" required maxlength="500"></label>@endif
            <button class="btn btn-outline-primary">{{ ['approved' => 'Approve', 'rejected' => 'Reject'][$action] ?? ucfirst($action) }}</button>
        </form>
    @endforeach
@endif
@if($audit)
    <details class="my-3"><summary>Audit history</summary>
        <ul>@forelse($audit as $event)<li>{{ $event->created_at }} · {{ str($event->action)->headline() }} · Operator #{{ $event->actor_id }}</li>@empty<li>No events.</li>@endforelse</ul>
        {{ $audit->links() }}
    </details>
@endif
<div class="row g-3">
    <section class="col-lg-5">
        <h2 class="h5">Cost centers</h2>
        <ul>@forelse($centers as $item)<li><a href="{{ route('admin.business.erp.budgets', [$tenant, 'center' => $item->id]) }}">{{ $item->code }} · {{ $item->name }}</a> (#{{ $item->id }}) @unless($item->active) · Inactive @endunless</li>@empty<li>No cost centers in this scope.</li>@endforelse</ul>
        {{ $centers->links() }}
        @if($canEdit)
            <details @if($center) open @endif><summary>{{ $center ? 'Edit '.$center->name : 'Add cost center' }}</summary>
                <form class="row g-2 mt-2" method="post" action="{{ route('admin.business.erp.cost-centers.save', [$tenant, $center?->id]) }}">
                    @include('admin.business.erp.scope')
                    @include('admin.business.erp.fields', ['fields' => [
                        'code' => ['Code', 'text', $center?->code], 'name' => ['Name', 'text', $center?->name],
                        'description' => ['Description', 'textarea', $center?->description], 'parent_id' => ['Parent center ID', 'number', $center?->parent_id],
                        'operator_id' => ['Responsible membership ID', 'number', $center?->operator_id], 'active' => ['Status', [1 => 'Active', 0 => 'Inactive'], $center?->active ?? 1],
                    ]])
                    <div><button class="btn btn-primary">Save cost center</button></div>
                </form>
            </details>
        @endif
        @if($center && $canReview)
            @foreach(['cost' => ['Posted expense line ID', $sources['accounting']], 'commitment' => ['Open purchase order line ID', $sources['purchase_costs']]] as $kind => [$label, $allowed])
                @continue(!$allowed)
                <form class="mt-3" method="post" action="{{ route('admin.business.erp.cost-centers.allocate', [$tenant, $center->id]) }}">
                    @include('admin.business.erp.scope')
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <label>{{ $label }} <input class="form-control" type="number" name="line_id" min="1" required></label>
                    <button class="btn btn-outline-primary">Allocate to {{ $center->name }}</button>
                </form>
            @endforeach
        @endif
    </section>
    <section class="col-lg-7">
        <h2 class="h5">Budget revisions</h2>
        <ul>@forelse($rows as $item)<li><a href="{{ route('admin.business.erp.budgets.show', [$tenant, $item->id]) }}">{{ $item->center_name }} · {{ substr($item->starts_on, 0, 4) }} · v{{ $item->version }}</a> · {{ str($item->status)->headline() }}</li>@empty<li>No budgets in this scope.</li>@endforelse</ul>
        {{ $rows->links() }}
        <details @if($errors->has('allocations')) open @endif>
            <summary>{{ $revision ? 'Prepare another revision for this budget' : 'Prepare an annual budget' }}</summary>
            <form class="mt-3" method="post" action="{{ $revision ? route('admin.business.erp.budgets.revise', [$tenant, $revision->budget_id]) : route('admin.business.erp.budgets.store', $tenant) }}">
                @include('admin.business.erp.scope')
                <div class="row g-2">
                    @include('admin.business.erp.fields', ['fields' => ['center_id' => ['Cost center ID', 'number', $revision?->cost_center_id ?? $center?->id],
                        'year' => ['Financial year starting year', 'number', $revision ? substr($revision->starts_on, 0, 4) : today()->year]]])
                </div>
                @for($index = 0; $index < 12; $index++)
                    <fieldset class="border rounded px-3 py-2 mb-2">
                        <legend class="h6">Allocation {{ $index + 1 }}</legend>
                        <div class="row g-2">
                            <label class="col-md-4">Category <input class="form-control" name="allocations[{{ $index }}][category]" value="{{ old('allocations.'.$index.'.category') }}"></label>
                            <label class="col-md-4">Interval <select class="form-select" name="allocations[{{ $index }}][interval]">
                                @foreach(['annual' => 'Annual', 'quarter' => 'Quarterly', 'month' => 'Monthly'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('allocations.'.$index.'.interval') === $value)>{{ $label }}</option>
                                @endforeach
                            </select></label>
                            <label class="col-md-4">Fiscal month or quarter <input class="form-control" type="number" min="1" max="12" name="allocations[{{ $index }}][period]" value="{{ old('allocations.'.$index.'.period', 1) }}"></label>
                            <label class="col-md-4">Amount in paise <input class="form-control" type="number" min="1" name="allocations[{{ $index }}][amount_minor]" value="{{ old('allocations.'.$index.'.amount_minor') }}"></label>
                            @if($sources['accounting'])<label class="col-md-4">Account ID <input class="form-control" type="number" min="1" name="allocations[{{ $index }}][account_id]" value="{{ old('allocations.'.$index.'.account_id') }}"></label>@endif
                            @if($sources['accounting'] && $sources['expenses'])<label class="col-md-4">Expense category ID <input class="form-control" type="number" min="1" name="allocations[{{ $index }}][expense_category_id]" value="{{ old('allocations.'.$index.'.expense_category_id') }}"></label>@endif
                        </div>
                    </fieldset>
                @endfor
                <button class="btn btn-primary">Save draft revision</button>
            </form>
        </details>
    </section>
</div>
@endsection
