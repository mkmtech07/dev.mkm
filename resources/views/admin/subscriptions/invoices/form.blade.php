<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Invoice details</h2><p class="text-secondary small mb-0">Manual invoice record for offline billing.</p></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label" for="invoice_number">Invoice number</label><input class="form-control @error('invoice_number') is-invalid @enderror" id="invoice_number" name="invoice_number" value="{{ old('invoice_number', $tenantInvoice->invoice_number) }}" @readonly($tenantInvoice->exists)>@error('invoice_number')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="invoice_date">Invoice date</label><input class="form-control @error('invoice_date') is-invalid @enderror" id="invoice_date" name="invoice_date" type="date" value="{{ old('invoice_date', $tenantInvoice->invoice_date?->format('Y-m-d')) }}">@error('invoice_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="due_date">Due date</label><input class="form-control @error('due_date') is-invalid @enderror" id="due_date" name="due_date" type="date" value="{{ old('due_date', $tenantInvoice->due_date?->format('Y-m-d')) }}">@error('due_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="tenant_id">Tenant <span class="text-danger">*</span></label><select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id" required><option value="">Select tenant</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $tenantInvoice->tenant_id) === $tenant->id)>{{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}</option>@endforeach</select>@error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="tenant_subscription_id">Subscription</label><select class="form-select @error('tenant_subscription_id') is-invalid @enderror" id="tenant_subscription_id" name="tenant_subscription_id"><option value="">Unassigned invoice</option>@foreach($subscriptions as $subscription)<option value="{{ $subscription->id }}" @selected((int) old('tenant_subscription_id', $tenantInvoice->tenant_subscription_id) === $subscription->id)>{{ $subscription->tenant?->name }} - {{ $subscription->subscription_number }} - Total {{ number_format((float) $subscription->total_amount, 2) }}</option>@endforeach</select>@error('tenant_subscription_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-3"><label class="form-label" for="subtotal">Subtotal <span class="text-danger">*</span></label><input class="form-control @error('subtotal') is-invalid @enderror" id="subtotal" name="subtotal" type="number" step="0.01" min="0" value="{{ old('subtotal', $tenantInvoice->subtotal ?? 0) }}" required>@error('subtotal')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="discount">Discount</label><input class="form-control @error('discount') is-invalid @enderror" id="discount" name="discount" type="number" step="0.01" min="0" value="{{ old('discount', $tenantInvoice->discount ?? 0) }}">@error('discount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="tax">Tax</label><input class="form-control @error('tax') is-invalid @enderror" id="tax" name="tax" type="number" step="0.01" min="0" value="{{ old('tax', $tenantInvoice->tax ?? 0) }}">@error('tax')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="paid_amount">Paid</label><input class="form-control @error('paid_amount') is-invalid @enderror" id="paid_amount" name="paid_amount" type="number" step="0.01" min="0" value="{{ old('paid_amount', $tenantInvoice->paid_amount ?? 0) }}">@error('paid_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mb-3"><label class="form-label" for="status">Status <span class="text-danger">*</span></label><select class="form-select @error('status') is-invalid @enderror" id="status" name="status" required>@foreach(\App\Models\TenantInvoice::STATUSES as $item)<option value="{{ $item }}" @selected(old('status', $tenantInvoice->status ?? 'unpaid') === $item)>{{ \App\Models\TenantInvoice::label($item) }}</option>@endforeach</select><div class="form-text">Draft and cancelled are preserved. Other statuses are recalculated from paid/due amounts.</div>@error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label" for="notes">Notes</label><textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="4">{{ old('notes', $tenantInvoice->notes) }}</textarea>@error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div><label class="form-label" for="terms">Terms</label><textarea class="form-control @error('terms') is-invalid @enderror" id="terms" name="terms" rows="4">{{ old('terms', $tenantInvoice->terms) }}</textarea>@error('terms')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Calculated totals</h2></div>
            <div class="card-body p-4">
                <dl class="row mb-0">
                    <dt class="col-6">Total</dt><dd class="col-6 text-end">{{ number_format((float) old('total', $tenantInvoice->total ?? 0), 2) }}</dd>
                    <dt class="col-6">Due</dt><dd class="col-6 text-end mb-0">{{ number_format((float) old('due_amount', $tenantInvoice->due_amount ?? 0), 2) }}</dd>
                </dl>
            </div>
        </div>
        <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button><a class="btn btn-light" href="{{ $tenantInvoice->exists ? route('admin.tenant-invoices.show', $tenantInvoice) : route('admin.tenant-invoices.index') }}">Cancel</a></div>
    </div>
</div>
