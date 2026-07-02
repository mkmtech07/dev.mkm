@php
    $itemRows = old('items');
    if ($itemRows === null) {
        $itemRows = $proposal->exists
            ? $proposal->items->map(fn ($item) => [
                'title' => $item->title,
                'package_id' => $item->package_id,
                'description' => $item->description,
                'features' => $item->features,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'total_price' => $item->total_price,
                'sort_order' => $item->sort_order,
            ])->values()->all()
            : [[
                'title' => '',
                'package_id' => null,
                'description' => '',
                'features' => [],
                'quantity' => 1,
                'unit_price' => 0,
                'total_price' => 0,
                'sort_order' => 0,
            ]];
    }
    if ($itemRows === []) {
        $itemRows[] = ['title' => '', 'package_id' => null, 'description' => '', 'features' => [], 'quantity' => 1, 'unit_price' => 0, 'total_price' => 0, 'sort_order' => 0];
    }
    $featureText = fn ($features) => is_array($features) ? implode("\n", $features) : (string) ($features ?? '');
    $packagePayload = $servicePackages->map(fn ($package) => [
        'id' => $package->id,
        'name' => $package->name,
        'description' => $package->short_description ?: $package->description,
        'price' => (float) ($package->starting_price ?? 0),
        'features' => $package->featureTexts(),
    ])->values();
@endphp

@if ($errors->any())
    <div class="alert alert-danger">Please correct the highlighted proposal fields.</div>
@endif

