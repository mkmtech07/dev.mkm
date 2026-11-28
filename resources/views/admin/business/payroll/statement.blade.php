@extends('layouts.admin')
@section('title', 'Salary Statement')
@section('page-title', $record->employee_name." · ".substr($record->period, 0, 7))
@section('content')
@include('admin.business.billing.errors')
<p>{{ $record->employee_code }} · {{ $record->department }} · {{ $record->designation }}</p>
@if($reversed)<p class="alert alert-warning">Reversed salary statement.</p>@elseif(!$record->finalized_at)<p class="alert alert-info">Payroll preview.</p>@endif
@if($record->finalized_at && !$restricted)
    <a class="btn btn-outline-primary mb-3" href="{{ route('admin.business.payroll.'.($personal ? 'me.download' : 'download'), [$tenant, $record->id]) }}">Download A4 payslip</a>
@endif
<dl class="row">
    @foreach(['gross_minor' => 'Gross earnings', 'deductions_minor' => 'Employee deductions', 'employer_minor' => 'Employer contributions',
        'net_minor' => 'Net salary'] as $field => $label)
        @if(isset($record->{$field}))<dt class="col-sm-3">{{ $label }}</dt><dd class="col-sm-9">₹{{ number_format($record->{$field} / 100, 2) }}</dd>@endif
    @endforeach
    @if(!$restricted)<dt class="col-sm-3">Employer cost</dt><dd class="col-sm-9">₹{{ number_format(($record->gross_minor + $record->employer_minor - $lines->where('code', 'UNPAID_LEAVE')->sum('amount_minor')) / 100, 2) }}</dd>@endif
    @if($record->finalized_at)<dt class="col-sm-3">Outstanding salary</dt><dd class="col-sm-9">₹{{ number_format($outstanding / 100, 2) }}</dd>@endif
</dl>
@if($lines->isNotEmpty())
    <h2 class="h5">Calculation breakdown</h2>
    <div class="table-responsive"><table class="table table-sm">
        <thead><tr><th>Component</th><th>Type</th><th>Amount</th>@if(!$personal)<th>Calculation basis</th>@endif</tr></thead>
        <tbody>@foreach($lines as $line)<tr><td>{{ $line->name }}</td><td>{{ ucfirst($line->kind) }}</td><td>₹{{ number_format($line->amount_minor / 100, 2) }}</td>
            @if(!$personal)
                @php($basis = json_decode($line->basis, true))
                <td>
                    @if(isset($basis['basis'])){{ $basis['basis'] }} · {{ $basis['reason'] ?? '' }}
                    @elseif(isset($basis['rule'])){{ $basis['rule'] }} · {{ $basis['units'] }} half-day units · {{ $basis['minutes'] ?? 0 }} overtime minutes
                    @elseif(isset($basis['outstanding']))Financing #{{ $basis['id'] }}
                    @elseif(isset($basis['commission_ids']))Approved claim IDs {{ implode(', ', $basis['commission_ids']) }}@endif
                </td>
            @endif
        </tr>@endforeach</tbody>
    </table></div>
@endif
@if(!empty($inputs['days']))
    <details class="card content-card p-3 mb-3">
        <summary>Attendance and leave used in payroll</summary>
        <div class="table-responsive"><table class="table table-sm">
            <thead><tr><th>Work date</th><th>Calendar</th><th>Attendance</th><th>Approved leave</th><th>Approved overtime minutes</th></tr></thead>
            <tbody>@foreach($inputs['days'] as $date => $day)<tr><td>{{ $date }}</td><td>{{ $day['schedule']['kind'] }}</td>
                <td>{{ $day['attendance_status'] ?? 'Unrecorded' }}</td><td>{{ $day['leave_units'] ? ($day['leave_paid'] ? 'Paid' : 'Unpaid').' · '.($day['leave_units'] / 2).' day(s)' : '—' }}</td>
                <td>{{ $day['approved_overtime_minutes'] }}</td></tr>@endforeach</tbody>
        </table></div>
    </details>
