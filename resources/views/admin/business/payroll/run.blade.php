@extends('layouts.admin')
@section('title', 'Payroll Run')
@section('page-title', "Payroll run ".substr($record->period, 0, 7))
@section('content')
@include('admin.business.billing.errors')
<p>{{ ucfirst($record->status) }} · {{ $record->branch_id ? 'Branch '.$record->branch_id : 'Business-wide' }}</p>
@if($writable)
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach(['calculate' => true, 'review' => $record->status === 'calculated', 'approve' => $canApprove && $record->status === 'reviewed', 'finalize' => $canApprove && $record->status === 'approved'] as $action => $available)
            @if($available)
                <form method="post" action="{{ route('admin.business.payroll.run.transition', [$tenant, $record->id, $action]) }}">
                    @include('admin.business.payroll.scope')
                    <button class="btn {{ $action === 'finalize' ? 'btn-primary' : 'btn-outline-primary' }}">{{ ucfirst($action) }}</button>
                </form>
            @endif
        @endforeach
    </div>
    <details class="card content-card p-3 mb-3">
        <summary>Choose employee population</summary>
        <form method="post" action="{{ route('admin.business.payroll.run.selection', [$tenant, $record->id]) }}">
            @include('admin.business.payroll.scope')
            @php($selection = json_decode($record->employee_selection ?? '[]', true))
            <p class="small">An empty selection includes all eligible employees without finalized payroll for this month.</p>
            <label class="w-100">Eligible employees
                <select name="employee_ids[]" class="form-select" multiple>
                    @foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(in_array($employee->id, $selection))>{{ $employee->code }} · {{ $employee->name }}</option>@endforeach
                </select>
            </label>
            <button class="btn btn-outline-primary mt-2">Save population</button>
        </form>
    </details>
    <details class="card content-card p-3 mb-3">
        <summary>Review a statutory amount, bonus, or authorized deduction</summary>
        <form method="post" class="row g-2 mt-2" action="{{ route('admin.business.payroll.run.input', [$tenant, $record->id]) }}">
            @include('admin.business.payroll.scope')
            @include('admin.business.payroll.employee-select')
            <label class="col-md-4">Component <select name="component_id" class="form-select" required>
                <option value="">Select</option>@foreach($components as $component)<option value="{{ $component->id }}">{{ $component->name }}</option>@endforeach
            </select></label>
            <label class="col-md-4">Reviewed amount in paise <input type="number" min="0" name="amount_minor" class="form-control" required></label>
            <label class="col-md-6">Calculation basis <input name="basis" class="form-control" required maxlength="250"></label>
            <label class="col-md-6">Reason or supporting reference <input name="reason" class="form-control" required maxlength="500"></label>
            <div><button class="btn btn-outline-primary">Save reviewed amount</button></div>
        </form>
    </details>
    @if($financing->isNotEmpty())
        <details class="card content-card p-3 mb-3">
            <summary>Review a partial or deferred installment recovery</summary>
            <form method="post" class="row g-2 mt-2" action="{{ route('admin.business.payroll.run.recovery', [$tenant, $record->id]) }}">
                @include('admin.business.payroll.scope')
                <label class="col-md-4">Advance or loan <select name="financing_id" class="form-select" required>
                    <option value="">Select</option>@foreach($financing as $item)<option value="{{ $item->id }}">{{ $item->name }} · {{ ucfirst($item->kind) }} #{{ $item->id }}</option>@endforeach
                </select></label>
                <label class="col-md-4">Recovery in paise <input name="amount_minor" type="number" min="0" class="form-control" required></label>
                <label class="col-md-4">Reason <input name="reason" class="form-control" required maxlength="500"></label>
                <div><button class="btn btn-outline-primary">Save reviewed recovery</button></div>
            </form>
        </details>
    @endif
@endif
@foreach(['blocking' => 'Resolve before review', 'notices' => 'Review these attendance notes'] as $type => $label)
    @if(!empty($warnings[$type]))
        <div class="alert {{ $type === 'blocking' ? 'alert-warning' : 'alert-info' }}"><strong>{{ $label }}</strong>
            <ul class="mb-0">@foreach($warnings[$type] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
        </div>
    @endif
@endforeach
@if($inputs->isNotEmpty())
    <h2 class="h5">Reviewed amounts</h2>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Employee</th><th>Component</th><th>Amount</th><th>Basis</th><th>Reference</th>@if($writable)<th>Action</th>@endif</tr></thead>
        <tbody>@foreach($inputs as $input)<tr>
            <td>{{ $input->employee_name }}</td><td>{{ $input->component_name }}</td><td>₹{{ number_format($input->amount_minor / 100, 2) }}</td><td>{{ $input->basis }}</td><td>{{ $input->reason }}</td>
            @if($writable)<td><form method="post" action="{{ route('admin.business.payroll.run.input.remove', [$tenant, $record->id, $input->id]) }}">
                @include('admin.business.payroll.scope') @method('DELETE') <button class="btn btn-sm btn-outline-danger">Remove</button>
            </form></td>@endif
        </tr>@endforeach</tbody>
    </table></div>
@endif
<h2 class="h5">Employee calculations</h2>
<div class="table-responsive"><table class="table">
    <thead><tr><th>Employee</th><th>Type</th><th>Gross</th><th>Deductions</th><th>Employer contributions</th><th>Net salary</th></tr></thead>
    <tbody>@forelse($statements as $statement)
        <tr><td><a href="{{ route('admin.business.payroll.statement', [$tenant, $statement->id]) }}">{{ $statement->employee_code }} · {{ $statement->employee_name }}</a></td>
            <td>{{ ucfirst($statement->kind) }}</td>
            @foreach(['gross_minor', 'deductions_minor', 'employer_minor', 'net_minor'] as $amount)<td>₹{{ number_format($statement->{$amount} / 100, 2) }}</td>@endforeach
        </tr>
    @empty<tr><td colspan="6">No calculations yet.</td></tr>@endforelse</tbody>
</table></div>
{{ $statements->links() }}
@endsection