<div class="row g-4" data-proposal-form>
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Client Details</h2>
                <p class="text-secondary small mb-0">Client and optional lead/tenant reference.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="lead_id">Lead / Enquiry</label>
                        <select class="form-select @error('lead_id') is-invalid @enderror" id="lead_id" name="lead_id">
                            <option value="">No lead attached</option>
                            @foreach($leads as $lead)
                                <option value="{{ $lead->id }}" @selected((int) old('lead_id', $proposal->lead_id) === $lead->id)>{{ $lead->name }}{{ $lead->company_name ? ' - '.$lead->company_name : '' }}</option>
                            @endforeach
                        </select>
                        @error('lead_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_id">Tenant / Client Demo</label>
                        <select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id">
                            <option value="">No tenant attached</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $proposal->tenant_id) === $tenant->id)>{{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}</option>
                            @endforeach
                        </select>
                        @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_name">Client name <span class="text-danger">*</span></label>
                        <input class="form-control @error('client_name') is-invalid @enderror" id="client_name" name="client_name" value="{{ old('client_name', $proposal->client_name) }}" required>
                        @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_business_name">Business name</label>
                        <input class="form-control @error('client_business_name') is-invalid @enderror" id="client_business_name" name="client_business_name" value="{{ old('client_business_name', $proposal->client_business_name) }}">
                        @error('client_business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label" for="client_phone">Phone</label>
                        <input class="form-control @error('client_phone') is-invalid @enderror" id="client_phone" name="client_phone" value="{{ old('client_phone', $proposal->client_phone) }}">
                        @error('client_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="client_email">Email</label>
                        <input class="form-control @error('client_email') is-invalid @enderror" id="client_email" name="client_email" type="email" value="{{ old('client_email', $proposal->client_email) }}">
                        @error('client_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="business_type">Business type</label>
                        <input class="form-control @error('business_type') is-invalid @enderror" id="business_type" name="business_type" value="{{ old('business_type', $proposal->business_type) }}">
                        @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div>
                    <label class="form-label" for="client_address">Address</label>
                    <textarea class="form-control @error('client_address') is-invalid @enderror" id="client_address" name="client_address" rows="3">{{ old('client_address', $proposal->client_address) }}</textarea>
                    @error('client_address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Project Details</h2>
                <p class="text-secondary small mb-0">Scope, timeline, and proposal validity.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label" for="title">Proposal title <span class="text-danger">*</span></label>
                        <input class="form-control @error('title') is-invalid @enderror" id="title" name="title" value="{{ old('title', $proposal->title) }}" required>
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="proposal_no">Proposal number</label>
                        <input class="form-control" id="proposal_no" value="{{ $proposal->proposal_no ?: 'Auto generated on save' }}" readonly>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label" for="project_type">Project type</label>
                        <select class="form-select @error('project_type') is-invalid @enderror" id="project_type" name="project_type">
                            <option value="">Select project type</option>
                            @foreach(\App\Models\Proposal::PROJECT_TYPES as $type)
                                <option value="{{ $type }}" @selected(old('project_type', $proposal->project_type) === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                        @error('project_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="timeline">Timeline</label>
                        <input class="form-control @error('timeline') is-invalid @enderror" id="timeline" name="timeline" value="{{ old('timeline', $proposal->timeline) }}" placeholder="Example: 15 working days">
                        @error('timeline')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="validity_date">Validity date</label>
                        <input class="form-control @error('validity_date') is-invalid @enderror" id="validity_date" name="validity_date" type="date" value="{{ old('validity_date', $proposal->validity_date?->format('Y-m-d')) }}">
                        @error('validity_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div>
                    <label class="form-label" for="short_summary">Short summary</label>
                    <textarea class="form-control @error('short_summary') is-invalid @enderror" id="short_summary" name="short_summary" rows="4">{{ old('short_summary', $proposal->short_summary) }}</textarea>
                    @error('short_summary')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header">
                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                    <div>
                        <h2 class="h5 mb-1">Proposal Items</h2>
                        <p class="text-secondary small mb-0">Add services, features, quantities, and prices.</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if($servicePackages->isNotEmpty())
                            <select class="form-select form-select-sm" style="min-width: 16rem;" data-package-select>
                                <option value="">Select service package</option>
                                @foreach($servicePackages as $package)
                                    <option value="{{ $package->id }}">{{ $package->name }}{{ $package->price_label ? ' - '.$package->price_label : '' }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-primary" type="button" data-add-package>Add package</button>
                        @endif
                        <button class="btn btn-sm btn-primary" type="button" data-add-item>Add item</button>
                    </div>
                </div>
            </div>
            <div class="card-body p-4">
                @error('items')<div class="alert alert-danger">{{ $message }}</div>@enderror
                <div data-proposal-items>
                    @foreach($itemRows as $index => $item)
                        <div class="proposal-item border rounded p-3 mb-3" data-proposal-item>
                            <div class="d-flex justify-content-between gap-3 mb-3">
                                <h3 class="h6 mb-0">Item <span data-item-number>{{ $index + 1 }}</span></h3>
                                <button class="btn btn-sm btn-outline-danger" type="button" data-remove-item>Remove</button>
                            </div>
                            <input name="items[{{ $index }}][package_id]" type="hidden" value="{{ data_get($item, 'package_id') }}" data-field="package_id">
                            <div class="row g-3 mb-3">
                                <div class="col-md-7">
                                    <label class="form-label">Item title <span class="text-danger">*</span></label>
                                    <input class="form-control @error("items.$index.title") is-invalid @enderror" name="items[{{ $index }}][title]" value="{{ data_get($item, 'title') }}" data-field="title" required>
                                    @error("items.$index.title")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label">Sort order</label>
                                    <input class="form-control" name="items[{{ $index }}][sort_order]" type="number" min="0" value="{{ data_get($item, 'sort_order', $index) }}" data-field="sort_order">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="items[{{ $index }}][description]" rows="2" data-field="description">{{ data_get($item, 'description') }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Features</label>
                                <textarea class="form-control" name="items[{{ $index }}][features]" rows="3" data-field="features" placeholder="One feature per line">{{ $featureText(data_get($item, 'features')) }}</textarea>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Quantity <span class="text-danger">*</span></label>
                                    <input class="form-control @error("items.$index.quantity") is-invalid @enderror" name="items[{{ $index }}][quantity]" type="number" min="1" step="1" value="{{ data_get($item, 'quantity', 1) }}" data-price-field required>
                                    @error("items.$index.quantity")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Unit price <span class="text-danger">*</span></label>
                                    <input class="form-control @error("items.$index.unit_price") is-invalid @enderror" name="items[{{ $index }}][unit_price]" type="number" min="0" step="0.01" value="{{ data_get($item, 'unit_price', 0) }}" data-price-field required>
                                    @error("items.$index.unit_price")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Total</label>
                                    <input class="form-control" name="items[{{ $index }}][total_price]" type="number" min="0" step="0.01" value="{{ data_get($item, 'total_price', 0) }}" data-line-total readonly>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header">
                <h2 class="h5 mb-1">Terms</h2>
                <p class="text-secondary small mb-0">Payment, support, notes, and conditions.</p>
            </div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="payment_terms">Payment terms</label>
                    <textarea class="form-control @error('payment_terms') is-invalid @enderror" id="payment_terms" name="payment_terms" rows="5">{{ old('payment_terms', $proposal->payment_terms ?: $defaultTerms['payment_terms']) }}</textarea>
                    @error('payment_terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="support_terms">Support terms</label>
                    <textarea class="form-control @error('support_terms') is-invalid @enderror" id="support_terms" name="support_terms" rows="5">{{ old('support_terms', $proposal->support_terms ?: $defaultTerms['support_terms']) }}</textarea>
                    @error('support_terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="terms_conditions">Terms & conditions</label>
                    <textarea class="form-control @error('terms_conditions') is-invalid @enderror" id="terms_conditions" name="terms_conditions" rows="5">{{ old('terms_conditions', $proposal->terms_conditions ?: $defaultTerms['terms_conditions']) }}</textarea>
                    @error('terms_conditions')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="notes">Notes</label>
                    <textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="4">{{ old('notes', $proposal->notes) }}</textarea>
                    @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Price Summary</h2>
                <p class="text-secondary small mb-0">Calculated in browser and recalculated on save.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-5">
                        <label class="form-label" for="currency">Currency</label>
                        <input class="form-control @error('currency') is-invalid @enderror" id="currency" name="currency" maxlength="10" value="{{ old('currency', $proposal->currency ?: 'INR') }}">
                        @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-7">
                        <label class="form-label">Subtotal</label>
                        <input class="form-control" value="{{ number_format((float) old('subtotal', $proposal->subtotal ?? 0), 2, '.', '') }}" data-subtotal readonly>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="discount_type">Discount type</label>
                        <select class="form-select @error('discount_type') is-invalid @enderror" id="discount_type" name="discount_type" data-total-field>
                            <option value="">No discount</option>
                            <option value="flat" @selected(old('discount_type', $proposal->discount_type) === 'flat')>Flat</option>
                            <option value="percent" @selected(old('discount_type', $proposal->discount_type) === 'percent')>Percent</option>
                        </select>
                        @error('discount_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="discount_value">Discount value</label>
                        <input class="form-control @error('discount_value') is-invalid @enderror" id="discount_value" name="discount_value" type="number" min="0" step="0.01" value="{{ old('discount_value', $proposal->discount_value ?? 0) }}" data-total-field>
                        @error('discount_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="tax_type">Tax label</label>
                        <input class="form-control @error('tax_type') is-invalid @enderror" id="tax_type" name="tax_type" value="{{ old('tax_type', $proposal->tax_type) }}" placeholder="GST">
                        @error('tax_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="tax_percent">Tax %</label>
                        <input class="form-control @error('tax_percent') is-invalid @enderror" id="tax_percent" name="tax_percent" type="number" min="0" max="100" step="0.01" value="{{ old('tax_percent', $proposal->tax_percent ?? 0) }}" data-total-field>
                        @error('tax_percent')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="advance_amount">Advance amount</label>
                    <input class="form-control @error('advance_amount') is-invalid @enderror" id="advance_amount" name="advance_amount" type="number" min="0" step="0.01" value="{{ old('advance_amount', $proposal->advance_amount) }}" data-total-field>
                    @error('advance_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <dl class="row mb-0">
                    <dt class="col-7 fw-normal text-secondary">Discount</dt><dd class="col-5 text-end" data-discount-amount>{{ number_format((float) ($proposal->discount_amount ?? 0), 2) }}</dd>
                    <dt class="col-7 fw-normal text-secondary">Tax</dt><dd class="col-5 text-end" data-tax-amount>{{ number_format((float) ($proposal->tax_amount ?? 0), 2) }}</dd>
                    <dt class="col-7">Total</dt><dd class="col-5 text-end fw-semibold" data-total-amount>{{ number_format((float) ($proposal->total_amount ?? 0), 2) }}</dd>
                    <dt class="col-7">Due</dt><dd class="col-5 text-end fw-semibold mb-0" data-due-amount>{{ number_format((float) ($proposal->due_amount ?? 0), 2) }}</dd>
                </dl>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Status & Sharing</h2></div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="status">Proposal status</label>
                    <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                        @foreach(\App\Models\Proposal::STATUSES as $item)
                            <option value="{{ $item }}" @selected(old('status', $proposal->status ?: 'draft') === $item)>{{ \App\Models\Proposal::label($item) }}</option>
                        @endforeach
                    </select>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <input name="is_public" type="hidden" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" id="is_public" name="is_public" type="checkbox" value="1" @checked(old('is_public', $proposal->is_public))>
                    <label class="form-check-label" for="is_public">Enable public share link</label>
                </div>
                <div class="form-text">A secure token is required for public access.</div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ $proposal->exists ? route('admin.proposals.show', $proposal) : route('admin.proposals.index') }}">Cancel</a>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('[data-proposal-form]');
            if (!form) return;

            const itemsContainer = form.querySelector('[data-proposal-items]');
            const packages = @json($packagePayload);

            const money = (value) => (Number(value) || 0).toFixed(2);
            const numberValue = (input) => Math.max(0, Number(input?.value || 0));

            const renumberItems = () => {
                itemsContainer.querySelectorAll('[data-proposal-item]').forEach((row, index) => {
                    row.querySelector('[data-item-number]').textContent = String(index + 1);
                    row.querySelectorAll('[name^="items["]').forEach((field) => {
                        field.name = field.name.replace(/items\[\d+\]/, `items[${index}]`);
                    });
                    const sortField = row.querySelector('[data-field="sort_order"]');
                    if (sortField && sortField.value === '') sortField.value = String(index);
                });
            };

            const calculate = () => {
                let subtotal = 0;

                itemsContainer.querySelectorAll('[data-proposal-item]').forEach((row) => {
                    const quantity = Math.max(1, Number(row.querySelector('[name$="[quantity]"]')?.value || 1));
                    const unitPrice = numberValue(row.querySelector('[name$="[unit_price]"]'));
                    const total = quantity * unitPrice;
                    const totalField = row.querySelector('[data-line-total]');
                    if (totalField) totalField.value = money(total);
                    subtotal += total;
                });

                const discountType = form.querySelector('[name="discount_type"]')?.value;
                const discountValue = numberValue(form.querySelector('[name="discount_value"]'));
                let discountAmount = 0;
                if (discountType === 'percent') discountAmount = subtotal * Math.min(discountValue, 100) / 100;
                if (discountType === 'flat') discountAmount = discountValue;
                discountAmount = Math.min(subtotal, discountAmount);

                const taxableAmount = Math.max(0, subtotal - discountAmount);
                const taxPercent = Math.min(numberValue(form.querySelector('[name="tax_percent"]')), 100);
                const taxAmount = taxableAmount * taxPercent / 100;
                const totalAmount = taxableAmount + taxAmount;
                const advanceAmount = Math.min(numberValue(form.querySelector('[name="advance_amount"]')), totalAmount);
                const dueAmount = Math.max(0, totalAmount - advanceAmount);

                form.querySelector('[data-subtotal]').value = money(subtotal);
                form.querySelector('[data-discount-amount]').textContent = money(discountAmount);
                form.querySelector('[data-tax-amount]').textContent = money(taxAmount);
                form.querySelector('[data-total-amount]').textContent = money(totalAmount);
                form.querySelector('[data-due-amount]').textContent = money(dueAmount);
            };

            const createItem = (data = {}) => {
                const index = itemsContainer.querySelectorAll('[data-proposal-item]').length;
                const row = document.createElement('div');
                row.className = 'proposal-item border rounded p-3 mb-3';
                row.dataset.proposalItem = '1';
                row.innerHTML = `
                    <div class="d-flex justify-content-between gap-3 mb-3">
                        <h3 class="h6 mb-0">Item <span data-item-number>${index + 1}</span></h3>
                        <button class="btn btn-sm btn-outline-danger" type="button" data-remove-item>Remove</button>
                    </div>
                    <input name="items[${index}][package_id]" type="hidden" data-field="package_id">
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label class="form-label">Item title <span class="text-danger">*</span></label>
                            <input class="form-control" name="items[${index}][title]" data-field="title" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Sort order</label>
                            <input class="form-control" name="items[${index}][sort_order]" type="number" min="0" data-field="sort_order">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="items[${index}][description]" rows="2" data-field="description"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Features</label>
                        <textarea class="form-control" name="items[${index}][features]" rows="3" data-field="features" placeholder="One feature per line"></textarea>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Quantity <span class="text-danger">*</span></label>
                            <input class="form-control" name="items[${index}][quantity]" type="number" min="1" step="1" value="1" data-price-field required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Unit price <span class="text-danger">*</span></label>
                            <input class="form-control" name="items[${index}][unit_price]" type="number" min="0" step="0.01" value="0" data-price-field required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Total</label>
                            <input class="form-control" name="items[${index}][total_price]" type="number" min="0" step="0.01" value="0.00" data-line-total readonly>
                        </div>
                    </div>
                `;
                itemsContainer.appendChild(row);
                row.querySelector('[data-field="title"]').value = data.title || '';
                row.querySelector('[data-field="package_id"]').value = data.package_id || '';
                row.querySelector('[data-field="description"]').value = data.description || '';
                row.querySelector('[data-field="features"]').value = data.features || '';
                row.querySelector('[name$="[quantity]"]').value = data.quantity || 1;
                row.querySelector('[name$="[unit_price]"]').value = data.unit_price || 0;
                row.querySelector('[data-field="sort_order"]').value = data.sort_order ?? index;
                calculate();
            };

            form.querySelector('[data-add-item]')?.addEventListener('click', () => createItem());

            form.querySelector('[data-add-package]')?.addEventListener('click', () => {
                const select = form.querySelector('[data-package-select]');
                const servicePackage = packages.find((item) => String(item.id) === String(select?.value || ''));
                if (!servicePackage) return;
                createItem({
                    package_id: servicePackage.id,
                    title: servicePackage.name,
                    description: servicePackage.description || '',
                    features: Array.isArray(servicePackage.features) ? servicePackage.features.join('\n') : '',
                    quantity: 1,
                    unit_price: servicePackage.price || 0,
                });
                select.value = '';
            });

            itemsContainer.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-item]');
                if (!button) return;
                const rows = itemsContainer.querySelectorAll('[data-proposal-item]');
                if (rows.length === 1) {
                    rows[0].querySelectorAll('input:not([data-line-total]), textarea').forEach((field) => field.value = '');
                    rows[0].querySelector('[name$="[quantity]"]').value = 1;
                    rows[0].querySelector('[name$="[unit_price]"]').value = 0;
                    calculate();
                    return;
                }
                button.closest('[data-proposal-item]').remove();
                renumberItems();
                calculate();
            });

            form.addEventListener('input', (event) => {
                if (event.target.matches('[data-price-field], [data-total-field]')) calculate();
            });
            form.addEventListener('change', (event) => {
                if (event.target.matches('[data-total-field]')) calculate();
            });

            renumberItems();
            calculate();
        });
    </script>
@endpush
