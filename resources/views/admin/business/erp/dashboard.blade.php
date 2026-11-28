@extends('layouts.admin')
@section('title', 'Enterprise Dashboard')
@section('page-title', 'Enterprise Dashboard')
@section('content')
@include('admin.business.erp.window')
@php
    $groups = [
        'billing' => ['Billing', ['billing.reports.index', ['from' => $window->from, 'to' => $window->to]], [
            'issued' => ['Issued invoices'], 'invoice_value_minor' => ['Issued invoice value incl. tax', true],
            'credit_value_minor' => ['Sales credits incl. tax', true], 'net_issued_ex_tax_minor' => ['Net issued invoice value excl. tax', true],
            'net_payments_minor' => ['Net invoice payments recorded', true], 'current_receivables_minor' => ['Current customer receivables', true],
        ]],
        'accounting' => ['Posted Accounting', ['accounting.report', ['profit', 'from' => $window->from, 'to' => $window->to]], [
            'revenue' => ['Net recognized sales revenue', true], 'gross_profit' => ['Gross profit', true], 'expenses' => ['Operating expenses', true],
            'net_profit' => ['Net profit', true], 'cash' => ['Cash at end of range', true], 'bank' => ['Bank at end of range', true],
        ]],
        'inventory' => ['Inventory now', ['inventory.stock.index', []], [
            'low_stock' => ['Low-stock items'], 'out_of_stock' => ['Out-of-stock items'], 'value_minor' => ['Stock valuation', true],
        ]],
        'purchases' => ['Purchases', ['purchases.documents.index', ['orders']], [
            'open_orders' => ['Open purchase orders now'], 'invoice_value_minor' => ['Purchase invoice value incl. tax', true],
            'current_payables_minor' => ['Current supplier payables', true],
        ]],
        'quotations' => ['Quotations', ['quotations.index', []], [
            'pending' => ['Pending quotations'], 'pending_value_minor' => ['Pending quotation value incl. tax', true],
        ]],
        'crm' => ['CRM pipeline', ['crm.board', []], [
            'open' => ['Open opportunity count now'], 'pipeline_value_minor' => ['Open opportunity value now', true],
            'weighted_forecast_minor' => ['Weighted value expected within range', true],
        ]],
        'support' => ['Customer support', ['crm.support.index', []], [
            'open' => ['Open tickets now'], 'breached' => ['Open tickets past an SLA now'], 'opened' => ['Tickets created within range'],
        ]],
        'payroll' => ['Payroll', ['payroll.reports', ['departments']], [
            'employer_cost_minor' => ['Finalized employer cost for payroll periods in range', true],
            'outstanding_salary_minor' => ['Current outstanding salaries', true],
            'outstanding_deductions_minor' => ['Current unsettled deductions and contributions', true],
        ]],
        'approvals' => ['Approval Inbox', ['erp.approvals', []], [
            'awaiting_review' => ['Items awaiting review now'],
        ]],
    ];
    $money = fn ($minor) => '₹'.\App\Services\Billing\BillingAmounts::format((int) $minor);
@endphp
<div class="row g-3">
    @foreach($groups as $key => [$title, [$route, $arguments], $labels])
        @isset($sections[$key])
            <section class="col-md-6 col-xl-4">
                <div class="card content-card p-3 h-100">
                    <h2 class="h5">{{ $title }}</h2>
                    <dl class="mb-2">
                        @foreach($labels as $metric => [$label])
                            @isset($sections[$key][$metric])
                                <div class="d-flex justify-content-between gap-2">
                                    <dt class="fw-normal">{{ $label }}</dt>
                                    <dd class="fw-semibold text-end">{{ !empty($labels[$metric][1]) ? $money($sections[$key][$metric]) : number_format($sections[$key][$metric]) }}</dd>
                                </div>
                            @endisset
                        @endforeach
                    </dl>
                    <a class="mt-auto" href="{{ route('admin.business.'.$route, [$tenant, ...$arguments]) }}">Open {{ $title }}</a>
                </div>
            </section>
        @endisset
    @endforeach
    @isset($sections['ecommerce'])
        <section class="col-md-6 col-xl-4"><div class="card content-card p-3 h-100">
            <h2 class="h5">E-commerce order value</h2>
            <ul class="list-unstyled">
                @forelse($sections['ecommerce'] as $row)
                    <li>{{ \Illuminate\Support\Str::headline($row['status']) }} · {{ $row['orders'] }} · {{ $money($row['order_value_minor']) }}</li>
                @empty
                    <li>No orders within this date range.</li>
                @endforelse
            </ul>
            <a class="mt-auto" href="{{ route('admin.business.ecommerce.index', $tenant) }}">Open E-commerce orders</a>
        </div></section>
    @endisset
    @isset($sections['hr'])
        <section class="col-md-6 col-xl-4"><div class="card content-card p-3 h-100">
            <h2 class="h5">Recorded attendance days</h2>
            <ul class="list-unstyled">
                @forelse($sections['hr'] as $status => $count)
                    <li>{{ \Illuminate\Support\Str::headline($status) }} · {{ $count }}</li>
                @empty
                    <li>No attendance within this date range.</li>
                @endforelse
            </ul>
            <a class="mt-auto" href="{{ route('admin.business.hr.reports', [$tenant, 'attendance', 'from' => $window->from, 'to' => $window->to]) }}">Open attendance report</a>
        </div></section>
    @endisset
</div>
@if(!$sections)
    <p class="card content-card p-3">There are no authorized source metrics to show for this workspace.</p>
@endif
@endsection
