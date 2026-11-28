@extends('layouts.admin')
@section('page-title', 'Quotations')
@section('content')
    @include('admin.business.billing.errors')
    <div class="d-flex justify-content-end mb-3">
        @if($canManage)<a class="btn btn-primary" href="{{ route('admin.business.quotations.create', $tenant) }}">Create quotation</a>@endif
    </div>
    @include('admin.business.quotations.filters')
    <div class="card content-card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Quotation</th><th>Customer</th><th>Branch and salesperson</th><th>Date</th><th>Valid through</th><th>Status</th><th class="text-end">Value</th></tr></thead>
        <tbody>@forelse($records as $quote)
            <tr>
                <td><a href="{{ route('admin.business.quotations.show', [$tenant, $quote]) }}">{{ $quote->reference() }}</a>
                    @if($quote->revision_number)<span class="ms-1 small text-secondary">Rev {{ $quote->revision_number }}</span>@endif
                    @if($quote->subject)<div class="small text-secondary">{{ $quote->subject }}</div>@endif</td>
                <td>{{ $quote->recipient['name'] }}</td><td>{{ $quote->branch->name }}<div class="small text-secondary">{{ $quote->salesperson->name }}</div></td>
                <td>{{ $quote->quotation_date->toDateString() }}</td><td>{{ $quote->valid_until->toDateString() }}</td><td>{{ ucfirst($quote->effectiveStatus()) }}</td>
                <td class="text-end text-nowrap">₹{{ \App\Services\Billing\BillingAmounts::format($quote->total_minor) }}</td>
            </tr>
        @empty<tr><td colspan="7">No quotations match these filters.</td></tr>@endforelse</tbody>
    </table></div></div>
    <div class="mt-3">{{ $records->links() }}</div>
@endsection
