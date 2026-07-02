@php
    $featuresOld = old('features', $subscriptionPlan->features);
    $featuresValue = is_array($featuresOld) ? json_encode($featuresOld, JSON_PRETTY_PRINT) : (string) ($featuresOld ?? '');
@endphp

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Plan details</h2><p class="text-secondary small mb-0">Pricing, billing cycle, and included features.</p></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-7"><label class="form-label" for="name">Name <span class="text-danger">*</span></label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $subscriptionPlan->name) }}" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-5"><label class="form-label" for="slug">Slug <span class="text-danger">*</span></label><input class="form-control @error('slug') is-invalid @enderror" id="slug" name="slug" value="{{ old('slug', $subscriptionPlan->slug) }}" required>@error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mb-3"><label class="form-label" for="description">Description</label><textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="4">{{ old('description', $subscriptionPlan->description) }}</textarea>@error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label" for="price">Price <span class="text-danger">*</span></label><input class="form-control @error('price') is-invalid @enderror" id="price" name="price" type="number" step="0.01" min="0" value="{{ old('price', $subscriptionPlan->price ?? 0) }}" required>@error('price')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="billing_cycle">Billing cycle <span class="text-danger">*</span></label><select class="form-select @error('billing_cycle') is-invalid @enderror" id="billing_cycle" name="billing_cycle" required>@foreach(\App\Models\SubscriptionPlan::BILLING_CYCLES as $cycle)<option value="{{ $cycle }}" @selected(old('billing_cycle', $subscriptionPlan->billing_cycle ?? 'monthly') === $cycle)>{{ \App\Models\SubscriptionPlan::label($cycle) }}</option>@endforeach</select>@error('billing_cycle')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="duration_days">Duration days</label><input class="form-control @error('duration_days') is-invalid @enderror" id="duration_days" name="duration_days" type="number" min="1" value="{{ old('duration_days', $subscriptionPlan->duration_days) }}">@error('duration_days')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mb-0"><label class="form-label" for="features">Features</label><textarea class="form-control @error('features') is-invalid @enderror" id="features" name="features" rows="6" placeholder='["Feature one", "Feature two"]'>{{ $featuresValue }}</textarea><div class="form-text">Enter JSON array or one feature per line.</div>@error('features')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Limits and status</h2><p class="text-secondary small mb-0">Optional usage caps for client planning.</p></div>
            <div class="card-body p-4">
                <div class="mb-3"><label class="form-label" for="max_pages">Max pages</label><input class="form-control @error('max_pages') is-invalid @enderror" id="max_pages" name="max_pages" type="number" min="0" value="{{ old('max_pages', $subscriptionPlan->max_pages) }}">@error('max_pages')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label" for="max_storage_mb">Max storage MB</label><input class="form-control @error('max_storage_mb') is-invalid @enderror" id="max_storage_mb" name="max_storage_mb" type="number" min="0" value="{{ old('max_storage_mb', $subscriptionPlan->max_storage_mb) }}">@error('max_storage_mb')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label" for="max_leads">Max leads</label><input class="form-control @error('max_leads') is-invalid @enderror" id="max_leads" name="max_leads" type="number" min="0" value="{{ old('max_leads', $subscriptionPlan->max_leads) }}">@error('max_leads')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label" for="sort_order">Sort order</label><input class="form-control @error('sort_order') is-invalid @enderror" id="sort_order" name="sort_order" type="number" min="0" value="{{ old('sort_order', $subscriptionPlan->sort_order ?? 0) }}">@error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <input name="status" type="hidden" value="0">
                <div class="form-check form-switch"><input class="form-check-input" id="status" name="status" type="checkbox" value="1" @checked(old('status', $subscriptionPlan->status ?? true))><label class="form-check-label" for="status">Active plan</label></div>
            </div>
        </div>
        <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button><a class="btn btn-light" href="{{ $subscriptionPlan->exists ? route('admin.subscription-plans.show', $subscriptionPlan) : route('admin.subscription-plans.index') }}">Cancel</a></div>
    </div>
</div>
