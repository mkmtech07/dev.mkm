@php
    $featuresText = old('features_text', implode("\n", $portfolio->features ?? []));
    $technologiesText = old('technologies_text', implode("\n", $portfolio->technologies ?? []));
    $servicesText = old('services_delivered_text', implode("\n", $portfolio->services_delivered ?? []));
    $imagesText = old('images_text', implode("\n", $portfolio->images ?? []));
@endphp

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
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Case Study Content</h2>
                <p class="text-secondary small mb-0">Write the public portfolio title, summary, challenge, solution, and outcome.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-7">
                        <label class="form-label" for="title">Title <span class="text-danger">*</span></label>
                        <input
                            class="form-control @error('title') is-invalid @enderror"
                            id="title"
                            name="title"
                            type="text"
                            value="{{ old('title', $portfolio->title) }}"
                            maxlength="255"
                            required
                        >
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="slug">Slug</label>
                        <div class="input-group">
                            <span class="input-group-text">/portfolio/</span>
                            <input
                                class="form-control @error('slug') is-invalid @enderror"
                                id="slug"
                                name="slug"
                                type="text"
                                value="{{ old('slug', $portfolio->slug) }}"
                                maxlength="255"
                                placeholder="generated-from-title"
                            >
                            @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-text">Leave blank to generate it from the title.</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="short_description">Short description</label>
                    <textarea
                        class="form-control @error('short_description') is-invalid @enderror"
                        id="short_description"
                        name="short_description"
                        rows="3"
                        maxlength="500"
                    >{{ old('short_description', $portfolio->short_description) }}</textarea>
                    @error('short_description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="description">Full description</label>
                    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="8">{{ old('description', $portfolio->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="problem">Client problem</label>
                        <textarea class="form-control @error('problem') is-invalid @enderror" id="problem" name="problem" rows="6">{{ old('problem', $portfolio->problem) }}</textarea>
                        @error('problem')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="solution">Solution delivered</label>
                        <textarea class="form-control @error('solution') is-invalid @enderror" id="solution" name="solution" rows="6">{{ old('solution', $portfolio->solution) }}</textarea>
                        @error('solution')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div>
                    <label class="form-label" for="result_summary">Result summary</label>
                    <textarea class="form-control @error('result_summary') is-invalid @enderror" id="result_summary" name="result_summary" rows="5">{{ old('result_summary', $portfolio->result_summary) }}</textarea>
                    @error('result_summary')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Deliverables</h2>
                <p class="text-secondary small mb-0">One item per line for lists shown on the public case-study page.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="features_text">Key features</label>
                        <textarea class="form-control @error('features') is-invalid @enderror" id="features_text" name="features_text" rows="8">{{ $featuresText }}</textarea>
                        @error('features')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="technologies_text">Technologies</label>
                        <textarea class="form-control @error('technologies') is-invalid @enderror" id="technologies_text" name="technologies_text" rows="8">{{ $technologiesText }}</textarea>
                        @error('technologies')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="services_delivered_text">Services delivered</label>
                        <textarea class="form-control @error('services_delivered') is-invalid @enderror" id="services_delivered_text" name="services_delivered_text" rows="8">{{ $servicesText }}</textarea>
                        @error('services_delivered')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Screenshots</h2>
                <p class="text-secondary small mb-0">Keep existing screenshot paths, add Media Library paths, or upload new screenshots.</p>
            </div>
            <div class="card-body p-4">
                @if(($portfolio->images ?? []) !== [])
                    <div class="row g-3 mb-3">
                        @foreach($portfolio->images as $image)
                            <div class="col-sm-6 col-lg-4">
                                <img class="img-fluid rounded border" src="{{ asset($image) }}" alt="Portfolio screenshot preview">
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="mb-3">
                    <label class="form-label" for="images_text">Existing image paths</label>
                    <textarea class="form-control @error('images') is-invalid @enderror" id="images_text" name="images_text" rows="5" placeholder="assets/images/portfolios/example.webp">{{ $imagesText }}</textarea>
                    <div class="form-text">One path per line. Remove a line to detach that screenshot.</div>
                    @error('images')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label class="form-label" for="new_images">Upload screenshots</label>
                    <input
                        class="form-control @error('new_images') is-invalid @enderror @error('new_images.*') is-invalid @enderror"
                        id="new_images"
                        name="new_images[]"
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp"
                        multiple
                    >
                    <div class="form-text">JPG, PNG, or WebP. Up to 12 files, 4 MB each.</div>
                    @error('new_images')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @error('new_images.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header">
                <h2 class="h5 mb-1">Search and Social Metadata</h2>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="meta_title">Meta title</label>
                        <input class="form-control @error('meta_title') is-invalid @enderror" id="meta_title" name="meta_title" value="{{ old('meta_title', $portfolio->meta_title) }}" maxlength="255">
                        @error('meta_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="case_study_url">External case-study URL</label>
                        <input class="form-control @error('case_study_url') is-invalid @enderror" id="case_study_url" name="case_study_url" type="url" value="{{ old('case_study_url', $portfolio->case_study_url) }}" maxlength="255">
                        @error('case_study_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div>
                    <label class="form-label" for="meta_description">Meta description</label>
                    <textarea class="form-control @error('meta_description') is-invalid @enderror" id="meta_description" name="meta_description" rows="4" maxlength="500">{{ old('meta_description', $portfolio->meta_description) }}</textarea>
                    @error('meta_description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Publishing</h2>
                <p class="text-secondary small mb-0">Control category, source project, status, and display order.</p>
            </div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="portfolio_category_id">Category</label>
                    <select class="form-select @error('portfolio_category_id') is-invalid @enderror" id="portfolio_category_id" name="portfolio_category_id">
                        <option value="">Uncategorized</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) old('portfolio_category_id', $portfolio->portfolio_category_id) === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @error('portfolio_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="client_project_id">Client project</label>
                    <select class="form-select @error('client_project_id') is-invalid @enderror" id="client_project_id" name="client_project_id">
                        <option value="">No project attached</option>
                        @foreach($clientProjects as $project)
                            <option value="{{ $project->id }}" @selected((int) old('client_project_id', $portfolio->client_project_id) === $project->id)>
                                {{ $project->project_no ?: 'Project #'.$project->id }} - {{ $project->project_title ?: $project->client_name }}
                            </option>
                        @endforeach
                    </select>
                    @error('client_project_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="status">Status</label>
                        <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                            @foreach(\App\Models\Portfolio::STATUSES as $item)
                                <option value="{{ $item }}" @selected(old('status', $portfolio->status ?: 'draft') === $item)>{{ \App\Models\Portfolio::label($item) }}</option>
                            @endforeach
                        </select>
                        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sort_order">Sort order</label>
                        <input class="form-control @error('sort_order') is-invalid @enderror" id="sort_order" name="sort_order" type="number" value="{{ old('sort_order', $portfolio->sort_order ?? 0) }}">
                        @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <input name="is_featured" type="hidden" value="0">
                <div class="form-check form-switch">
                    <input
                        class="form-check-input"
                        id="is_featured"
                        name="is_featured"
                        type="checkbox"
                        value="1"
                        @checked(old('is_featured', $portfolio->is_featured ?? false))
                    >
                    <label class="form-check-label" for="is_featured">Featured case study</label>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Client and Project</h2>
            </div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="client_name">Client name</label>
                    <input class="form-control @error('client_name') is-invalid @enderror" id="client_name" name="client_name" value="{{ old('client_name', $portfolio->client_name) }}" maxlength="255">
                    @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="business_name">Business name</label>
                    <input class="form-control @error('business_name') is-invalid @enderror" id="business_name" name="business_name" value="{{ old('business_name', $portfolio->business_name) }}" maxlength="255">
                    @error('business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="business_type">Business type</label>
                        <input class="form-control @error('business_type') is-invalid @enderror" id="business_type" name="business_type" value="{{ old('business_type', $portfolio->business_type) }}" maxlength="100">
                        @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="project_type">Project type</label>
                        <select class="form-select @error('project_type') is-invalid @enderror" id="project_type" name="project_type">
                            <option value="">Select type</option>
                            @foreach(\App\Models\Portfolio::PROJECT_TYPES as $type)
                                <option value="{{ $type }}" @selected(old('project_type', $portfolio->project_type) === $type)>{{ \App\Models\Portfolio::label($type) }}</option>
                            @endforeach
                        </select>
                        @error('project_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="project_duration">Duration</label>
                        <input class="form-control @error('project_duration') is-invalid @enderror" id="project_duration" name="project_duration" value="{{ old('project_duration', $portfolio->project_duration) }}" maxlength="100">
                        @error('project_duration')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="project_budget_label">Budget label</label>
                        <input class="form-control @error('project_budget_label') is-invalid @enderror" id="project_budget_label" name="project_budget_label" value="{{ old('project_budget_label', $portfolio->project_budget_label) }}" maxlength="100">
                        @error('project_budget_label')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="completion_date">Completion date</label>
                    <input class="form-control @error('completion_date') is-invalid @enderror" id="completion_date" name="completion_date" type="date" value="{{ old('completion_date', $portfolio->completion_date?->format('Y-m-d')) }}">
                    @error('completion_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="demo_url">Demo URL</label>
                        <input class="form-control @error('demo_url') is-invalid @enderror" id="demo_url" name="demo_url" type="url" value="{{ old('demo_url', $portfolio->demo_url) }}" maxlength="255">
                        @error('demo_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="live_url">Live URL</label>
                        <input class="form-control @error('live_url') is-invalid @enderror" id="live_url" name="live_url" type="url" value="{{ old('live_url', $portfolio->live_url) }}" maxlength="255">
                        @error('live_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Client Testimonial</h2>
            </div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="testimonial_text">Testimonial</label>
                    <textarea class="form-control @error('testimonial_text') is-invalid @enderror" id="testimonial_text" name="testimonial_text" rows="5">{{ old('testimonial_text', $portfolio->testimonial_text) }}</textarea>
                    @error('testimonial_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="testimonial_author">Author</label>
                    <input class="form-control @error('testimonial_author') is-invalid @enderror" id="testimonial_author" name="testimonial_author" value="{{ old('testimonial_author', $portfolio->testimonial_author) }}" maxlength="255">
                    @error('testimonial_author')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        @foreach([
            'thumbnail' => ['Thumbnail image', $portfolio->thumbnail, 'portfolio-thumbnail-preview'],
            'og_image' => ['Open Graph image', $portfolio->og_image, 'portfolio-og-image-preview'],
        ] as $field => [$label, $currentImage, $previewId])
            <div class="card content-card mb-4">
                <div class="card-header">
                    <h2 class="h5 mb-1">{{ $label }}</h2>
                </div>
                <div class="card-body p-4">
                    <img
                        id="{{ $previewId }}"
                        class="img-fluid rounded border mb-3 {{ $currentImage ? '' : 'd-none' }}"
                        @if($currentImage) src="{{ asset($currentImage) }}" @endif
                        alt="{{ $label }} preview"
                    >
                    <input
                        class="form-control @error($field) is-invalid @enderror"
                        id="{{ $field }}"
                        name="{{ $field }}"
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp"
                        data-preview="{{ $previewId }}"
                    >
                    <div class="form-text">JPG, PNG, or WebP. Maximum 4 MB.</div>
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @include('admin.components.media-picker', [
                        'inputName' => $field,
                        'previewUrl' => $currentImage ? asset($currentImage) : null,
                        'label' => $label,
                        'acceptType' => 'image',
                    ])
                </div>
            </div>
        @endforeach

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ route('admin.portfolios.index') }}">Cancel</a>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        const portfolioTitleField = document.getElementById('title');
        const portfolioSlugField = document.getElementById('slug');
        let portfolioSlugWasEdited = Boolean(portfolioSlugField?.value.trim());

        const portfolioSlugify = (value) => value
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');

        portfolioSlugField?.addEventListener('input', () => {
            portfolioSlugWasEdited = portfolioSlugField.value.trim() !== '';
        });

        portfolioTitleField?.addEventListener('input', () => {
            if (portfolioSlugField && ! portfolioSlugWasEdited) {
                portfolioSlugField.value = portfolioSlugify(portfolioTitleField.value);
            }
        });

        document.querySelectorAll('input[data-preview]').forEach((input) => {
            input.addEventListener('change', (event) => {
                const [file] = event.target.files;
                const preview = document.getElementById(event.target.dataset.preview);

                if (! file || ! preview) {
                    return;
                }

                preview.src = URL.createObjectURL(file);
                preview.classList.remove('d-none');
            });
        });
    </script>
@endpush
