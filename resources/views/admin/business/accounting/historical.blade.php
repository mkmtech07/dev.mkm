@extends('layouts.admin')
@section('page-title', 'Historical accounting sources')
@section('content')
    <div class="d-flex justify-content-between gap-3 flex-wrap mb-3">
        <h2 class="h5">{{ ucfirst(str_replace('_', ' ', $table)) }}</h2>
        <a class="btn btn-light" href="{{ route('admin.business.accounting.report', [$tenant, 'reconciliation']) }}">Reconciliation</a>
    </div>
    <p class="text-secondary">These source records have no captured journal posting event. Review their original documents and opening schedules.</p>
    <div class="card content-card"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Source ID</th><th>Branch ID</th><th>Transaction date</th><th class="text-end">Source amount (₹)</th></tr></thead>
        <tbody>@forelse($records as $record)
            <tr><td>{{ $record->id }}</td><td>{{ $record->branch_id }}</td><td>{{ substr($record->source_date,0,10) }}</td>
                <td class="text-end">{{ \App\Services\Billing\BillingAmounts::format($record->source_amount) }}</td></tr>
        @empty<tr><td colspan="4">No matching historical source records.</td></tr>@endforelse</tbody>
    </table></div></div>
    <div class="mt-3">{{ $records->links() }}</div>
@endsection
