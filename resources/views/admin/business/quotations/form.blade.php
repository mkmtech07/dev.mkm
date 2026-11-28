@extends('layouts.admin')
@section('page-title', $quote ? 'Edit quotation draft' : 'Create quotation')
@section('content')
    @include('admin.business.billing.errors')
    @if($profileError)<p class="alert alert-warning">{{ $profileError }}</p>@endif
    <form method="POST" data-quotation-form data-preview-url="{{ route('admin.business.quotations.preview', $tenant) }}"
        action="{{ $quote ? route('admin.business.quotations.update', [$tenant, $quote]) : route('admin.business.quotations.store', $tenant) }}">
        @csrf
        @if($quote)@method('PUT')@endif
        <input type="hidden" name="branch_id" value="{{ $branch->id }}">
        @if($origin)<input type="hidden" name="crm_opportunity_id" value="{{ $origin->id }}">@endif
        <input type="hidden" name="draft_key" value="{{ old('draft_key', $defaults['draft_key']) }}">
        @if($quote)<input type="hidden" name="version" value="{{ old('version', $quote->version) }}">
            @if(old('version', $quote->version) != $quote->version)
                <p class="alert alert-warning">The saved draft changed. <a href="{{ route('admin.business.quotations.edit', [$tenant, $quote]) }}">Reload the current draft</a>.</p>
            @endif
        @endif
        <div class="row g-3 mb-3">
            <section class="col-xl-7"><div class="card content-card h-100">
                <div class="card-header"><h2 class="h6 mb-0">Customer</h2></div>
                <div class="card-body">
                    <input type="hidden" name="customer_id" value="{{ $customer?->id }}">
                    <p data-selected-customer class="fw-semibold mb-2">{{ $customer ? $customer->name.' · '.$customer->code : 'Choose a customer' }}</p>
                    <div data-quotation-lookup="customer" data-url="{{ route('admin.business.quotations.lookup', [$tenant, 'customers']) }}">
                        <label class="form-label w-100 mb-2">Customer name, code or phone<input class="form-control" type="search" data-query maxlength="100" autocomplete="off"></label>
                        <div class="list-group" data-results></div><p class="small text-secondary mb-1" data-lookup-status role="status"></p>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-more hidden>More customers</button>
                    </div>
                    <details class="my-2" data-quick-customer data-url="{{ route('admin.business.quotations.customers.store', $tenant) }}">
                        <summary class="text-primary">Quick add customer</summary>
                        <div class="row g-2 mt-1">
                            <label class="col-sm-5">Name<input class="form-control" data-customer-field="name" maxlength="255"></label>
                            <label class="col-sm-4">Phone<input class="form-control" type="tel" data-customer-field="mobile" maxlength="40"></label>
                            <label class="col-sm-3">Type<select class="form-select" data-customer-field="type"><option value="individual">Individual</option><option value="business">Business</option></select></label>
                            <div class="col-12"><button type="button" class="btn btn-sm btn-primary" data-customer-create>Create and select</button>
                                <a class="btn btn-sm btn-link" href="{{ route('admin.business.customers.create', $tenant) }}" target="_blank" rel="noopener">Full customer form</a></div>
                            <p class="small text-danger mb-0" data-customer-status role="status"></p>
                        </div>
                    </details>
                    <details @if(old('recipient_address', $defaults['recipient_address'] ?? null) || old('delivery_address', $defaults['delivery_address'] ?? null)) open @endif>
                        <summary class="text-primary">Billing and shipping address overrides</summary>
                        <p class="small text-secondary mt-2 mb-1">Blank fields use the addresses saved on the selected customer.</p>
                        <div class="row g-2">
                            <label class="col-md-6">Billing<textarea class="form-control" name="recipient_address" maxlength="500" rows="2">{{ old('recipient_address', $defaults['recipient_address'] ?? null) }}</textarea></label>
                            <label class="col-md-6">Shipping<textarea class="form-control" name="delivery_address" maxlength="500" rows="2">{{ old('delivery_address', $defaults['delivery_address'] ?? null) }}</textarea></label>
                        </div>
                    </details>
                </div>
            </div></section>
            <section class="col-xl-5"><div class="card content-card h-100">
                <div class="card-header"><h2 class="h6 mb-0">Quotation details</h2></div>
                <div class="card-body row g-2">
                    <label class="col-12">Subject or reference<input class="form-control" name="subject" maxlength="255" value="{{ old('subject', $defaults['subject'] ?? null) }}"></label>
                    <label class="col-md-6">Billing profile<select class="form-select" name="billing_profile_id" required>
                        @if($profile)<option value="{{ $profile->id }}">{{ $profile->branch_id ? $branch->name : 'Business default' }} · {{ $profile->details['legal_name'] }}</option>
                        @else<option value="">Profile unavailable</option>@endif
                    </select></label>
                    <label class="col-md-6">Document title<select class="form-select" name="title">
                        @foreach(['Quotation', 'Estimate'] as $title)<option @selected(old('title', $defaults['title']) === $title)>{{ $title }}</option>@endforeach
                    </select></label>
                    <label class="col-md-6">Quotation date<input class="form-control" type="date" name="quotation_date" value="{{ old('quotation_date', $defaults['quotation_date']) }}" required></label>
                    <label class="col-md-6">Valid until<input class="form-control" type="date" name="valid_until" value="{{ old('valid_until', $defaults['valid_until']) }}" required></label>
                    <label class="col-md-6">Estimated delivery<input class="form-control" type="date" name="delivery_date" value="{{ old('delivery_date', $defaults['delivery_date'] ?? null) }}"></label>
                    <label class="col-md-6">Place of supply<select class="form-select" name="place_of_supply" required>
                        <option value="">Choose a state</option>
                        @foreach($states as $code => $label)<option value="{{ $code }}" @selected(old('place_of_supply', $defaults['place_of_supply']) == $code)>{{ $label }}</option>@endforeach
                    </select></label>
                </div>
            </div></section>
        </div>
        <section class="card content-card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">Products and services</h2></div>
            <div class="card-body">
                <div data-quotation-lookup="item" data-url="{{ route('admin.business.quotations.lookup', [$tenant, 'items']) }}">
                    <label class="form-label w-100">Find by name, SKU or barcode<input class="form-control" type="search" data-query maxlength="100" autocomplete="off"></label>
                    <div class="list-group" data-results></div><p class="small text-secondary mb-1" data-lookup-status role="status"></p>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-more hidden>More items</button>
                </div>
            </div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Item</th><th>Quantity</th><th>Unit price (₹)</th><th>Discount</th><th class="text-end">Line total</th><th><span class="visually-hidden">Remove</span></th></tr></thead>
                <tbody data-quote-lines>
                    @foreach($lines as $index => $line)@include('admin.business.quotations.line-input')@endforeach
                </tbody>
            </table></div>
            <template data-line-template>@include('admin.business.quotations.line-input', ['index' => 0, 'line' => []])</template>
            <div class="card-footer d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <label class="form-label d-block">Rounding adjustment (₹)<input class="form-control" name="rounding" inputmode="decimal" value="{{ old('rounding', $defaults['rounding']) }}"></label>
                    <button type="button" class="btn btn-outline-primary" data-preview-quote>Calculate totals</button>
                    <p class="small mb-0 mt-2" role="status" data-preview-status></p>
                </div>
                <dl class="row mb-0" style="min-width: min(100%, 18rem)">
                    @foreach(['gross_minor' => 'Subtotal', 'discount_minor' => 'Discount', 'taxable_minor' => 'Before GST', 'cgst_minor' => 'CGST', 'sgst_minor' => 'SGST', 'utgst_minor' => 'UTGST',
                        'igst_minor' => 'IGST', 'tax_total_minor' => 'Total GST', 'rounding_minor' => 'Rounding', 'total_minor' => 'Grand total'] as $key => $label)
                        <dt class="col-7">{{ $label }}</dt><dd class="col-5 text-end mb-1" data-total="{{ $key }}">—</dd>
                    @endforeach
                </dl>
            </div>
        </section>
        <section class="card content-card">
            <div class="card-header"><h2 class="h6 mb-0">Terms and notes</h2></div>
            <div class="card-body row g-3">@include('admin.business.quotations.text-fields', ['values' => $defaults, 'includeInternal' => true])</div>
            <div class="card-footer d-flex flex-wrap align-items-center gap-2">
                <button class="btn btn-outline-primary" name="submit_action" value="save" @disabled(!$profile)>Save draft</button>
                <button class="btn btn-primary" name="submit_action" value="finalize" @disabled(!$profile) onclick="return confirm('Finalize and lock the commercial terms?')">Finalize quotation</button>
                @if($quote)<a class="btn btn-light" href="{{ route('admin.business.quotations.document', [$tenant, $quote, 'print']) }}" target="_blank" rel="noopener">Preview saved draft</a>
                <a class="btn btn-light" href="{{ route('admin.business.quotations.document', [$tenant, $quote, 'pdf']) }}">Draft PDF</a>@endif
            </div>
        </section>
    </form>
@endsection
