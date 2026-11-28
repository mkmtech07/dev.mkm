@extends('layouts.admin')
@section('title', 'Integration Health')
@section('page-title', 'Integration Health')
@section('content')
<p>Current records for {{ $context->branch?->name ?? 'all branches' }}. Review differences in the source workspace.</p>
@php
    $groups = [
        'sales_stock' => ['Invoice and stock movements', 'inventory.movements.index', []],
        'pos' => ['POS and Billing', 'pos.reports.index', []],
        'ecommerce' => ['E-commerce fulfillment', 'ecommerce.index', []],
        'purchases' => ['Purchase receipts and invoices', 'purchases.documents.index', ['receipts']],
        'accounting' => ['Accounting source postings', 'accounting.report', ['reconciliation']],
        'payroll' => ['Payroll and Accounting', 'payroll.reconciliation', []],
        'crm' => ['CRM quotation and invoice links', 'crm.attribution', []],
        'cost_allocations' => ['Budget and cost center allocations', 'erp.reports', ['report' => 'cost-lines']],
        'depreciation' => ['Depreciation reconciliation', 'erp.assets', []],
        'project_links' => ['Project attribution', 'erp.reports', ['report' => 'project-finances']],
        'asset_acquisitions' => ['Asset acquisition references', 'erp.assets', []],
        'requisitions' => ['Requisitions and purchase orders', 'erp.requisitions', []],
    ];
@endphp
<div class="row g-3">
    @foreach($checks as $key => $metrics)
        @php([$title, $route, $arguments] = $groups[$key])
        <section class="col-md-6 col-xl-4"><div class="card content-card p-3 h-100">
            <h2 class="h5">{{ $title }}</h2>
            <dl>
                @foreach($metrics as $label => $count)
                    <div class="d-flex justify-content-between gap-2">
                        <dt class="fw-normal">{{ \Illuminate\Support\Str::headline($label) }}</dt>
                        <dd class="fw-semibold">{{ number_format($count) }}</dd>
                    </div>
                @endforeach
            </dl>
            <a class="mt-auto" href="{{ route('admin.business.'.$route, [$tenant, ...$arguments]) }}">Review source</a>
        </div></section>
    @endforeach
</div>
@endsection
