@extends('layouts.admin')
@section('page-title', 'Quotation details')
@section('content')
    @include('admin.business.billing.errors')
    @php
        $state = $quote->effectiveStatus();
        $money = \App\Services\Billing\BillingAmounts::format(...);
        $review = [
            'send' => 'Mark as sent', 'accept' => 'Record acceptance', 'reject' => 'Record rejection', 'cancel' => 'Cancel quotation',
            'revise' => 'Create revision', 'expire' => 'Record expiry',
        ];
        $actions = match ($state) {
            'draft' => ['cancel'],
            'finalized' => ['send', 'accept', 'reject', 'cancel', 'revise'],
            'sent' => ['accept', 'reject', 'cancel', 'revise'],
            'accepted' => ['cancel', 'revise'],
            'rejected' => ['revise'],
            'expired' => $quote->status === 'expired' ? ['revise'] : ['revise', 'expire'],
            'converted' => $invoice?->status === 'draft' ? ['revise'] : [],
            default => [],
        };
        $summary = implode("\n", array_filter([
            $quote->title.' '.$quote->reference().($quote->revision_number ? ' · Revision '.$quote->revision_number : ''),
            $quote->supplier['legal_name'].' · '.$quote->supplier['branch_name'], $quote->subject,
            'For '.$quote->recipient['name'], 'Valid through '.$quote->valid_until->toDateString(),
            ...$quote->lines->map(fn ($line) => $line->item_snapshot['name'].' × '.$money($line->quantity_milli, 3).' '.$line->item_snapshot['unit'])->all(),
            'Total INR '.$money($quote->total_minor), $quote->payment_terms, $quote->delivery_terms, $quote->customer_notes,
        ]));
    @endphp
    <div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
        <div>
            <h2 class="h4 mb-1">{{ $quote->title }} {{ $quote->reference() }} <span class="badge text-bg-light">{{ ucfirst($state) }}</span></h2>
            <div class="text-secondary">{{ $quote->recipient['name'] }} · {{ $quote->supplier['branch_name'] }} · {{ $quote->salesperson->name }}</div>
            <div class="small text-secondary">Dated {{ $quote->quotation_date->toDateString() }} · Valid through {{ $quote->valid_until->toDateString() }}
                @if($quote->revision_number) · Revision {{ $quote->revision_number }} @endif</div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-start">
            <a class="btn btn-light" href="{{ route('admin.business.quotations.index', $tenant) }}">Quotations</a>
            <a class="btn btn-outline-primary" href="{{ route('admin.business.quotations.document', [$tenant, $quote, 'print']) }}" target="_blank" rel="noopener">Print preview</a>
            <a class="btn btn-outline-primary" href="{{ route('admin.business.quotations.document', [$tenant, $quote, 'pdf']) }}">Download PDF</a>
            @if($canManage && $state === 'draft')<a class="btn btn-primary" href="{{ route('admin.business.quotations.edit', [$tenant, $quote]) }}">Edit draft</a>@endif
            @if($invoice)<a class="btn btn-outline-primary" href="{{ route('admin.business.billing.invoices.show', [$tenant, $invoice]) }}">
                {{ ($invoice->quotation_terms['withdrawn'] ?? false) ? 'Withdrawn invoice draft' : ($invoice->number ?? 'Invoice draft') }}</a>@endif
        </div>
    </div>
    <div class="row g-3 mb-3">
        <section class="col-lg-8"><div class="card content-card h-100">
            <div class="card-header"><h3 class="h6 mb-0">{{ $quote->subject ?: 'Quoted items' }}</h3></div>
            <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Item</th><th>Quantity</th><th>Unit price</th><th>Discount</th><th>GST rate</th><th class="text-end">Line total</th></tr></thead>
                <tbody>@foreach($quote->lines as $line)
                    <tr><td>{{ $line->item_snapshot['name'] }}<div class="small text-secondary">{{ $line->item_snapshot['code'] }} @if($line->item_snapshot['hsn_sac']) · {{ $line->item_snapshot['hsn_sac'] }} @endif</div></td>
                        <td>{{ $money($line->quantity_milli, 3) }} {{ $line->item_snapshot['unit'] }}</td><td>₹{{ $money($line->unit_price_minor) }}</td>
                        <td>₹{{ $money($line->discount_minor) }}</td><td>{{ $money($line->tax_bps) }}% @if($line->tax_inclusive && $line->tax_bps)<span class="small">inclusive</span>@endif</td>
                        <td class="text-end text-nowrap">₹{{ $money($line->total_minor) }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </div></section>
        <section class="col-lg-4"><div class="card content-card h-100">
            <div class="card-header"><h3 class="h6 mb-0">Quotation value</h3></div>
            <div class="card-body">@include('admin.business.quotations.amounts', ['print' => false])</div>
        </div></section>
    </div>
    @if($canManage || ($canConvert && $state === 'accepted'))
        <section class="card content-card mb-3">
            <div class="card-header"><h3 class="h6 mb-0">Quotation actions</h3></div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2">
                    @if($canManage)
                        @include('admin.business.quotations.action', ['action' => 'duplicate', 'label' => 'Duplicate'])
                        @if($state === 'draft')@include('admin.business.quotations.action', ['action' => 'finalize', 'label' => 'Finalize quotation'])@endif
                    @endif
                    @if($canConvert && $state === 'accepted')@include('admin.business.quotations.action', ['action' => 'convert', 'label' => 'Convert to invoice draft', 'style' => 'btn-primary'])@endif
                </div>
                @if($canManage)
                    <div class="row g-2 mt-2">
                        @foreach($actions as $action)
                            <details class="col-lg-4"><summary class="text-primary">{{ $review[$action] }}</summary>
                                @if($action === 'revise')<p class="small text-secondary mb-1 mt-2">The current version will be superseded.@if($state === 'converted') Its unissued invoice draft will be withdrawn. @endif</p>@endif
                                @include('admin.business.quotations.action', ['action' => $action, 'label' => $review[$action], 'formClass' => 'border rounded p-2 my-2'])
                            </details>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif
    <div class="row g-3 mb-3">
        <section class="col-lg-6"><div class="card content-card h-100">
            <div class="card-header"><h3 class="h6 mb-0">Terms and recipient</h3></div>
            <div class="card-body">
                <p>Place of supply {{ \App\Services\Billing\Gst::STATES[$quote->place_of_supply] }}</p>
                @if($quote->recipient['address'])<p><strong>Billing address</strong><br>{!! nl2br(e($quote->recipient['address'])) !!}</p>@endif
                @if($quote->recipient['delivery_address'] && $quote->recipient['delivery_address'] !== $quote->recipient['address'])<p><strong>Delivery address</strong><br>{!! nl2br(e($quote->recipient['delivery_address'])) !!}</p>@endif
                @if($quote->delivery_date)<p>Estimated delivery {{ $quote->delivery_date->toDateString() }}</p>@endif
                @foreach(['terms' => 'Terms and conditions', 'payment_terms' => 'Payment terms', 'delivery_terms' => 'Delivery terms',
                    'customer_notes' => 'Customer-facing notes', 'internal_notes' => 'Internal notes', 'signatory' => 'Authorized signatory'] as $field => $label)
                    @if($quote->$field)<p class="text-break"><strong>{{ $label }}</strong><br>{!! nl2br(e($quote->$field)) !!}</p>@endif
                @endforeach
            </div>
        </div></section>
        <section class="col-lg-6"><div class="card content-card h-100">
            <div class="card-header"><h3 class="h6 mb-0">Share quotation summary</h3></div>
            <div class="card-body" data-quotation-summary>
                <textarea class="form-control mb-2" rows="7" aria-label="Customer-facing quotation summary" readonly>{{ $summary }}</textarea>
                <button type="button" class="btn btn-outline-primary" data-copy-summary>Copy summary</button>
                <span class="small text-secondary ms-2" role="status" data-copy-status></span>
            </div>
        </div></section>
    </div>
    <section class="card content-card mb-3"><div class="card-header"><h3 class="h6 mb-0">Revision history</h3></div>
        <div class="list-group list-group-flush">@foreach($revisions as $revision)
            <a class="list-group-item list-group-item-action" href="{{ route('admin.business.quotations.show', [$tenant, $revision]) }}">
                {{ $revision->revision_number ? 'Revision '.$revision->revision_number : 'Original' }} · {{ $revision->reference() }} · {{ ucfirst($revision->effectiveStatus()) }}</a>
        @endforeach</div>
    </section>
    <section class="card content-card"><div class="card-header"><h3 class="h6 mb-0">Audit history</h3></div>
        <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Action</th><th>Actor</th><th>Time (IST)</th><th>Details</th></tr></thead>
            <tbody>@foreach($history as $event)
                @php($audit = json_decode($event->details, true, flags: JSON_THROW_ON_ERROR))
                <tr><td>{{ ucfirst(str_replace('_', ' ', $event->action)) }} @if($event->from_status) · {{ ucfirst($event->from_status) }} → {{ ucfirst($event->to_status) }} @endif</td>
                    <td>{{ $event->actor }}</td><td>{{ \Illuminate\Support\Carbon::parse($event->created_at)->setTimezone('Asia/Kolkata')->format('d M Y, H:i') }}</td>
                    <td class="text-break">@foreach(['reason', 'recipient', 'reference'] as $field)
                        @if(!empty($audit[$field]))<div>{{ ucfirst($field) }} · {{ $audit[$field] }}</div>@endif
                    @endforeach</td></tr>
            @endforeach</tbody>
        </table></div>
        @if($history->hasPages())<div class="card-footer">{{ $history->links() }}</div>@endif
    </section>
@endsection
