@extends('layouts.admin')
@section('page-title', $invoice ? 'Edit Invoice Draft' : 'Create Sales Invoice')
@section('content')
    @php
        $url = $invoice ? route('admin.business.billing.invoices.update', [$tenant, $invoice]) : route('admin.business.billing.invoices.store', $tenant);
        $defaults = [
            'customer_id' => $invoice?->customer_id, 'recipient_name' => $invoice && !$invoice->customer_id && $invoice->recipient['name'] !== 'Walk-in customer' ? $invoice->recipient['name'] : '',
            'recipient_address' => $invoice?->recipient['address'], 'delivery_address' => $invoice?->recipient['delivery_address'],
            'invoice_date' => $invoice?->invoice_date?->toDateString() ?? today(\App\Services\Billing\Gst::TIMEZONE)->toDateString(),
            'due_date' => $invoice?->due_date?->toDateString(), 'place_of_supply' => $invoice?->place_of_supply ?? ($supplier['state_code'] ?? ''),
            'notes' => $invoice?->notes ?? ($supplier['invoice_notes'] ?? ''), 'payment_terms' => $invoice?->payment_terms ?? ($supplier['payment_terms'] ?? ''),
            'rounding' => \App\Services\Billing\BillingAmounts::format($invoice?->rounding_minor),
        ];
        $value = fn (string $key) => is_scalar($input = old($key, $defaults[$key] ?? '')) ? $input : '';
        $rows = $invoice?->lines->map(fn ($line) => [
            'item_id' => $line->item_id, 'quantity' => \App\Services\Billing\BillingAmounts::format($line->quantity_milli, 3),
            'unit_price' => \App\Services\Billing\BillingAmounts::format($line->unit_price_minor), 'discount_type' => $line->discount_type,
            'discount' => \App\Services\Billing\BillingAmounts::format($line->discount_input),
        ])->all() ?? [[]];
        $submittedRows = old('lines');
        if (is_array($submittedRows)) {
            $rows = array_values(array_filter(array_slice($submittedRows, 0, 100), 'is_array')) ?: [[]];
        }
    @endphp
    @if($profileError)
        <div class="alert alert-warning">{{ $profileError }} @if($canConfigure)<a href="{{ route('admin.business.billing.settings', $tenant) }}">Open billing settings</a>@endif</div>
    @endif
    @if($items->isEmpty())
        <div class="alert alert-warning">The item catalog has no active items. <a href="{{ route('admin.business.billing.items.index', $tenant) }}">Open items</a></div>
    @endif
    <form class="card content-card" method="POST" action="{{ $url }}">
        @csrf
        @if($invoice) @method('PUT') @endif
        <input type="hidden" name="branch_id" value="{{ $branch->id }}">
        <input type="hidden" name="draft_key" value="{{ is_string(old('draft_key')) ? old('draft_key') : $draftKey }}">
        <input type="hidden" name="supply_type" value="domestic">
        <div class="card-header">
            <h2 class="h5 mb-1">{{ $branch->name }}</h2>
            @if($supplier)<p class="text-secondary small mb-0">{{ $supplier['legal_name'] }} · {{ $supplier['registered'] ? 'Domestic GST' : 'Unregistered supplier' }}</p>@endif
        </div>
        @include('admin.business.billing.errors')
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="customer_id">Customer</label><select class="form-select" id="customer_id" name="customer_id"><option value="">Walk-in customer</option>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected((string) $value('customer_id') === (string) $customer->id)>{{ $customer->name }} · {{ $customer->code }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label" for="recipient_name">Walk-in name</label><input class="form-control" id="recipient_name" name="recipient_name" value="{{ $value('recipient_name') }}" maxlength="255"></div>
                @foreach(['recipient_address' => 'Billing address', 'delivery_address' => 'Delivery or service address'] as $field => $label)
                    <div class="col-md-6"><label class="form-label" for="{{ $field }}">{{ $label }}</label><textarea class="form-control" id="{{ $field }}" name="{{ $field }}" rows="2" maxlength="500" placeholder="Uses the customer record when blank">{{ $value($field) }}</textarea></div>
                @endforeach
                @foreach(['invoice_date' => 'Invoice date', 'due_date' => 'Due date'] as $field => $label)
                    <div class="col-md-3"><label class="form-label" for="{{ $field }}">{{ $label }}</label><input class="form-control" type="date" id="{{ $field }}" name="{{ $field }}" value="{{ $value($field) }}" @required($field === 'invoice_date')></div>
                @endforeach
                <div class="col-md-6"><label class="form-label" for="place_of_supply">Place of supply</label>
                    <select class="form-select" id="place_of_supply" name="place_of_supply" required><option value="">Select state</option>@foreach(\App\Services\Billing\Gst::STATES as $code => $state)<option value="{{ $code }}" @selected((string) $value('place_of_supply') === (string) $code)>{{ $code }} · {{ $state }}</option>@endforeach</select>
                    <div class="form-text">Use the delivery state for ordinary goods sales or the recipient state for supported services. Use the supplier state for an unaddressed counter sale.</div>
                </div>
            </div>
            <h3 class="h6 mt-4">Invoice lines</h3>
            <div id="invoice-lines">
                @foreach($rows as $index => $row)
                    @include('admin.business.billing.invoices.line-form', compact('index', 'row'))
                @endforeach
            </div>
            <template id="invoice-line-template">@include('admin.business.billing.invoices.line-form', ['index' => '__ROW__', 'row' => []])</template>
            <button class="btn btn-sm btn-outline-primary mb-4" type="button" id="add-invoice-line">Add line</button>
            <div class="row g-3">
                <div class="col-md-3"><label class="form-label" for="rounding">Rounding (INR)</label><input class="form-control" id="rounding" name="rounding" inputmode="decimal" value="{{ $value('rounding') }}"><div class="form-text">Between −0.99 and 0.99.</div></div>
                @foreach(['notes' => 'Notes', 'payment_terms' => 'Payment terms'] as $field => $label)
                    <div class="col-md"><label class="form-label" for="{{ $field }}">{{ $label }}</label><textarea class="form-control" name="{{ $field }}" id="{{ $field }}" rows="2">{{ $value($field) }}</textarea></div>
                @endforeach
            </div>
        </div>
        <div class="card-footer d-flex gap-2"><button class="btn btn-primary" @disabled($profileError || $items->isEmpty())>Save draft</button><a class="btn btn-light" href="{{ route('admin.business.billing.invoices.index', $tenant) }}">Cancel</a></div>
    </form>
    <script>
        (() => {
            const lines = document.getElementById('invoice-lines');
            const template = document.getElementById('invoice-line-template');
            const add = document.getElementById('add-invoice-line');
            const renumber = () => {
                Array.from(lines.children).forEach((row, index) => {
                    row.querySelectorAll('[name]').forEach(field => {
                        field.name = field.name.replace(/^lines\[[^\]]+\]/, 'lines[' + index + ']');
                    });
                });
                add.disabled = lines.children.length >= 100;
                lines.querySelectorAll('[data-remove-line]').forEach(button => {
                    button.disabled = lines.children.length === 1;
                });
            };
            add.addEventListener('click', () => {
                if (lines.children.length >= 100) return;
                lines.append(template.content.cloneNode(true));
                renumber();
                lines.lastElementChild.querySelector('select').focus();
            });
            lines.addEventListener('click', event => {
                const remove = event.target.closest('[data-remove-line]');
                if (remove && lines.children.length > 1) {
                    remove.closest('[data-invoice-line]').remove();
                    renumber();
                    add.focus();
                }
            });
            renumber();
        })();
    </script>
@endsection
