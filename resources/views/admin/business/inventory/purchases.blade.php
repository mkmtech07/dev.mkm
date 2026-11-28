@extends('layouts.admin')
@section('page-title', $title)
@section('content')
    @php
        $format = \App\Services\Billing\BillingAmounts::format(...);
        $prefix = 'admin.business.purchases.';
        $dateField = ['orders' => 'ordered_on', 'receipts' => 'received_on', 'invoices' => 'invoice_date',
            'payments' => 'paid_on', 'returns' => 'returned_on'][$section];
        $showPrices = $finance || $section === 'orders';
    @endphp
    @include('admin.business.billing.errors')
    @if($entry)
        <section class="card content-card mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2">
                <h2 class="h5 mb-0">{{ $entry->number }}</h2>
                <div class="d-flex gap-3">
                    @if($section === 'invoices') <a href="{{ route($prefix.'invoices.print', [$tenant, $entry->id]) }}">Print purchase invoice</a> @endif
                    <a href="{{ route($prefix.'documents.index', [$tenant, $section]) }}">All {{ strtolower($title) }}</a>
                </div>
            </div>
            <div class="card-body">
                <dl class="row g-2 mb-0">
                    <div class="col-sm-6 col-lg-3"><dt>Date</dt><dd>{{ $entry->$dateField }}</dd></div>
                    <div class="col-sm-6 col-lg-3"><dt>Warehouse</dt><dd>{{ $entry->warehouse }}</dd></div>
                    @if(isset($entry->status)) <div class="col-sm-6 col-lg-3"><dt>Status</dt><dd>{{ str($entry->status)->replace('_', ' ')->headline() }}</dd></div> @endif
                    @if(isset($entry->supplier_snapshot))
                        @php($supplier = json_decode($entry->supplier_snapshot, true))
                        <div class="col-sm-6 col-lg-3"><dt>Supplier</dt><dd><a href="{{ route($prefix.'suppliers.show', [$tenant, $entry->supplier_id]) }}">{{ $supplier['name'] }}</a></dd></div>
                    @endif
                    @foreach(['expected_on' => 'Expected delivery', 'payment_terms' => 'Payment terms', 'supplier_reference' => 'Supplier reference',
                        'payment_status' => 'Payment status', 'method' => 'Payment method', 'reference' => 'Payment reference', 'notes' => 'Notes'] as $field => $label)
                        @if(isset($entry->$field))
                            <div class="col-sm-6 col-lg-3"><dt>{{ $label }}</dt><dd>{{ in_array($field, ['payment_status', 'method'], true) ? str($entry->$field)->replace('_', ' ')->headline() : $entry->$field }}</dd></div>
                        @endif
                    @endforeach
                    @foreach($related as $type => $documents)
                        @if($documents->isNotEmpty())
                            <div class="col-sm-6 col-lg-3"><dt>{{ \App\Http\Controllers\Admin\Inventory\PurchaseController::SECTIONS[$type] }}</dt>
                                <dd>@foreach($documents as $ref)<a class="me-2" href="{{ route($prefix.'documents.show', [$tenant, $type, $ref->id]) }}">{{ $ref->number }}</a>@endforeach</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
            </div>
            @if($lines->isNotEmpty()) @include('admin.business.inventory.purchase-lines') @endif
            @if($showPrices && (isset($entry->total_minor) || isset($entry->amount_minor)))
                <div class="card-footer d-flex flex-wrap gap-3">
                    @if(isset($entry->total_minor))
                        <span>Subtotal <strong>₹{{ $format($entry->taxable_minor) }}</strong></span>
                        <span>GST <strong>₹{{ $format($entry->cgst_minor + $entry->sgst_minor + $entry->utgst_minor + $entry->igst_minor) }}</strong></span>
                    @endif
                    @foreach(['total_minor' => 'Total', 'amount_minor' => 'Payment amount', 'paid_minor' => 'Paid', 'credited_minor' => 'Credits',
                        'balance_minor' => 'Outstanding', 'applied_minor' => 'Applied to invoice'] as $field => $label)
                        @if(isset($entry->$field)) <span>{{ $label }} <strong>₹{{ $format($entry->$field) }}</strong></span> @endif
                    @endforeach
                    @if(isset($entry->applied_minor))
                        <span>{{ $entry->invoice_id ? 'Unapplied supplier credit' : 'Pending invoice linkage' }} <strong>₹{{ $format($entry->total_minor - $entry->applied_minor) }}</strong></span>
                    @endif
                </div>
            @endif
        </section>
        @if($canWrite)
            @include('admin.business.inventory.purchase-actions')
        @endif
    @else
        @if($canWrite && $section === 'orders')
            <details class="card content-card mb-3" @if($errors->any()) open @endif>
                <summary class="card-header fw-semibold">New purchase order</summary>
                @if($suppliers->isEmpty() || $warehouses->isEmpty() || $items->isEmpty())
                    <div class="card-body text-secondary">Set up an active supplier, branch warehouse and tracked product before creating a purchase order.</div>
                @else
                    @include('admin.business.inventory.purchase-form', ['linked' => false])
                @endif
            </details>
        @elseif($canWrite && $section === 'invoices')
            <details class="card content-card mb-3" @if(old('receipt_id')) open @endif>
                <summary class="card-header fw-semibold">Invoice from goods receipt</summary>
                @if($receipts->isEmpty())
                    <div class="card-body text-secondary">No posted goods receipts are available to invoice.</div>
                @else
                    @include('admin.business.inventory.purchase-form', ['linked' => true])
                @endif
            </details>
            <details class="card content-card mb-3" @if($errors->any() && !old('receipt_id')) open @endif>
                <summary class="card-header fw-semibold">Invoice for untracked goods or services</summary>
                @if($suppliers->isEmpty() || $warehouses->isEmpty() || $items->isEmpty())
                    <div class="card-body text-secondary">Set up an active supplier, branch warehouse and untracked item to record this invoice.</div>
                @else
                    @include('admin.business.inventory.purchase-form', ['linked' => false])
                @endif
            </details>
        @endif
        <section class="card content-card">
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Document</th><th>Date</th><th>Warehouse</th><th>Status / reference</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr><td><a href="{{ route($prefix.'documents.show', [$tenant, $section, $row->id]) }}">{{ $row->number }}</a></td>
                            <td>{{ $row->$dateField }}</td><td>{{ $row->warehouse }}</td>
                            <td>{{ str($row->status ?? $row->payment_status ?? $row->supplier_reference ?? $row->reference ?? 'Posted')->replace('_', ' ')->headline() }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary p-4">No {{ strtolower($title) }} in this branch scope.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @if($rows->hasPages()) <div class="card-footer">{{ $rows->links('pagination::bootstrap-5') }}</div> @endif
        </section>
    @endif
@endsection
