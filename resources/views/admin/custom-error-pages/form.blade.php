<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h3 class="h6 mb-0">Content</h3>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="title">Title</label>
                        <input class="form-control @error('title') is-invalid @enderror" id="title" name="title" value="{{ old('title', $errorPage->title) }}" maxlength="255">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="subtitle">Subtitle</label>
                        <input class="form-control @error('subtitle') is-invalid @enderror" id="subtitle" name="subtitle" value="{{ old('subtitle', $errorPage->subtitle) }}" maxlength="255">
                        @error('subtitle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="message">Message</label>
                        <textarea class="form-control @error('message') is-invalid @enderror" id="message" name="message" rows="4" maxlength="1000">{{ old('message', $errorPage->message) }}</textarea>
                        @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="illustration">Illustration label</label>
                        <input class="form-control @error('illustration') is-invalid @enderror" id="illustration" name="illustration" value="{{ old('illustration', $errorPage->illustration) }}" maxlength="255">
                        @error('illustration')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="status">Status</label>
                        <input type="hidden" name="status" value="0">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="status" name="status" value="1" @checked(old('status', $errorPage->status))>
                            <label class="form-check-label" for="status">Use custom content on public error page</label>
                        </div>
                        @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header">
                <h3 class="h6 mb-0">Buttons</h3>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="button_text">Primary button text</label>
                        <input class="form-control @error('button_text') is-invalid @enderror" id="button_text" name="button_text" value="{{ old('button_text', $errorPage->button_text) }}" maxlength="100">
                        @error('button_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="button_url">Primary button URL</label>
                        <input class="form-control @error('button_url') is-invalid @enderror" id="button_url" name="button_url" value="{{ old('button_url', $errorPage->button_url) }}" maxlength="255" placeholder="/">
                        @error('button_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="secondary_button_text">Secondary button text</label>
                        <input class="form-control @error('secondary_button_text') is-invalid @enderror" id="secondary_button_text" name="secondary_button_text" value="{{ old('secondary_button_text', $errorPage->secondary_button_text) }}" maxlength="100">
                        @error('secondary_button_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="secondary_button_url">Secondary button URL</label>
                        <input class="form-control @error('secondary_button_url') is-invalid @enderror" id="secondary_button_url" name="secondary_button_url" value="{{ old('secondary_button_url', $errorPage->secondary_button_url) }}" maxlength="255" placeholder="/contact">
                        @error('secondary_button_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h3 class="h6 mb-0">SEO</h3>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="meta_title">Meta title</label>
                    <input class="form-control @error('meta_title') is-invalid @enderror" id="meta_title" name="meta_title" value="{{ old('meta_title', $errorPage->meta_title) }}" maxlength="255">
                    @error('meta_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-0">
                    <label class="form-label" for="meta_description">Meta description</label>
                    <textarea class="form-control @error('meta_description') is-invalid @enderror" id="meta_description" name="meta_description" rows="4" maxlength="500">{{ old('meta_description', $errorPage->meta_description) }}</textarea>
                    @error('meta_description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="card content-card">
            <div class="card-body">
                <div class="d-grid gap-2">
                    <button class="btn btn-primary" type="submit">Save Error Page</button>
                    <a class="btn btn-light" href="{{ route('admin.custom-error-pages.index') }}">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</div>
