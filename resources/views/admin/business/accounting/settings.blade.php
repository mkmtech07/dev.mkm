@extends('layouts.admin')
@section('page-title', 'Accounting settings')
@section('content')
    @include('admin.business.billing.errors')
    @php($today = today(\App\Services\Billing\Gst::TIMEZONE)->toDateString())
    @if(!$settings?->initialized_at)
        <div class="alert alert-info">Accounting is awaiting confirmation. Review the historical source balances and reconcile opening cash, bank, customer, supplier and inventory amounts before posting.</div>
        <section class="card content-card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">Business-wide source balances for opening review</h2></div>
            @include('admin.business.accounting.control-table', ['comparisons' => $opening['comparisons'], 'preview' => true])
            <div class="card-body">
                <p class="small text-secondary mb-1">Existing financial records remain outside automatic posting. Check them against your opening schedules.</p>
                <p class="mb-0">{{ array_sum($history) }} existing source records require historical review.</p>
            </div>
        </section>
        @if(!$settings)
            <form method="POST" action="{{ route('admin.business.accounting.prepare', $tenant) }}">
                @include('admin.business.accounting.scope')
                <button class="btn btn-primary">Prepare default chart and mappings</button>
            </form>
        @else
            <form class="card content-card" method="POST" action="{{ route('admin.business.accounting.initialize', $tenant) }}">
                @include('admin.business.accounting.scope')
                <div class="card-header"><h2 class="h6 mb-0">Confirm commencement</h2></div>
                <div class="card-body">
                    <div class="row g-2 mb-3">
                        <label class="col-md-4">Commencement date (IST)<input class="form-control" type="date" name="starts_on" readonly value="{{ $today }}"></label>
                        <label class="col-md-4">Fiscal year starts in month<input class="form-control" type="number" name="year_start_month" min="1" max="12" value="{{ old('year_start_month', $defaultMonth) }}" required></label>
                    </div>
                    <p class="mb-2">Opening entry scope <strong>{{ $context->branch?->name ?? 'Business-level' }}</strong>. Prepare the amounts from verified balances. Additional branches can use their opening voucher before posting entries.</p>
                    @include('admin.business.accounting.lines-form', ['kind' => 'opening'])
                    <label class="form-label d-block">Opening balance evidence or fresh-start explanation<textarea class="form-control" name="evidence" rows="3" maxlength="2000" required>{{ old('evidence') }}</textarea></label>
                </div>
                <div class="card-footer"><button class="btn btn-primary" formaction="{{ route('admin.business.accounting.preview', $tenant) }}">Preview opening entry</button></div>
            </form>
        @endif
    @else
        <div class="alert alert-info">Books commenced {{ $settings->starts_on }}. Fiscal year starts in month {{ $settings->year_start_month }}.
            <div class="small text-break mt-1">{{ $settings->opening_evidence }}</div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-6"><form class="card content-card h-100" method="POST" action="{{ route('admin.business.accounting.years.store', $tenant) }}">
                @include('admin.business.accounting.scope')
                <div class="card-body"><label class="form-label">New financial year start year<input class="form-control" type="number" name="year" min="2000" max="2100" required></label>
                    <button class="btn btn-primary">Open financial year</button></div>
            </form></div>
            <div class="col-md-6"><form class="card content-card h-100" method="POST" action="{{ route('admin.business.accounting.limits', $tenant) }}">
                @include('admin.business.accounting.scope')
                <div class="card-body"><label class="form-label">Manager expense approval limit (₹)<input class="form-control" name="manager_limit" inputmode="decimal" required value="{{ \App\Services\Billing\BillingAmounts::format($settings->manager_approval_minor) }}"></label>
                    <button class="btn btn-primary">Save limit</button></div>
            </form></div>
        </div>
        <section class="card content-card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">Accounting periods</h2></div>
            <div class="card-body">
                <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
                    <label class="form-label mb-0">Financial year<select class="form-select" name="year_id">
                        @foreach($years as $year)<option value="{{ $year->id }}" @selected((request('year_id') ?? $years->first()->id) == $year->id)>{{ $year->starts_on }} through {{ $year->ends_on }}</option>@endforeach
                    </select></label><button class="btn btn-outline-primary">View periods</button>
                </form>
                @if($selectedYear->ends_on < $today)
                    <form method="POST" class="d-flex flex-wrap gap-2 align-items-end mt-3" action="{{ route('admin.business.accounting.years.update', [$tenant, $selectedYear->id]) }}">
                        @include('admin.business.accounting.scope')
                        <label class="form-label mb-0">Financial year action<select class="form-select" name="status">
                            <option value="closed">Close open periods</option><option value="locked">Lock closed periods</option><option value="open">Reopen periods</option>
                        </select></label>
                        <label class="form-label mb-0">Reason<input class="form-control" name="reason" maxlength="500" required></label>
                        <button class="btn btn-outline-primary">Apply to financial year</button>
                    </form>
                @endif
            </div>
            <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>From</th><th>Through</th><th>Status</th><th>Change with reason</th></tr></thead>
                <tbody>@foreach($periodList as $period)
                    <tr><td>{{ $period->starts_on }}</td><td>{{ $period->ends_on }}</td><td>{{ ucfirst($period->status) }}</td>
                        <td><form method="POST" class="d-flex gap-2 flex-wrap" action="{{ route('admin.business.accounting.periods.update', [$tenant, $period->id]) }}">
                            @include('admin.business.accounting.scope')
                            <select class="form-select w-auto" name="status" aria-label="Period action">
                                @if($period->status === 'open')<option value="closed">Close</option>
                                @else <option value="open">Reopen</option>@if($period->status === 'closed')<option value="locked">Lock</option>@endif @endif
                            </select>
                            <input class="form-control w-auto" name="reason" placeholder="Reason" aria-label="Reason" maxlength="500" required>
                            <button class="btn btn-outline-primary">Apply</button>
                        </form></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        </section>
        <section class="card content-card"><div class="card-header"><h2 class="h6 mb-0">Recent period changes</h2></div>
            <ul class="list-group list-group-flush">@forelse($events as $event)
                <li class="list-group-item">{{ $event->starts_on }} · {{ ucfirst($event->from_status) }} → {{ ucfirst($event->to_status) }} · {{ $event->actor }} · {{ $event->created_at }}<div class="small text-secondary">{{ $event->reason }}</div></li>
            @empty<li class="list-group-item">No period changes recorded.</li>@endforelse</ul>
        </section>
    @endif
@endsection
