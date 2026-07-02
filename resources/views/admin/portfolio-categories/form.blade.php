@if($errors->any())
    <div class="alert alert-danger">
        <strong>Please check the highlighted fields.</strong>
        <ul class="mb-0 mt-2">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card">
            <div class="card-header">
                <h2 class="h5 mb-1">Category Details</h2>
                <p class="text-secondary small mb-0">Name and describe the public case-study grouping.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-7">
                        <label class="form-label" for="name">Name <span class="text-danger">*</span></label>
                        <input
                            class="form-control @error('name') is-invalid @enderror"
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name', $category->name) }}"
                            maxlength="255"
                            required
                        >
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="slug">Slug</label>
                        <div class="input-group">
                            <span class="input-group-text">/portfolio/category/</span>
                            <input
                                class="form-control @error('slug') is-invalid @enderror"
                                id="slug"
                                name="slug"
                                type="text"
                                value="{{ old('slug', $category->slug) }}"
                                maxlength="255"
                                placeholder="generated-from-name"
                            >
                            @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-text">Leave blank to generate it from the name.</div>
                    </div>
                </div>

                <div>
                    <label class="form-label" for="description">Description</label>
                    <textarea
                        class="form-control @error('description') is-invalid @enderror"
                        id="description"
                        name="description"
                        rows="6"
                        maxlength="1000"
                    >{{ old('description', $category->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Display Settings</h2>
            </div>
            <div class="card-body p-4">
                <div class="mb-4">
                    <label class="form-label" for="sort_order">Sort order</label>
                    <input
                        class="form-control @error('sort_order') is-invalid @enderror"
                        id="sort_order"
                        name="sort_order"
                        type="number"
                        value="{{ old('sort_order', $category->sort_order ?? 0) }}"
                    >
                    <div class="form-text">Lower numbers appear first.</div>
                    @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <input name="status" type="hidden" value="0">
                <div class="form-check form-switch">
                    <input
                        class="form-check-input"
                        id="status"
                        name="status"
                        type="checkbox"
                        value="1"
                        @checked(old('status', $category->status ?? true))
                    >
                    <label class="form-check-label" for="status">Active</label>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ route('admin.portfolio-categories.index') }}">Cancel</a>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        const categoryNameField = document.getElementById('name');
        const categorySlugField = document.getElementById('slug');
        let categorySlugWasEdited = Boolean(categorySlugField?.value.trim());

        const categorySlugify = (value) => value
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');

        categorySlugField?.addEventListener('input', () => {
            categorySlugWasEdited = categorySlugField.value.trim() !== '';
        });

        categoryNameField?.addEventListener('input', () => {
            if (categorySlugField && ! categorySlugWasEdited) {
                categorySlugField.value = categorySlugify(categoryNameField.value);
            }
        });
    </script>
@endpush
