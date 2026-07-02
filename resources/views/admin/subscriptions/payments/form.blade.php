<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Payment details</h2><p class="text-secondary small mb-0">Completed payments recalculate the linked subscription balance.</p></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="tenant_id">Tenant <span class="text-danger">*</span></label><select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id" required><option value="">Select tenant</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $tenantPayment->tenant_id) === $tenant->id)>{{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}</option>@endforeach</select>@error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="tenant_subscription_id">Subscription</label><select class="form-select @error('tenant_subscription_id') is-invalid @enderror" id="tenant_subscription_id" name="tenant_subscription_id"><option value="">Unassigned payment</option>@foreach($subscriptions as $subscription)<option value="{{ $subscription->id }}" @selected((int) old('tenant_subscription_id', $tenantPayment->tenant_subscription_id) === $subscription->id)>{{ $subscription->tenant?->name }} - {{ $subscription->subscription_number }} - Due {{ number_format((float) $subscription->due_amount, 2) }}</option>@endforeach</select>@error('tenant_subscription_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label" for="amount">Amount <span class="text-danger">*</span></label><input class="form-control @error('amount') is-invalid @enderror" id="amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount', $tenantPayment->amount ?? 0) }}" required>@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="payment_method">Method <span class="text-danger">*</span></label><select class="form-select @error('payment_method') is-invalid @enderror" id="payment_method" name="payment_method" required>@foreach(\App\Models\TenantPayment::PAYMENT_METHODS as $item)<option value="{{ $item }}" @selected(old('payment_method', $tenantPayment->payment_method ?? 'cash') === $item)>{{ \App\Models\TenantPayment::label($item) }}</option>@endforeach</select>@error('payment_method')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="payment_date">Payment date</label><input class="form-control @error('payment_date') is-invalid @enderror" id="payment_date" name="payment_date" type="date" value="{{ old('payment_date', $tenantPayment->payment_date?->format('Y-m-d')) }}">@error('payment_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="transaction_id">Transaction ID</label><input class="form-control @error('transaction_id') is-invalid @enderror" id="transaction_id" name="transaction_id" value="{{ old('transaction_id', $tenantPayment->transaction_id) }}" maxlength="255">@error('transaction_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="payment_status">Status <span class="text-danger">*</span></label><select class="form-select @error('payment_status') is-invalid @enderror" id="payment_status" name="payment_status" required>@foreach(\App\Models\TenantPayment::PAYMENT_STATUSES as $item)<option value="{{ $item }}" @selected(old('payment_status', $tenantPayment->payment_status ?? 'completed') === $item)>{{ \App\Models\TenantPayment::label($item) }}</option>@endforeach</select>@error('payment_status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mb-3"><label class="form-label" for="receipt_file">Receipt file</label><input class="form-control @error('receipt_file') is-invalid @enderror" id="receipt_file" name="receipt_file" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf">@if($tenantPayment->receipt_file)<div class="form-text">Current private receipt: {{ basename($tenantPayment->receipt_file) }}</div>@else<div class="form-text">Allowed: JPG, PNG, WebP, PDF. Stored privately.</div>@endif @error('receipt_file')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div><label class="form-label" for="notes">Notes</label><textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="4">{{ old('notes', $tenantPayment->notes) }}</textarea>@error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Recalculation rule</h2></div>
            <div class="card-body p-4">
                <p class="text-secondary small mb-0">Only payments with status <strong>Completed</strong> count toward the subscription paid amount. Editing or deleting a payment recalculates the linked subscription in a database transaction.</p>
            </div>
        </div>
        <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button><a class="btn btn-light" href="{{ $tenantPayment->exists ? route('admin.tenant-payments.show', $tenantPayment) : route('admin.tenant-payments.index') }}">Cancel</a></div>
    </div>
</div>
