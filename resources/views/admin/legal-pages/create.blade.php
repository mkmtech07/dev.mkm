@extends('layouts.admin')

@section('title', 'Legal Page Generator')
@section('page-title', 'Legal Page Generator')

@section('content')
    @php
        $field = fn (string $key, mixed $default = '') => old($key, $formData[$key] ?? $default);
        $selectedType = old('page_type', $selectedType);
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">{{ $existingPage ? 'Edit legal page' : 'Generate legal page' }}</h2>
            <p class="text-secondary mb-0">Create editable policy content and save it as a normal CMS page.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.legal-pages.index') }}">Back to legal pages</a>
    </div>

    <div class="alert alert-warning border-0" role="alert">
        This generator does not provide legal advice. Generated content is a general template and should be reviewed before publishing.
    </div>

    @if($existingPage)
        <div class="alert alert-info border-0" role="alert">
            Saving this form will update the existing CMS page <strong>/{{ $existingPage->slug }}</strong> after preview confirmation.
        </div>
    @endif

    <form method="POST" action="{{ route('admin.legal-pages.preview') }}">
        @csrf
        @if($existingPage)
            <input type="hidden" name="existing_page_id" value="{{ $existingPage->id }}">
        @endif
        <input type="hidden" name="regenerate" value="{{ $isRegenerate ? '1' : '0' }}">

        <div class="row g-4">
            <div class="col-xl-8">
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Page setup</h2>
                        <p class="small text-secondary mb-0">Choose the policy type, URL, and publication state.</p>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="page_type">Legal page type <span class="text-danger">*</span></label>
                                <select class="form-select @error('page_type') is-invalid @enderror" id="page_type" name="page_type" required>
                                    @foreach($pageTypes as $type => $config)
                                        <option value="{{ $type }}" @selected($selectedType === $type)>{{ $config['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('page_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="status">Status</label>
                                <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                                    <option value="draft" @selected($field('status') === 'draft')>Draft</option>
                                    <option value="published" @selected($field('status') === 'published')>Published</option>
                                    <option value="hidden" @selected($field('status') === 'hidden')>Hidden</option>
                                </select>
                                @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" for="title">Title <span class="text-danger">*</span></label>
                                <input class="form-control @error('title') is-invalid @enderror" id="title" name="title" type="text" value="{{ $field('title') }}" maxlength="255" required>
                                @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="slug">Slug <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">/</span>
                                    <input class="form-control @error('slug') is-invalid @enderror" id="slug" name="slug" type="text" value="{{ $field('slug') }}" maxlength="255" required>
                                    @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>
                            <div class="col-12">
                                <input name="add_to_footer" type="hidden" value="0">
                                <div class="form-check">
                                    <input class="form-check-input" id="add_to_footer" name="add_to_footer" type="checkbox" value="1" @checked((bool) $field('add_to_footer'))>
                                    <label class="form-check-label" for="add_to_footer">Add link to footer</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Editable content</h2>
                        <p class="small text-secondary mb-0">Review and customize the generated draft before previewing.</p>
                    </div>
                    <div class="card-body p-4">
                        <textarea class="form-control @error('content') is-invalid @enderror" id="content" name="content" rows="22">{{ $field('content') }}</textarea>
                        @error('content') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="card content-card">
                    <div class="card-header">
                        <h2 class="h5 mb-1">SEO details</h2>
                        <p class="small text-secondary mb-0">Optional metadata for the generated CMS page.</p>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label class="form-label" for="meta_title">Meta title</label>
                            <input class="form-control @error('meta_title') is-invalid @enderror" id="meta_title" name="meta_title" type="text" value="{{ $field('meta_title') }}" maxlength="255">
                            @error('meta_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label class="form-label" for="meta_description">Meta description</label>
                            <textarea class="form-control @error('meta_description') is-invalid @enderror" id="meta_description" name="meta_description" rows="4" maxlength="500">{{ $field('meta_description') }}</textarea>
                            @error('meta_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Business details</h2>
                        <p class="small text-secondary mb-0">Defaults come from Website Settings when available.</p>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label class="form-label" for="business_name">Business name</label>
                            <input class="form-control @error('business_name') is-invalid @enderror" id="business_name" name="business_name" type="text" value="{{ $field('business_name') }}" maxlength="255">
                            @error('business_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="website_url">Website URL</label>
                            <input class="form-control @error('website_url') is-invalid @enderror" id="website_url" name="website_url" type="url" value="{{ $field('website_url') }}" maxlength="255">
                            @error('website_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="contact_email">Contact email</label>
                            <input class="form-control @error('contact_email') is-invalid @enderror" id="contact_email" name="contact_email" type="email" value="{{ $field('contact_email') }}" maxlength="255">
                            @error('contact_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="phone">Phone</label>
                            <input class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" type="text" value="{{ $field('phone') }}" maxlength="30">
                            @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="address">Address</label>
                            <textarea class="form-control @error('address') is-invalid @enderror" id="address" name="address" rows="3" maxlength="500">{{ $field('address') }}</textarea>
                            @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="country">Country</label>
                                <input class="form-control @error('country') is-invalid @enderror" id="country" name="country" type="text" value="{{ $field('country') }}" maxlength="100">
                                @error('country') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="state">State</label>
                                <input class="form-control @error('state') is-invalid @enderror" id="state" name="state" type="text" value="{{ $field('state') }}" maxlength="100">
                                @error('state') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="effective_date">Effective date</label>
                                <input class="form-control @error('effective_date') is-invalid @enderror" id="effective_date" name="effective_date" type="date" value="{{ $field('effective_date') }}">
                                @error('effective_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="last_updated_date">Last updated</label>
                                <input class="form-control @error('last_updated_date') is-invalid @enderror" id="last_updated_date" name="last_updated_date" type="date" value="{{ $field('last_updated_date') }}">
                                @error('last_updated_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card content-card">
                    <div class="card-body d-grid gap-2">
                        <button class="btn btn-primary btn-lg" type="submit">
                            <i class="bi bi-eye me-1"></i> Preview before saving
                        </button>
                        <a class="btn btn-light" href="{{ route('admin.legal-pages.index') }}">Cancel</a>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script src="https://cdn.ckeditor.com/ckeditor5/41.4.2/classic/ckeditor.js"></script>
    <script>
        const typeSelect = document.getElementById('page_type');
        const createUrl = @json(route('admin.legal-pages.create'));
        const currentType = @json($selectedType);

        if (typeSelect) {
            typeSelect.addEventListener('change', () => {
                if (typeSelect.value && typeSelect.value !== currentType) {
                    window.location.href = `${createUrl}?type=${encodeURIComponent(typeSelect.value)}`;
                }
            });
        }

        if (window.ClassicEditor) {
            ClassicEditor.create(document.getElementById('content')).catch((error) => console.error(error));
        }
    </script>
@endpush
