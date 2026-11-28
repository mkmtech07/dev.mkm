@extends('layouts.admin')
@section('page-title', \App\Http\Controllers\Admin\FinancialReportController::PAGES[$report])
@section('content')
    @include('admin.business.billing.errors')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <div class="d-flex gap-2 flex-wrap mb-3" aria-label="Accounting reports">
        @foreach(\App\Http\Controllers\Admin\FinancialReportController::PAGES as $key => $label)
            <a class="btn btn-sm {{ $key === $report ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('admin.business.accounting.report', [$tenant, $key]) }}">{{ $label }}</a>
        @endforeach
    </div>
    @if(!$settings?->initialized_at)
        <div class="alert alert-info">Accounting setup is incomplete. Financial statements will be available after commencement is confirmed.</div>
        @if($canManage)<a class="btn btn-primary" href="{{ route('admin.business.accounting.settings', $tenant) }}">Open Accounting settings</a>@endif
    @elseif(!$eligible)
        <div class="alert alert-info">Select All Branches and clear branch or account filters for the consolidated Balance Sheet.</div>
    @else
        <p class="small text-secondary">Books commenced {{ $settings->starts_on }}. {{ $context->branch ? $context->branch->name.' postings only. Business-level entries are excluded.' : 'Business-wide scope includes business-level postings.' }}</p>
        @if($pending && $report !== 'reconciliation')
            <p class="alert alert-warning">Accounting coverage is incomplete. Review queued sources before relying on balances.
                <a href="{{ route('admin.business.accounting.report', [$tenant, 'reconciliation']) }}">Review reconciliation</a>
            </p>
        @endif
        @if($report !== 'reconciliation')
            <form class="card content-card mb-3" method="GET"><div class="card-body d-flex flex-wrap gap-2 align-items-end">
                <label class="form-label mb-0">Financial year<select class="form-select" name="year_id"><option value="">Date range</option>
                    @foreach($years as $year)<option value="{{ $year->id }}" @selected(($filters['year_id'] ?? null) == $year->id)>{{ $year->starts_on }} through {{ $year->ends_on }}</option>@endforeach
                </select></label>
                <label class="form-label mb-0">From<input class="form-control" type="date" name="from" value="{{ request('from') }}"></label>
                <label class="form-label mb-0">Through<input class="form-control" type="date" name="to" value="{{ request('to') }}"></label>
                @if(!$context->branch && $report !== 'balance')
                    <label class="form-label mb-0">Branch<select class="form-select" name="branch"><option value="">All scopes</option>
                        @foreach($branches as $id => $name)<option value="{{ $id }}" @selected(($filters['branch'] ?? null) == $id)>{{ $name }}</option>@endforeach
                    </select></label>
                @endif
                @if(in_array($report, ['trial','ledger','cash','bank','clearing','gst'], true))
                    <label class="form-label mb-0">Account<select class="form-select" name="account"><option value="">All accounts</option>
                        @foreach($accounts as $account)<option value="{{ $account->id }}" @selected(($filters['account'] ?? null) == $account->id)>{{ $account->code }} · {{ $account->name }}</option>@endforeach
                    </select></label>
                @endif
                @if(in_array($report,['customers','suppliers'], true))
                    <label class="form-label mb-0">{{ $report === 'customers' ? 'Customer' : 'Supplier' }} ID<input class="form-control" type="number" min="1" name="party" value="{{ $filters['party'] ?? null }}"></label>
                @endif
                @if(in_array($report,['ledger','cash','bank','clearing'], true))
                    <label class="form-check mb-1"><input type="checkbox" class="form-check-input" name="unmatched" value="1" @checked($filters['unmatched'] ?? false)>Outstanding reconciliation</label>
                @endif
                <button class="btn btn-outline-primary">Apply filters</button>
            </div></form>
            <p class="small text-secondary">{{ $filters['from'] }} through {{ $filters['to'] }}</p>
        @endif
        <div class="d-flex gap-2 flex-wrap mb-3">
            <a class="btn btn-outline-primary" href="{{ route('admin.business.accounting.export', [$tenant, $report, ...$filters]) }}">Export CSV</a>
            @if(in_array($report, ['customers','suppliers'], true))<a class="btn btn-outline-primary" href="{{ route('admin.business.accounting.report', [$tenant, $report, ...$filters, 'print' => 1]) }}">Print statement</a>@endif
        </div>
        @if(isset($data['metrics']))
            <section class="card content-card mb-3"><div class="card-body"><dl class="row g-3 mb-0">
                @foreach($data['metrics'] as $key => $value)
                    <div class="col-6 col-md-4"><dt>{{ ucfirst(str_replace('_', ' ', $key)) }}</dt><dd class="mb-0 fs-5">₹{{ $money($value) }}</dd></div>
                @endforeach
            </dl></div></section>
            @if($report === 'balance')<p class="small text-secondary">Retained earnings are included in posted equity. Prior and selected-period profit include unclosed income and expenses.</p>@endif
        @endif
        @if($report === 'dashboard')
            <p><strong>{{ $data['pending_approvals'] }}</strong> operating documents awaiting approval · <strong>{{ $data['reconciliation']['pending'] }}</strong> queued or failed sources.</p>
            <div class="card content-card">@include('admin.business.accounting.control-table', ['comparisons' => $data['reconciliation']['comparisons'], 'preview' => false])</div>
        @endif
        @if(isset($data['trial']))
            @if($report === 'gst')<p class="alert alert-info">Recorded input GST is shown separately from output liabilities. Review eligibility and reconciliation before any GST settlement.</p>@endif
            @php($sides = fn ($row) => [max(0,$row->opening), max(0,-$row->opening), $row->debit,$row->credit,max(0,$row->closing),max(0,-$row->closing)])
            <div class="card content-card"><div class="table-responsive"><table class="table mb-0 align-middle">
                <thead><tr><th>Account</th>@foreach(['Opening debit','Opening credit','Period debit','Period credit','Closing debit','Closing credit'] as $header)<th class="text-end">{{ $header }} (₹)</th>@endforeach</tr></thead>
                <tbody>@forelse($data['trial'] as $row)
                    <tr><td><a href="{{ route('admin.business.accounting.report', [$tenant, 'ledger', ...$filters, 'account' => $row->id]) }}">{{ $row->code }} · {{ $row->name }}</a></td>
                        @foreach($sides($row) as $value)<td class="text-end">{{ $money((int) $value) }}</td>@endforeach</tr>
                @empty<tr><td colspan="7">No posted movements match the current scope.</td></tr>@endforelse</tbody>
                <tfoot><tr><th>Total</th>@foreach(range(0,5) as $index)<th class="text-end">{{ $money((int) $data['trial']->sum(fn($row) => $sides($row)[$index])) }}</th>@endforeach</tr></tfoot>
            </table></div></div>
        @endif
        @if(isset($data['rows']))
            @include('admin.business.accounting.party-balances', ['print' => false])
            @include('admin.business.accounting.ledger-table', ['print' => false])
        @endif
        @if(isset($data['outstanding']))
            @include('admin.business.accounting.outstanding-table', ['print' => false])
        @endif
        @if($report === 'reconciliation')@include('admin.business.accounting.reconciliation')@endif
    @endif
@endsection
