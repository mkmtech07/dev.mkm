@extends('layouts.admin')
@section('title', 'Employee Financing')
@section('page-title', ucfirst($entry->kind)." · ".$entry->employee_name)
@section('content')
@include('admin.business.billing.errors')
<p>{{ ucfirst($entry->status) }} · ₹{{ number_format($entry->balance_minor / 100, 2) }} outstanding</p>
<p>{{ $entry->reason }}</p>
@if($canApprove && in_array($entry->status, ['requested', 'approved'], true))
    <form method="post" class="card content-card p-3 mb-3" action="{{ route('admin.business.payroll.financing.decide', [$tenant, $entry->id, 'cancelled']) }}">
        @include('admin.business.payroll.scope')
        <label>Decision reason <input name="reason" class="form-control" maxlength="500" required></label>
        <div class="d-flex gap-2 mt-2">
            @if($entry->status === 'requested')
                <button class="btn btn-primary" formaction="{{ route('admin.business.payroll.financing.decide', [$tenant, $entry->id, 'approved']) }}">Approve request</button>
                <button class="btn btn-outline-danger" formaction="{{ route('admin.business.payroll.financing.decide', [$tenant, $entry->id, 'rejected']) }}">Reject request</button>
            @endif
            <button class="btn btn-outline-secondary">Cancel request</button>
        </div>
    </form>
@endif
@if(($enabled && $entry->status === 'approved') || ($entry->status === 'disbursed' && $entry->balance_minor > 0))
    @php($disbursing = $entry->status === 'approved')
    <form class="card content-card p-3 mb-3" method="post" action="{{ route('admin.business.payroll.financing.'.($disbursing ? 'disburse' : 'repay'), [$tenant, $entry->id]) }}">
        @include('admin.business.payroll.scope')
        <h2 class="h5">{{ $disbursing ? 'Record completed disbursement' : 'Record manual repayment received' }}</h2>
        <div class="row g-2">@include('admin.business.payroll.money-fields', ['showAmount' => !$disbursing])</div>
        <button class="btn btn-primary mt-2 align-self-start">Save transaction</button>
    </form>
@endif
@if($installments->isNotEmpty())
    <h2 class="h5">Installment schedule</h2>
    <ul>@foreach($installments as $installment)<li>{{ substr($installment->period, 0, 7) }} · ₹{{ number_format($installment->amount_minor / 100, 2) }}</li>@endforeach</ul>
@endif
<h2 class="h5">Settlement history</h2>
@include('admin.business.payroll.event-list')
@endsection
