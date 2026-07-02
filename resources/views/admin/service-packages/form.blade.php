@php
    $featureRows = old('features', $package->features ?: [['text' => '', 'included' => true]]);
    $deliverableRows = old('deliverables', $package->deliverables ?: ['']);
    $requirementRows = old('requirements', $package->requirements ?: ['']);
@endphp

@if ($errors->any())
    <div class="alert alert-danger"><strong>Please check the highlighted fields.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4" data-service-package-form>
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Basic Info</h2><p class="small text-secondary mb-0">Package identity and catalog placement.</p></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-7"><label class="form-label" for="name">Name <span class="text-danger">*</span></label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $package->name) }}" required maxlength="255">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-5"><label class="form-label" for="slug">Slug</label><input class="form-control @error('slug') is-invalid @enderror" id="slug" name="slug" value="{{ old('slug', $package->slug) }}" maxlength="255" placeholder="Auto generated if empty">@error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label" for="type">Type</label><select class="form-select @error('type') is-invalid @enderror" id="type" name="type"><option value="">Select type</option>@foreach(\App\Models\ServicePackage::TYPES as $type)<option value="{{ $type }}" @selected(old('type', $package->type) === $type)>{{ \App\Models\ServicePackage::label($type) }}</option>@endforeach</select>@error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4"><label class="form-label" for="sort_order">Sort order</label><input class="form-control @error('sort_order') is-invalid @enderror" id="sort_order" name="sort_order" type="number" value="{{ old('sort_order', $package->sort_order ?? 0) }}">@error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-4 d-flex align-items-end gap-3">
                        <input name="status" type="hidden" value="0"><div class="form-check form-switch mb-2"><input class="form-check-input" id="status" name="status" type="checkbox" value="1" @checked(old('status', $package->status ?? true))><label class="form-check-label" for="status">Active</label></div>
                        <input name="is_featured" type="hidden" value="0"><div class="form-check form-switch mb-2"><input class="form-check-input" id="is_featured" name="is_featured" type="checkbox" value="1" @checked(old('is_featured', $package->is_featured))><label class="form-check-label" for="is_featured">Featured</label></div>
                    </div>
                </div>
                <div class="mb-3"><label class="form-label" for="short_description">Short description</label><textarea class="form-control @error('short_description') is-invalid @enderror" id="short_description" name="short_description" rows="3" maxlength="500">{{ old('short_description', $package->short_description) }}</textarea>@error('short_description')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div><label class="form-label" for="description">Full description</label><textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="5">{{ old('description', $package->description) }}</textarea>@error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Features</h2><p class="small text-secondary mb-0">Shown on pricing cards and reused in proposal items.</p></div>
            <div class="card-body p-4">
                <div data-repeatable-list="features">
                    @foreach($featureRows as $index => $feature)
                        <div class="row g-2 align-items-center mb-2" data-repeatable-row>
                            <div class="col"><input class="form-control" name="features[{{ $index }}][text]" value="{{ is_array($feature) ? ($feature['text'] ?? '') : $feature }}" placeholder="Feature text"></div>
                            <div class="col-auto"><input name="features[{{ $index }}][included]" type="hidden" value="0"><div class="form-check"><input class="form-check-input" id="feature_included_{{ $index }}" name="features[{{ $index }}][included]" type="checkbox" value="1" @checked(is_array($feature) ? ($feature['included'] ?? true) : true)><label class="form-check-label" for="feature_included_{{ $index }}">Included</label></div></div>
                            <div class="col-auto"><button class="btn btn-outline-danger" type="button" data-remove-row>Remove</button></div>
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-sm btn-outline-primary" type="button" data-add-row="features">Add Feature</button>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Deliverables</h2></div>
            <div class="card-body p-4">
                <div data-repeatable-list="deliverables">
                    @foreach($deliverableRows as $index => $deliverable)
                        <div class="input-group mb-2" data-repeatable-row><input class="form-control" name="deliverables[{{ $index }}]" value="{{ $deliverable }}" placeholder="Responsive website"><button class="btn btn-outline-danger" type="button" data-remove-row>Remove</button></div>
                    @endforeach
                </div>
                <button class="btn btn-sm btn-outline-primary" type="button" data-add-row="deliverables">Add Deliverable</button>
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Client Requirements</h2></div>
            <div class="card-body p-4">
                <div data-repeatable-list="requirements">
                    @foreach($requirementRows as $index => $requirement)
                        <div class="input-group mb-2" data-repeatable-row><input class="form-control" name="requirements[{{ $index }}]" value="{{ $requirement }}" placeholder="Logo"><button class="btn btn-outline-danger" type="button" data-remove-row>Remove</button></div>
                    @endforeach
                </div>
                <button class="btn btn-sm btn-outline-primary" type="button" data-add-row="requirements">Add Requirement</button>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Pricing</h2></div>
            <div class="card-body p-4">
                <div class="mb-3"><label class="form-label" for="price_label">Price label</label><input class="form-control @error('price_label') is-invalid @enderror" id="price_label" name="price_label" value="{{ old('price_label', $package->price_label) }}" maxlength="100" placeholder="Rs. 9,999 - Rs. 14,999">@error('price_label')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="row g-3 mb-3">
                    <div class="col-6"><label class="form-label" for="starting_price">Starting price</label><input class="form-control @error('starting_price') is-invalid @enderror" id="starting_price" name="starting_price" type="number" min="0" step="0.01" value="{{ old('starting_price', $package->starting_price) }}">@error('starting_price')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-6"><label class="form-label" for="max_price">Max price</label><input class="form-control @error('max_price') is-invalid @enderror" id="max_price" name="max_price" type="number" min="0" step="0.01" value="{{ old('max_price', $package->max_price) }}">@error('max_price')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-5"><label class="form-label" for="currency">Currency</label><input class="form-control @error('currency') is-invalid @enderror" id="currency" name="currency" maxlength="10" value="{{ old('currency', $package->currency ?: 'INR') }}">@error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-7"><label class="form-label" for="billing_cycle">Billing cycle</label><select class="form-select @error('billing_cycle') is-invalid @enderror" id="billing_cycle" name="billing_cycle"><option value="">Not specified</option>@foreach(\App\Models\ServicePackage::BILLING_CYCLES as $cycle)<option value="{{ $cycle }}" @selected(old('billing_cycle', $package->billing_cycle) === $cycle)>{{ \App\Models\ServicePackage::label($cycle) }}</option>@endforeach</select>@error('billing_cycle')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mb-3"><label class="form-label" for="timeline">Timeline</label><input class="form-control @error('timeline') is-invalid @enderror" id="timeline" name="timeline" value="{{ old('timeline', $package->timeline) }}" maxlength="100" placeholder="7-10 days">@error('timeline')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div><label class="form-label" for="support_period">Support period</label><input class="form-control @error('support_period') is-invalid @enderror" id="support_period" name="support_period" value="{{ old('support_period', $package->support_period) }}" maxlength="100" placeholder="15 days">@error('support_period')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">CTA & SEO</h2></div>
            <div class="card-body p-4">
                <div class="mb-3"><label class="form-label" for="button_text">Button text</label><input class="form-control @error('button_text') is-invalid @enderror" id="button_text" name="button_text" value="{{ old('button_text', $package->button_text) }}" maxlength="100">@error('button_text')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label" for="button_url">Button URL</label><input class="form-control @error('button_url') is-invalid @enderror" id="button_url" name="button_url" value="{{ old('button_url', $package->button_url) }}" maxlength="255">@error('button_url')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label" for="meta_title">Meta title</label><input class="form-control @error('meta_title') is-invalid @enderror" id="meta_title" name="meta_title" value="{{ old('meta_title', $package->meta_title) }}" maxlength="255">@error('meta_title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div><label class="form-label" for="meta_description">Meta description</label><textarea class="form-control @error('meta_description') is-invalid @enderror" id="meta_description" name="meta_description" rows="4" maxlength="500">{{ old('meta_description', $package->meta_description) }}</textarea>@error('meta_description')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ $package->exists ? route('admin.service-packages.show', $package) : route('admin.service-packages.index') }}">Cancel</a>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('[data-service-package-form]');
            if (!form) return;

            const renumber = (key) => {
                form.querySelectorAll(`[data-repeatable-list="${key}"] [data-repeatable-row]`).forEach((row, index) => {
                    row.querySelectorAll('[name]').forEach((field) => {
                        if (key === 'features') {
                            field.name = field.name.replace(/features\[\d+\]/, `features[${index}]`);
                        } else {
                            field.name = field.name.replace(new RegExp(`${key}\\[\\d+\\]`), `${key}[${index}]`);
                        }
                    });
                });
            };

            const addRow = (key) => {
                const list = form.querySelector(`[data-repeatable-list="${key}"]`);
                const index = list.querySelectorAll('[data-repeatable-row]').length;
                const row = document.createElement(key === 'features' ? 'div' : 'div');
                row.dataset.repeatableRow = '1';
                if (key === 'features') {
                    row.className = 'row g-2 align-items-center mb-2';
                    row.innerHTML = `<div class="col"><input class="form-control" name="features[${index}][text]" placeholder="Feature text"></div><div class="col-auto"><input name="features[${index}][included]" type="hidden" value="0"><div class="form-check"><input class="form-check-input" name="features[${index}][included]" type="checkbox" value="1" checked><label class="form-check-label">Included</label></div></div><div class="col-auto"><button class="btn btn-outline-danger" type="button" data-remove-row>Remove</button></div>`;
                } else {
                    row.className = 'input-group mb-2';
                    row.innerHTML = `<input class="form-control" name="${key}[${index}]" placeholder="${key === 'deliverables' ? 'Responsive website' : 'Logo'}"><button class="btn btn-outline-danger" type="button" data-remove-row>Remove</button>`;
                }
                list.appendChild(row);
            };

            form.addEventListener('click', (event) => {
                const addButton = event.target.closest('[data-add-row]');
                if (addButton) {
                    addRow(addButton.dataset.addRow);
                    return;
                }

                const removeButton = event.target.closest('[data-remove-row]');
                if (!removeButton) return;
                const list = removeButton.closest('[data-repeatable-list]');
                const key = list.dataset.repeatableList;
                const rows = list.querySelectorAll('[data-repeatable-row]');
                if (rows.length === 1) {
                    rows[0].querySelectorAll('input[type="text"], input:not([type]), textarea').forEach((field) => field.value = '');
                    return;
                }

                removeButton.closest('[data-repeatable-row]').remove();
                renumber(key);
            });
        });
    </script>
@endpush
