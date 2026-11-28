@extends('layouts.admin')
@section('page-title', 'Preview accounting commencement')
@section('content')
    @include('admin.business.billing.errors')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <p>{{ $context->branch?->name ?? 'Business-level' }} · {{ $data['starts_on'] }} · Fiscal month {{ $data['year_start_month'] }}</p>
    <div class="card content-card mb-3"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Account</th><th>Opening party</th><th class="text-end">Debit (₹)</th><th class="text-end">Credit (₹)</th></tr></thead>
        <tbody>@forelse($lines as $line)
            <tr><td>{{ $accounts[$line['account_id']]->name }}</td><td>{{ $line['customer_id'] ? 'Customer #'.$line['customer_id'] : ($line['supplier_id'] ? 'Supplier #'.$line['supplier_id'] : '—') }}</td>
                <td class="text-end">{{ $money(max(0,$line['amount_minor'])) }}</td><td class="text-end">{{ $money(max(0,-$line['amount_minor'])) }}</td></tr>
        @empty<tr><td colspan="4">No opening journal was entered for this scope.</td></tr>@endforelse</tbody>
    </table></div></div>
    <form class="card content-card" method="POST" action="{{ route('admin.business.accounting.initialize', $tenant) }}">
        @include('admin.business.accounting.scope')
        @foreach(['starts_on','year_start_month','evidence'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $data[$field] }}">@endforeach
        @foreach($data['lines'] ?? [] as $index => $row)
            @foreach($row as $field => $value)<input type="hidden" name="lines[{{ $index }}][{{ $field }}]" value="{{ $value }}">@endforeach
        @endforeach
        <div class="card-body">
            <p>{{ $data['evidence'] }}</p>
            <label class="form-check"><input class="form-check-input" name="confirmed" type="checkbox" value="1" required>I confirm the opening balances, mappings and commencement date.</label>
        </div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-primary">Initialize accounting</button>
            <a class="btn btn-light" href="{{ route('admin.business.accounting.settings', $tenant) }}">Back to settings</a>
        </div>
    </form>
@endsection
