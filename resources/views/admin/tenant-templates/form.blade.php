<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Template information</h2>
                <p class="text-secondary small mb-0">Name the reusable site template and connect it to its demo source.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-7">
                        <label class="form-label" for="name">Template name <span class="text-danger">*</span></label>
                        <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" type="text" value="{{ old('name', $tenantTemplate->name) }}" maxlength="255" required>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="slug">Slug <span class="text-danger">*</span></label>
                        <input class="form-control @error('slug') is-invalid @enderror" id="slug" name="slug" type="text" value="{{ old('slug', $tenantTemplate->slug) }}" maxlength="255" required>
                        @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="category">Category</label>
                        <input class="form-control @error('category') is-invalid @enderror" id="category" name="category" type="text" value="{{ old('category', $tenantTemplate->category) }}" maxlength="255" list="template-categories">
                        <datalist id="template-categories">
                            @foreach($categories as $category)
                                <option value="{{ $category }}"></option>
                            @endforeach
                        </datalist>
                        @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="source_tenant_id">Source tenant <span class="text-danger">*</span></label>
                        <select class="form-select @error('source_tenant_id') is-invalid @enderror" id="source_tenant_id" name="source_tenant_id" required>
                            <option value="">Select source tenant</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((int) old('source_tenant_id', $tenantTemplate->source_tenant_id) === $tenant->id)>
                                    {{ $tenant->name }} ({{ $tenant->slug }})
                                </option>
                            @endforeach
                        </select>
                        @error('source_tenant_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div>
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="6">{{ old('description', $tenantTemplate->description) }}</textarea>
                    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Thumbnail</h2>
                <p class="text-secondary small mb-0">Show a quick visual cue for this template.</p>
            </div>
            <div class="card-body p-4">
                @if($tenantTemplate->thumbnail)
                    <img class="img-fluid rounded border mb-3" src="{{ asset($tenantTemplate->thumbnail) }}" alt="{{ $tenantTemplate->name }} thumbnail">
                @endif
                <input class="form-control @error('thumbnail') is-invalid @enderror" id="thumbnail" name="thumbnail" type="file" accept=".jpg,.jpeg,.png,.webp,.svg">
                <div class="form-text">JPG, PNG, WebP, or SVG. Maximum 2 MB.</div>
                @error('thumbnail') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Status</h2>
                <p class="text-secondary small mb-0">Control availability and ordering.</p>
            </div>
            <div class="card-body p-4">
                <input name="status" type="hidden" value="0">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" id="status" name="status" type="checkbox" value="1" @checked(old('status', $tenantTemplate->status ?? true))>
                    <label class="form-check-label" for="status">Active template</label>
                </div>

                <input name="is_default" type="hidden" value="0">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" id="is_default" name="is_default" type="checkbox" value="1" @checked(old('is_default', $tenantTemplate->is_default ?? false))>
                    <label class="form-check-label" for="is_default">Default template</label>
                </div>

                <label class="form-label" for="sort_order">Sort order</label>
                <input class="form-control @error('sort_order') is-invalid @enderror" id="sort_order" name="sort_order" type="number" value="{{ old('sort_order', $tenantTemplate->sort_order ?? 0) }}" min="0">
                @error('sort_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ $tenantTemplate->exists ? route('admin.tenant-templates.show', $tenantTemplate) : route('admin.tenant-templates.index') }}">Cancel</a>
        </div>
    </div>
</div>
