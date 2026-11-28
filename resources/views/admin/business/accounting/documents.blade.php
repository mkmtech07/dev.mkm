@extends('layouts.admin')
@section('page-title', $kind === 'expense' ? 'Expenses' : 'Other income')
@section('content')
    @include('admin.business.billing.errors')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    @if(!$ready)<p class="alert alert-info">Accounting must be initialized before preparing operating documents.</p>@endif
    <div class="d-flex gap-2 mb-3 flex-wrap">
        @if($ready && $context->branch)<a class="btn btn-primary" href="{{ route('admin.business.expenses.create', [$tenant,$kind]) }}">New {{ $kind === 'expense' ? 'expense' : 'income receipt' }}</a>@endif
        <a class="btn btn-outline-primary" href="{{ route('admin.business.expenses.export', [$tenant,$kind,...$filters]) }}">Export CSV</a>
    </div>
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <label>From<input class="form-control" type="date" name="from" value="{{ $filters['from'] ?? null }}"></label>
        <label>Through<input class="form-control" type="date" name="to" value="{{ $filters['to'] ?? null }}"></label>
        <label>Status<select name="status" class="form-select"><option value="">Any</option>
            @foreach(['draft','posted','reversed','cancelled'] as $status)<option @selected(($filters['status'] ?? null) === $status)>{{ $status }}</option>@endforeach
        </select></label>
        <button class="btn btn-outline-primary">Apply filters</button>
    </form>
    @if($ready)<p>Posted documents <strong>₹{{ $money((int) $summary->total) }}</strong> · Settled <strong>₹{{ $money((int) $summary->paid) }}</strong>
        @if($kind === 'expense') · Outstanding <strong>₹{{ $money((int) $summary->total - (int) $summary->paid) }}</strong>@endif</p>@endif
    <div class="card content-card mb-3"><div class="table-responsive"><table class="table mb-0 align-middle">
        <thead><tr><th>Document</th><th>Date</th><th>Category</th><th>Description</th><th>Status</th><th class="text-end">Total (₹)</th><th class="text-end">Settled (₹)</th></tr></thead>
        <tbody>@forelse($entries as $entry)
            <tr><td><a href="{{ route('admin.business.expenses.show', [$tenant,$kind,$entry->id]) }}">{{ $entry->number ?? 'Draft #'.$entry->id }}</a></td>
                <td>{{ $entry->document_date }}</td><td>{{ $entry->category_name }}</td><td>{{ $entry->description }}</td><td>{{ ucfirst($entry->status) }}</td>
                <td class="text-end">{{ $money($entry->total_minor) }}</td><td class="text-end">{{ $money($entry->paid_minor) }}</td></tr>
        @empty<tr><td colspan="7">No documents match this scope.</td></tr>@endforelse</tbody>
    </table></div></div>
    {{ $entries->links() }}
    @if($canManage && $accounts->isNotEmpty())
        <form class="card content-card mt-3" method="POST" action="{{ route('admin.business.expenses.categories.store', [$tenant,$kind]) }}">
            @include('admin.business.accounting.scope')
            <div class="card-header"><h2 class="h6 mb-0">Add category</h2></div>
            <div class="card-body d-flex gap-2 flex-wrap align-items-end">
                <label class="flex-fill">Name<input class="form-control" name="name" maxlength="120" required></label>
                <label>Posting account<select class="form-select" name="account_id" required>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach</select></label>
                <button class="btn btn-outline-primary">Add category</button>
            </div>
        </form>
    @endif
@endsection
