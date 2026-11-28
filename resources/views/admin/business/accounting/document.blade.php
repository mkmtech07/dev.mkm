@extends('layouts.admin')
@section('page-title', $kind === 'expense' ? 'Expense details' : 'Income receipt')
@section('content')
    @include('admin.business.billing.errors')
    @php
        $money = \App\Services\Billing\BillingAmounts::format(...);
        $today = today(\App\Services\Billing\Gst::TIMEZONE)->toDateString();
    @endphp
    <div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
        <div><h2 class="h5 mb-1">{{ $journal?->number ?? 'Draft #'.$document->id }} · {{ ucfirst($document->status) }}</h2>
            <div class="text-secondary">{{ $document->document_date }} · {{ $category->name }} · {{ $document->payee }}</div></div>
        <div class="d-flex gap-2 align-items-start">
            <a class="btn btn-light" href="{{ route('admin.business.expenses.index', [$tenant,$kind]) }}">All {{ $kind === 'expense' ? 'expenses' : 'income' }}</a>
            @if($document->attachment_path)<a class="btn btn-outline-primary" href="{{ route('admin.business.expenses.attachment', [$tenant,$kind,$document->id]) }}">Download supporting document</a>@endif
            @if($journal && $canPost)<a class="btn btn-outline-primary" href="{{ route('admin.business.accounting.journal', [$tenant,$journal->id]) }}">View journal</a>@endif
        </div>
    </div>
    <section class="card content-card mb-3"><div class="card-body">
        <p>{{ $document->description }}</p>
        <div class="d-flex gap-3 flex-wrap">
            <span>Pre-tax <strong>₹{{ $money($document->base_minor) }}</strong></span>
            <span>Recorded GST <strong>₹{{ $money($document->cgst_minor + $document->sgst_minor + $document->utgst_minor + $document->igst_minor) }}</strong></span>
            <span>Total <strong>₹{{ $money($document->total_minor) }}</strong></span><span>Settled <strong>₹{{ $money($document->paid_minor) }}</strong></span>
        </div>
        <p class="mt-2 small text-secondary mb-0">Created by user #{{ $document->created_by }}
            @if($document->approved_at) · Approved by user #{{ $document->approved_by }} · {{ $document->approved_at }} @endif
            @if($document->due_on) · Due {{ $document->due_on }} @endif
            @if($document->reference) · Reference {{ $document->reference }} @endif
        </p>
        @if($document->notes)<p class="mt-2 mb-0">{{ $document->notes }}</p>@endif
    </div></section>
    @if($canWrite && $document->status === 'draft')
        <section class="card content-card mb-3"><div class="card-body d-flex flex-wrap gap-2">
            @if($canPost || $document->created_by === $context->membership->user_id)
                <a class="btn btn-outline-primary" href="{{ route('admin.business.expenses.edit', [$tenant,$kind,$document->id]) }}">Edit draft</a>
                <form method="POST" action="{{ route('admin.business.expenses.action', [$tenant,$kind,$document->id,'cancel']) }}">
                    @include('admin.business.accounting.scope')<button class="btn btn-outline-danger">Cancel draft</button>
                </form>
            @endif
            @if($canPost || $document->created_by !== $context->membership->user_id)
                <form method="POST" action="{{ route('admin.business.expenses.action', [$tenant,$kind,$document->id,'approve']) }}">
                    @include('admin.business.accounting.scope')<button class="btn btn-primary">Approve and post</button>
                </form>
            @endif
        </div></section>
    @endif
    @if($kind === 'expense')
        <section class="card content-card mb-3">
            <div class="card-header"><h3 class="h6 mb-0">Expense payments</h3></div>
            <ul class="list-group list-group-flush">@forelse($payments as $payment)
                <li class="list-group-item">{{ $payment->paid_on }} · {{ \App\Models\Billing\SalesPayment::METHODS[$payment->method] }} · ₹{{ $money($payment->amount_minor) }}
                    @if($canPost)<a class="ms-2" href="{{ route('admin.business.accounting.journal', [$tenant,$payment->journal_id]) }}">{{ $payment->number }}</a>@endif
                    @if($payment->reversal_id)
                        <span class="ms-2">Reversed @if($canPost)<a href="{{ route('admin.business.accounting.journal', [$tenant,$payment->reversal_id]) }}">{{ $payment->reversal_number }}</a>@endif</span>
                    @elseif($canWrite && $canManage && $document->status === 'posted')
                        <details class="mt-2"><summary>Reverse this payment</summary><form class="d-flex flex-wrap align-items-end gap-2" method="POST"
                            action="{{ route('admin.business.expenses.payment.reverse', [$tenant,$kind,$document->id,$payment->id]) }}">
                            @include('admin.business.accounting.scope')
                            <label>Date<input class="form-control" type="date" name="date" value="{{ $today }}" required></label>
                            <label>Reason<input class="form-control" name="reason" maxlength="500" required></label>
                            <label class="form-check"><input class="form-check-input" name="confirmed" type="checkbox" value="1" required>Payment reversal confirmed</label>
                            <button class="btn btn-sm btn-outline-danger">Post reversal</button>
                        </form></details>
                    @endif</li>
            @empty<li class="list-group-item">No separate payments.</li>@endforelse</ul>
            @if($canWrite && $canPost && $document->status === 'posted' && $document->total_minor > $document->paid_minor)
                <form class="card-body d-flex gap-2 flex-wrap align-items-end" method="POST" action="{{ route('admin.business.expenses.action', [$tenant,$kind,$document->id,'pay']) }}">
                    @include('admin.business.accounting.scope')<input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <label>Payment date<input class="form-control" type="date" name="paid_on" value="{{ old('paid_on',$today) }}" required></label>
                    <label>Amount (₹)<input class="form-control" name="amount" inputmode="decimal" required></label>
                    <label>Method<select class="form-select" name="method">@foreach(\App\Models\Billing\SalesPayment::METHODS as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></label>
                    <label>Reference<input class="form-control" name="reference" maxlength="160"></label>
                    <button class="btn btn-primary">Record payment</button>
                </form>
            @endif
        </section>
    @endif
    @if($canWrite && $canManage && $document->status === 'posted')
        <form class="card content-card" method="POST" action="{{ route('admin.business.expenses.action', [$tenant,$kind,$document->id,'reverse']) }}">
            @include('admin.business.accounting.scope')
            <div class="card-header"><h3 class="h6 mb-0">Reverse document and linked payments</h3></div>
            <div class="card-body">
                <div class="d-flex gap-2 flex-wrap">
                    <label>Reversal date<input class="form-control" type="date" name="date" value="{{ $today }}" required></label>
                    <label class="flex-fill">Reason<input class="form-control" name="reason" required maxlength="500"></label>
                </div>
                <label class="form-check mt-2"><input class="form-check-input" name="confirmed" type="checkbox" value="1" required>I confirm the obligation and any linked settlements were voided or reversed.</label>
                <button class="btn btn-outline-danger mt-2">Post reversing journals</button>
            </div>
        </form>
    @endif
@endsection
