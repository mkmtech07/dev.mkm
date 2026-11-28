@extends('layouts.admin')
@section('page-title', 'Journal details')
@section('content')
    @include('admin.business.billing.errors')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <div class="d-flex justify-content-between gap-2 mb-3 flex-wrap">
        <div><h2 class="h5 mb-1">{{ $entry->number ?? 'Draft #'.$entry->id }}</h2>
            <div>{{ $entry->journal_date }} · {{ ucfirst($entry->status) }} · {{ ucfirst($entry->kind) }} · {{ $entry->branch_id ? 'Branch #'.$entry->branch_id : 'Business-level' }}</div>
            <p class="mb-0">{{ $entry->narration }}</p>
            @if($entry->source_type)
                <p class="small text-secondary mb-0">
                    @if($sourceUrl)
                        <a href="{{ $sourceUrl }}">{{ str_replace('_',' ',$entry->source_type) }} #{{ $entry->source_id }}</a>
                    @else {{ str_replace('_',' ',$entry->source_type) }} #{{ $entry->source_id }} @endif
                </p>
            @endif
            @if($entry->reference)<p class="small text-secondary mb-0">{{ $entry->reference }}</p>@endif
            <p class="small text-secondary mb-0">Created by user #{{ $entry->created_by }}
                @if($entry->posted_by) · Posted by user #{{ $entry->posted_by }} · {{ $entry->posted_at }} @endif</p>
        </div>
        <div class="d-flex gap-2 align-items-start">
            <a class="btn btn-light" href="{{ route('admin.business.accounting.journals', $tenant) }}">Journal register</a>
            @if($entry->status === 'draft' && $canManage)
                <a class="btn btn-outline-primary" href="{{ route('admin.business.accounting.journal.edit', [$tenant, $entry->id]) }}">Edit draft</a>
                <form method="POST" action="{{ route('admin.business.accounting.journal.action', [$tenant, $entry->id, 'post']) }}">
                    @include('admin.business.accounting.scope')<button class="btn btn-primary">Post</button>
                </form>
            @endif
        </div>
    </div>
    @if($entry->attachment_path)<p><a href="{{ route('admin.business.accounting.journal.attachment', [$tenant, $entry->id]) }}">Download supporting document</a></p>@endif
    @if($entry->reverses_id)<p><a href="{{ route('admin.business.accounting.journal', [$tenant, $entry->reverses_id]) }}">Open original journal</a></p>@endif
    @if($reversal)<p><a href="{{ route('admin.business.accounting.journal', [$tenant, $reversal->id]) }}">Reversed by {{ $reversal->number }}</a></p>@endif
    <div class="card content-card mb-3"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Account</th><th>Party</th><th class="text-end">Debit (₹)</th><th class="text-end">Credit (₹)</th></tr></thead>
        <tbody>@foreach($lines as $line)
            <tr><td>{{ $line->code }} · {{ $line->name }}</td>
                <td>{{ $line->customer_id ? 'Customer #'.$line->customer_id : ($line->supplier_id ? 'Supplier #'.$line->supplier_id : '—') }}</td>
                <td class="text-end">{{ $line->amount_minor > 0 ? $money($line->amount_minor) : '—' }}</td>
                <td class="text-end">{{ $line->amount_minor < 0 ? $money(-$line->amount_minor) : '—' }}</td></tr>
        @endforeach</tbody>
    </table></div></div>
    @if($canReverse && !$reversal && $entry->status === 'posted')
        <form class="card content-card" method="POST" action="{{ route('admin.business.accounting.journal.action', [$tenant, $entry->id, 'reverse']) }}">
            @include('admin.business.accounting.scope')
            <div class="card-body d-flex flex-wrap gap-2 align-items-end">
                <label class="form-label mb-0">Reversal date<input class="form-control" type="date" name="journal_date" required></label>
                <label class="form-label mb-0 flex-fill">Reason<input class="form-control" name="reason" maxlength="500" required></label>
                <button class="btn btn-outline-danger">Post reversing journal</button>
            </div>
        </form>
    @endif
@endsection
