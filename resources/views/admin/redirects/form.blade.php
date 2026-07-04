@php
    $typeLabels = [
        'manual' => 'Manual',
        'page_slug_change' => 'Page slug change',
        'blog_slug_change' => 'Blog slug change',
        'service_slug_change' => 'Service slug change',
        'broken_link_fix' => 'Broken link fix',
        'system' => 'System',
    ];
@endphp

<form method="POST" action="{{ $action }}">
    @csrf
    @if($method !== 'POST')
        @method($method)
    @endif

    @if($brokenLink)
        <input type="hidden" name="broken_link_id" value="{{ $brokenLink->id }}">
        <div class="alert alert-info border-0" role="alert">
            Creating a redirect for broken link <code>{{ $brokenLink->path }}</code>.
        </div>
    @endif

    <div class="alert alert-warning border-0" role="alert">
        301 redirects are permanent and may be cached by browsers/search engines. Use 302 for temporary redirects.
    </div>

    <div class="card content-card">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-lg-6">
                    <label class="form-label" for="source_path">Source path</label>
                    <input class="form-control @error('source_path') is-invalid @enderror" id="source_path" name="source_path" value="{{ old('source_path', $redirect->source_path) }}" placeholder="/old-page" required>
                    <div class="form-text">Use an internal public path only.</div>
                    @error('source_path')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-lg-6">
                    <label class="form-label" for="target_url">Target URL</label>
                    <input class="form-control @error('target_url') is-invalid @enderror" id="target_url" name="target_url" value="{{ old('target_url', $redirect->target_url) }}" placeholder="/new-page" required>
                    <div class="form-text">Prefer internal paths. External URLs require confirmation.</div>
                    @error('target_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="status_code">Status code</label>
                    <select class="form-select @error('status_code') is-invalid @enderror" id="status_code" name="status_code">
                        <option value="301" @selected((int) old('status_code', $redirect->status_code ?: 301) === 301)>301 permanent</option>
                        <option value="302" @selected((int) old('status_code', $redirect->status_code ?: 301) === 302)>302 temporary</option>
                    </select>
                    @error('status_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="type">Type</label>
                    <select class="form-select @error('type') is-invalid @enderror" id="type" name="type">
                        @foreach(\App\Models\Redirect::TYPES as $type)
                            <option value="{{ $type }}" @selected(old('type', $redirect->type ?: 'manual') === $type)>{{ $typeLabels[$type] ?? ucfirst(str_replace('_', ' ', $type)) }}</option>
                        @endforeach
                    </select>
                    @error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label class="form-label d-block">Status</label>
                    <div class="form-check form-switch mt-2">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" id="is_active" name="is_active" type="checkbox" value="1" @checked((bool) old('is_active', $redirect->exists ? $redirect->is_active : true))>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    @error('is_active')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>

                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="3" maxlength="1000">{{ old('description', $redirect->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12">
                    <div class="form-check">
                        <input type="hidden" name="allow_external_target" value="0">
                        <input class="form-check-input @error('allow_external_target') is-invalid @enderror" id="allow_external_target" name="allow_external_target" type="checkbox" value="1" @checked((bool) old('allow_external_target', false))>
                        <label class="form-check-label" for="allow_external_target">Confirm external target URL</label>
                        @error('allow_external_target')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card-footer d-flex justify-content-end gap-2">
            <a class="btn btn-light" href="{{ route('admin.redirects.index') }}">Cancel</a>
            <button class="btn btn-primary" type="submit">Save redirect</button>
        </div>
    </div>
</form>
