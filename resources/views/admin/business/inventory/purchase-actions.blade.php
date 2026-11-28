@if($section === 'orders')
    @php
        $actions = match ($entry->status) {
            'draft' => ['confirm' => 'Confirm order', 'cancel' => 'Cancel order'],
            'confirmed' => ['cancel' => 'Cancel order'],
            'partially_received' => ['cancel' => 'Cancel outstanding quantities'],
            default => [],
        };
    @endphp
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach($actions as $action => $label)
            <form method="POST" action="{{ route($prefix.'orders.action', [$tenant, $entry->id, $action]) }}">@csrf<button class="btn {{ $action === 'confirm' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</button></form>
        @endforeach
    </div>
@endif
@if(($section === 'orders' && in_array($entry->status, ['confirmed', 'partially_received'], true)) || $section === 'receipts')
    @php
        $receiving = $section === 'orders';
        $lineOptions = $lines->mapWithKeys(function ($line) use ($receiving, $format) {
            $remaining = $line->quantity_milli - ($receiving ? $line->received_milli : $line->returned_milli);
            $item = json_decode($line->item_snapshot, true);
            return $remaining > 0 ? [$line->id => $item['name'].' · '.$format($remaining, 3).' '.$item['unit'].' remaining'] : [];
        });
    @endphp
    @if($lineOptions->isNotEmpty())
        <section class="card content-card mb-3">
            <h2 class="h6 card-header">{{ $receiving ? 'Post goods receipt' : 'Post purchase return' }}</h2>
            <form class="card-body row g-3" method="POST" action="{{ route($prefix.($receiving ? 'receipts.store' : 'returns.store'), [$tenant, $entry->id]) }}">
                @csrf
                @include('admin.business.inventory.request-key')
                <div class="col-12">@include('admin.business.inventory.line-editor', ['lineType' => 'quantity'])</div>
                <label class="col-12"><span class="form-label d-block">{{ $receiving ? 'Notes' : 'Return reason' }}</span><textarea class="form-control" name="notes" maxlength="1000" @required(!$receiving)>{{ old('notes') }}</textarea></label>
                <div class="col-12"><button class="btn btn-primary">{{ $receiving ? 'Post receipt' : 'Post return' }}</button></div>
            </form>
        </section>
    @endif
@elseif($section === 'invoices' && $entry->balance_minor > 0)
    <section class="card content-card">
        <h2 class="h6 card-header">Record supplier payment</h2>
        <form class="card-body row g-3" method="POST" action="{{ route($prefix.'payments.store', [$tenant, $entry->id]) }}">
            @csrf
            @include('admin.business.inventory.request-key')
            <label class="col-md-3"><span class="form-label d-block">Amount (INR)</span><input class="form-control" name="amount" inputmode="decimal" value="{{ old('amount') }}" required></label>
            <label class="col-md-3"><span class="form-label d-block">Payment date</span><input class="form-control" name="paid_on" type="date" min="{{ $entry->invoice_date }}" max="{{ $today }}" value="{{ old('paid_on', $today) }}" required></label>
            <div class="col-md-3">@include('admin.business.inventory.select', ['field' => 'method', 'label' => 'Payment method', 'options' => \App\Models\Billing\SalesPayment::METHODS])</div>
            <label class="col-md-3"><span class="form-label d-block">Payment reference</span><input class="form-control" name="reference" maxlength="120" value="{{ old('reference') }}"></label>
            <label class="col-12"><span class="form-label d-block">Notes</span><textarea class="form-control" name="notes" maxlength="1000">{{ old('notes') }}</textarea></label>
            <div class="col-12"><button class="btn btn-primary">Record payment</button></div>
        </form>
    </section>
@endif
