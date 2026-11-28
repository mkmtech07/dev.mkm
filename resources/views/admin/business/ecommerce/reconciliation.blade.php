<section class="card content-card p-3 mt-4">
    <h2 class="h5">Online reconciliation</h2>
    <div class="row g-3">
        <dl class="col-md-6 mb-0">
            @foreach([
                'Pending manual submissions' => $summary->pending_count.' · '.$money($summary->pending_minor),
                'Confirmed manual receipts' => $money($summary->confirmed_minor),
                'Advances received' => $money($summary->received_advance_minor),
                'Advances applied to invoices' => $money($summary->applied_advance_minor),
                'Advances refunded' => $money($summary->advance_refund_minor),
                'Advance liability balance' => $money($summary->advance_balance_minor),
                'Remaining customer balances' => $money($summary->remaining_minor),
                'Refunds on fully refunded orders' => $money($summary->fully_refunded_minor),
                'Refunds on other orders' => $money($summary->partially_refunded_minor),
            ] as $label => $value)
                <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
            @endforeach
        </dl>
        <dl class="col-md-6 mb-0">
            @php($rate = fn ($count, $total) => $total ? number_format(100 * $count / $total, 1).'%' : '—')
            @foreach([
                'Cancellation rate' => $rate($summary->cancelled, $summary->order_count),
                'Completed orders with a return request' => $rate($summary->returned_orders, $summary->completed),
                'Linked invoices' => $summary->linked_invoices,
                'Invoice status or amount differences' => $summary->invoice_differences,
                'Tracked line quantity (milliunits)' => $summary->tracked_milli,
                'Active / released / consumed (milliunits)' => $summary->active_milli.' / '.$summary->released_milli.' / '.$summary->consumed_milli,
                'Stock sold (milliunits)' => $summary->sold_milli,
                'Orders with reservation or movement differences' => $summary->stock_differences,
            ] as $label => $value)
                <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
            @endforeach
        </dl>
    </div>
</section>
@if($tenders->isNotEmpty())
    <section class="card content-card p-3 mt-4">
        <h2 class="h5">Actual payment and refund methods</h2>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Method</th><th>Pending claims</th><th>Confirmed receipts</th><th>Refunds</th><th>Net funds</th></tr></thead>
            <tbody>@foreach($tenders as $tender)
                <tr><td>{{ \App\Models\Billing\SalesPayment::METHODS[$tender->method] }}</td><td>{{ $money($tender->claimed) }}</td>
                    <td>{{ $money($tender->received) }}</td><td>{{ $money($tender->refunded) }}</td><td>{{ $money($tender->received - $tender->refunded) }}</td></tr>
            @endforeach</tbody>
        </table></div>
    </section>
@endif
@if($sources->isNotEmpty())
    <section class="card content-card mt-4 p-3">
        <h2 class="h5">Accounting sources</h2>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Source</th><th>Status</th><th>Source events</th><th>Linked journals</th></tr></thead>
            <tbody>
            @foreach($sources as $source)
                <tr><td>{{ ucfirst(str_replace('_', ' ', $source->source_type)) }}</td><td>{{ ucfirst($source->status) }}</td>
                    <td>{{ $source->source_count }}</td><td>{{ $source->journal_count }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </section>
@endif
@if($daily->isNotEmpty())
    <section class="card content-card mt-4 p-3">
        <h2 class="h5">Orders by date and status</h2>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Placed date (IST)</th><th>Order status</th><th>Orders</th><th>Order value</th></tr></thead>
            <tbody>
            @foreach($daily as $day)
                <tr><td>{{ $day->order_day }}</td><td>{{ ucfirst($day->status) }}</td><td>{{ $day->order_count }}</td><td>{{ $money($day->order_value) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        {{ $daily->links() }}
    </section>
@endif