@endif
@if($record->finalized_at)
    @if(!$personal && !$reversed && $outstanding > 0)
        <form class="card content-card p-3 mb-3" method="post" action="{{ route('admin.business.payroll.payment', [$tenant, $record->id]) }}">
            @include('admin.business.payroll.scope')
            <h2 class="h5">Record completed salary payment</h2>
            <div class="row g-2">@include('admin.business.payroll.money-fields', ['money' => true, 'showAmount' => true])</div>
            <button class="btn btn-primary mt-2 align-self-start">Record payment</button>
        </form>
    @endif
    @if($liabilities->isNotEmpty())
        <h2 class="h5">Statutory and deduction obligations</h2>
        @foreach($liabilities as $line)
            <div class="card content-card p-3 mb-2">
                <strong>{{ $line->name }} · ₹{{ number_format($line->balance_minor / 100, 2) }} outstanding</strong>
                @if($line->balance_minor > 0)
                    <details><summary>Record completed settlement</summary>
                        <form method="post" action="{{ route('admin.business.payroll.payment', [$tenant, $record->id, $line->id]) }}">
                            @include('admin.business.payroll.scope')
                            <div class="row g-2">@include('admin.business.payroll.money-fields', ['money' => true, 'showAmount' => true])</div>
                            <button class="btn btn-outline-primary mt-2">Record settlement</button>
                        </form>
                    </details>
                @endif
            </div>
        @endforeach
    @endif
    <h2 class="h5">Operator-recorded payments and adjustments</h2>
    @include('admin.business.payroll.event-list', ['events' => $payments])
    @if($canCorrect && !$reversed)
        <details class="card content-card p-3 mb-2"><summary>Reverse accrual</summary>
            <form method="post" action="{{ route('admin.business.payroll.statement.reverse', [$tenant, $record->id]) }}">
                @include('admin.business.payroll.scope')
                <div class="row g-2">@include('admin.business.payroll.money-fields', ['money' => false])</div>
                <button class="btn btn-outline-danger mt-2">Record accrual reversal</button>
            </form>
        </details>
    @endif
    @if($canManage && $record->kind === 'regular')
        <details class="card content-card p-3 mb-2"><summary>Propose supplementary pay</summary>
            <form method="post" action="{{ route('admin.business.payroll.supplement', [$tenant, $record->id]) }}">
                @include('admin.business.payroll.scope')
                <div class="row g-2 mb-2"><label class="col-md-3">Posting date <input type="date" name="event_on" class="form-control" required></label>
                    <label class="col-md-9">Correction reason <input name="reason" class="form-control" maxlength="500" required></label></div>
                @for($i = 0; $i < 8; $i++)
                    <div class="row g-2 mb-2">
                        <label class="col-md-4">Component <select name="lines[{{ $i }}][component_id]" class="form-select"><option value="">Select</option>
                            @foreach($components as $component)<option value="{{ $component->id }}">{{ $component->name }}</option>@endforeach
                        </select></label>
                        <label class="col-md-3">Paise <input type="number" min="0" name="lines[{{ $i }}][amount_minor]" class="form-control"></label>
                        <label class="col-md-5">Reviewed basis <input name="lines[{{ $i }}][basis]" class="form-control" maxlength="250"></label>
                    </div>
                @endfor
                <button class="btn btn-outline-primary">Submit for approval</button>
            </form>
        </details>
    @endif
@elseif($supplement && $canManage)
    @if($rejected)<p>Supplement rejected.</p>@else
        <form class="card content-card p-3" method="post" action="{{ route('admin.business.payroll.supplement.decide', [$tenant, $record->id, 'approve']) }}">
            @include('admin.business.payroll.scope')
            <label>Decision reason <input name="reason" class="form-control" maxlength="500" required></label>
            <div class="mt-2"><button class="btn btn-primary">Approve and finalize supplement</button>
                <button class="btn btn-outline-danger" formaction="{{ route('admin.business.payroll.supplement.decide', [$tenant, $record->id, 'reject']) }}">Reject</button></div>
        </form>
    @endif
@endif
@endsection
