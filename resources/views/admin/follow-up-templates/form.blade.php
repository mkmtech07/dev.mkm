@php
    $selectedVariables = old('variables', implode("\n", $template->variables ?? []));
    if (is_array($selectedVariables)) {
        $selectedVariables = implode("\n", $selectedVariables);
    }
@endphp

@if ($errors->any())
    <div class="alert alert-danger">Please correct the highlighted template fields.</div>
@endif

<div class="row g-4" data-follow-up-template-form>
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">1. Template Information</h2><p class="small text-secondary mb-0">Name, purpose, and optional subject label.</p></div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="name">Template name <span class="text-danger">*</span></label>
                        <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $template->name) }}" maxlength="255" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="slug">Slug</label>
                        <input class="form-control @error('slug') is-invalid @enderror" id="slug" name="slug" value="{{ old('slug', $template->slug) }}" maxlength="255" placeholder="Auto generated if empty">
                        @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="type">Type</label>
                        <select class="form-select @error('type') is-invalid @enderror" id="type" name="type">
                            @foreach(\App\Models\FollowUpMessageTemplate::TYPES as $item)
                                <option value="{{ $item }}" @selected(old('type', $template->type ?? 'custom') === $item)>{{ \App\Models\FollowUpMessageTemplate::label($item) }}</option>
                            @endforeach
                        </select>
                        @error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="subject">Subject / internal label</label>
                        <input class="form-control @error('subject') is-invalid @enderror" id="subject" name="subject" value="{{ old('subject', $template->subject) }}" maxlength="255">
                        @error('subject')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">2. Message</h2><p class="small text-secondary mb-0">Plain text only. Use variables like <code>{client_name}</code>.</p></div>
            <div class="card-body p-4">
                <label class="form-label" for="message">Message <span class="text-danger">*</span></label>
                <textarea class="form-control font-monospace @error('message') is-invalid @enderror" id="message" name="message" rows="14" required>{{ old('message', $template->message) }}</textarea>
                @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">3. Detected Variables</h2><p class="small text-secondary mb-0">Optional. Variables are also detected from the message on save.</p></div>
            <div class="card-body p-4">
                <textarea class="form-control font-monospace @error('variables') is-invalid @enderror" id="variables" name="variables" rows="6">{{ $selectedVariables }}</textarea>
                @error('variables')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                @error('variables.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4 sticky-xl-top" style="top: 96px;">
            <div class="card-header"><h2 class="h5 mb-1">4. Status</h2><p class="small text-secondary mb-0">Control availability for lead/proposal use.</p></div>
            <div class="card-body p-4">
                <input name="status" type="hidden" value="0">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" id="status" name="status" type="checkbox" value="1" @checked(old('status', $template->status ?? true))>
                    <label class="form-check-label" for="status">Active</label>
                </div>
                <label class="form-label" for="sort_order">Sort order</label>
                <input class="form-control @error('sort_order') is-invalid @enderror" id="sort_order" name="sort_order" type="number" value="{{ old('sort_order', $template->sort_order ?? 0) }}">
                @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="card-footer bg-white d-flex gap-2 py-3">
                <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
                <a class="btn btn-light" href="{{ $template->exists ? route('admin.follow-up-templates.show', $template) : route('admin.follow-up-templates.index') }}">Cancel</a>
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Variable Helper</h2><p class="small text-secondary mb-0">Click to insert at the cursor.</p></div>
            <div class="card-body p-3">
                <div class="d-flex flex-wrap gap-2">
                    @foreach($variables as $variable => $description)
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-insert-variable="{{ '{'.$variable.'}' }}" title="{{ $description }}">{{ '{'.$variable.'}' }}</button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.querySelectorAll('[data-insert-variable]').forEach((button) => {
            button.addEventListener('click', async () => {
                const value = button.dataset.insertVariable;
                const message = document.getElementById('message');
                if (message) {
                    message.setRangeText(value, message.selectionStart, message.selectionEnd, 'end');
                    message.focus();
                }
                try {
                    await navigator.clipboard.writeText(value);
                    button.classList.replace('btn-outline-secondary', 'btn-outline-success');
                    window.setTimeout(() => button.classList.replace('btn-outline-success', 'btn-outline-secondary'), 900);
                } catch {
                    //
                }
            });
        });
    </script>
@endpush
