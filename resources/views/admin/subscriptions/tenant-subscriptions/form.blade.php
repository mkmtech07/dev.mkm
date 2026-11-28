<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Subscription details</h2><p class="text-secondary small mb-0">Attach a plan to a client and set the billing period.</p></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="tenant_id">Tenant <span class="text-danger">*</span></label><select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id" required><option value="">Select tenant</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $tenantSubscription->tenant_id) === $tenant->id)>{{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}</option>@endforeach</select>@error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="subscription_plan_id">Plan</label><select class="form-select @error('subscription_plan_id') is-invalid @enderror" id="subscription_plan_id" name="subscription_plan_id"><option value="">Custom plan</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected((int) old('subscription_plan_id', $tenantSubscription->subscription_plan_id) === $plan->id)>{{ $plan->name }} - {{ number_format((float) $plan->price, 2) }} / {{ \App\Models\SubscriptionPlan::label($plan->billing_cycle) }}</option>@endforeach</select>@error('subscription_plan_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label" for="start_date">Start date</label><input class="form-control @error('start_date') is-invalid @enderror" id="start_date" name="start_date" type="date" value="{{ old('start_date', $tenantSubscription->start_date?->format('Y-m-d')) }}">@error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="end_date">End date</label><input class="form-control @error('end_date') is-invalid @enderror" id="end_date" name="end_date" type="date" value="{{ old('end_date', $tenantSubscription->end_date?->format('Y-m-d')) }}">@error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="trial_ends_at">Trial ends</label><input class="form-control @error('trial_ends_at') is-invalid @enderror" id="trial_ends_at" name="trial_ends_at" type="date" value="{{ old('trial_ends_at', $tenantSubscription->trial_ends_at?->format('Y-m-d')) }}">@error('trial_ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 align-items-start mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="access_type">Access type</label>
                        <select class="form-select @error('access_type') is-invalid @enderror" id="access_type" name="access_type">
                            <option value="">Use plan billing cycle</option>
                            @foreach(\App\Models\TenantSubscription::ACCESS_TYPES as $type)
                                <option value="{{ $type }}" @selected(old('access_type', $tenantSubscription->access_type) === $type)>{{ $type === 'lifetime' ? 'Lifetime / one-time purchase' : ucfirst($type) }}</option>
                            @endforeach
                        </select>
                        @error('access_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">For trials, enter an end date. Monthly and annual terms default to the plan duration or 30 and 365 days.</div>
                    </div>
                    <div class="col-md-6 pt-md-4">
                        <input name="access_paused" type="hidden" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" id="access_paused" name="access_paused" type="checkbox" value="1" @checked(old('access_paused', $tenantSubscription->access_paused))>
                            <label class="form-check-label" for="access_paused">Suspend access from this subscription</label>
                        </div>
                        @error('access_paused')<div class="text-danger small">{{ $message }}</div>@enderror
                        <div class="form-text">Business overrides are managed in Business Details.</div>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-3"><label class="form-label" for="amount">Amount <span class="text-danger">*</span></label><input class="form-control @error('amount') is-invalid @enderror" id="amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount', $tenantSubscription->amount ?? 0) }}" required>@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="discount">Discount</label><input class="form-control @error('discount') is-invalid @enderror" id="discount" name="discount" type="number" step="0.01" min="0" value="{{ old('discount', $tenantSubscription->discount ?? 0) }}">@error('discount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="tax">Tax</label><input class="form-control @error('tax') is-invalid @enderror" id="tax" name="tax" type="number" step="0.01" min="0" value="{{ old('tax', $tenantSubscription->tax ?? 0) }}">@error('tax')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="paid_amount">Paid amount</label><input class="form-control @error('paid_amount') is-invalid @enderror" id="paid_amount" name="paid_amount" type="number" step="0.01" min="0" value="{{ old('paid_amount', $tenantSubscription->paid_amount ?? 0) }}">@error('paid_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="status">Status <span class="text-danger">*</span></label><select class="form-select @error('status') is-invalid @enderror" id="status" name="status" required>@foreach(\App\Models\TenantSubscription::STATUSES as $item)<option value="{{ $item }}" @selected(old('status', $tenantSubscription->status ?? 'pending') === $item)>{{ \App\Models\TenantSubscription::label($item) }}</option>@endforeach</select>@error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="payment_status">Payment status <span class="text-danger">*</span></label><select class="form-select @error('payment_status') is-invalid @enderror" id="payment_status" name="payment_status" required>@foreach(\App\Models\TenantSubscription::PAYMENT_STATUSES as $item)<option value="{{ $item }}" @selected(old('payment_status', $tenantSubscription->payment_status ?? 'unpaid') === $item)>{{ \App\Models\TenantSubscription::label($item) }}</option>@endforeach</select><div class="form-text">Saved value is recalculated from paid and due amounts.</div>@error('payment_status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div><label class="form-label" for="notes">Notes</label><textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="4">{{ old('notes', $tenantSubscription->notes) }}</textarea>@error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Summary</h2><p class="text-secondary small mb-0">Totals are calculated on save.</p></div>
            <div class="card-body p-4">
                <dl class="row">
                    <dt class="col-6">Total amount</dt><dd class="col-6 text-end">{{ number_format((float) old('total_amount', $tenantSubscription->total_amount ?? 0), 2) }}</dd>
                    <dt class="col-6">Due amount</dt><dd class="col-6 text-end">{{ number_format((float) old('due_amount', $tenantSubscription->due_amount ?? 0), 2) }}</dd>
                </dl>
                <input name="auto_renew" type="hidden" value="0">
                <div class="form-check form-switch"><input class="form-check-input" id="auto_renew" name="auto_renew" type="checkbox" value="1" @checked(old('auto_renew', $tenantSubscription->auto_renew ?? false))><label class="form-check-label" for="auto_renew">Auto renew flag</label></div>
                <div class="alert alert-warning small mt-3 mb-0">This does not suspend or activate tenants automatically.</div>
            </div>
        </div>
        <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button><a class="btn btn-light" href="{{ $tenantSubscription->exists ? route('admin.tenant-subscriptions.show', $tenantSubscription) : route('admin.tenant-subscriptions.index') }}">Cancel</a></div>
    </div>
</div>
