@extends('layouts.admin')
@section('page-title', 'Journal register')
@section('content')
    @include('admin.business.billing.errors')
    @if($ready)
        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach(\App\Services\Accounting\Journals::MANUAL as $kind)
                @if($kind !== 'opening' || $financeManage)<a class="btn btn-outline-primary" href="{{ route('admin.business.accounting.journal.create', [$tenant, 'kind' => $kind]) }}">New {{ $kind }} voucher</a>@endif
            @endforeach
        </div>
    @else <p class="alert alert-info">Initialize accounting before preparing vouchers.</p> @endif
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <label>Type<select class="form-select" name="kind"><option value="">Any</option>
            @foreach([...\App\Services\Accounting\Journals::MANUAL, 'source','reversal'] as $kind)<option @selected(($filters['kind'] ?? null) === $kind)>{{ $kind }}</option>@endforeach
        </select></label>
        <label>Status<select class="form-select" name="status"><option value="">Any</option>
            @foreach(['draft','posted'] as $status)<option @selected(($filters['status'] ?? null) === $status)>{{ $status }}</option>@endforeach
        </select></label>
        <button class="btn btn-outline-secondary">Apply filters</button>
    </form>
    <div class="card content-card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Journal</th><th>Date</th><th>Type</th><th>Source</th><th>Narration</th><th>Status</th></tr></thead>
        <tbody>@forelse($entries as $entry)
            <tr><td><a href="{{ route('admin.business.accounting.journal', [$tenant, $entry->id]) }}">{{ $entry->number ?? 'Draft #'.$entry->id }}</a></td>
                <td>{{ $entry->journal_date }}</td><td>{{ ucfirst($entry->kind) }}</td>
                <td>{{ $entry->source_type ? str_replace('_', ' ', $entry->source_type).' #'.$entry->source_id : ($entry->reference ?: '—') }}</td>
                <td>{{ $entry->narration }}</td><td>{{ ucfirst($entry->status) }}</td></tr>
        @empty<tr><td colspan="6">No journals match this scope.</td></tr>@endforelse</tbody>
    </table></div></div>
    <div class="mt-3">{{ $entries->links() }}</div>
@endsection
