@php
    $formItems = old('items', $items ?? []);
    if ($formItems === []) {
        $formItems = [['category' => '', 'title' => '', 'description' => '', 'priority' => 'medium', 'is_required' => true, 'sort_order' => 0]];
    }
    $priorities = \App\Models\QaChecklistTemplateItem::PRIORITIES;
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
    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Template Info</h2>
                <p class="text-secondary small mb-0">Reusable checklist details and visibility.</p>
            </div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="name">Name <span class="text-danger">*</span></label>
                    <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $template->name) }}" maxlength="255" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="slug">Slug</label>
                    <input class="form-control @error('slug') is-invalid @enderror" id="slug" name="slug" value="{{ old('slug', $template->slug) }}" maxlength="255" placeholder="generated-from-name">
                    <div class="form-text">Leave blank to generate it from the name.</div>
                    @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="project_type">Project type</label>
                    <input class="form-control @error('project_type') is-invalid @enderror" id="project_type" name="project_type" value="{{ old('project_type', $template->project_type) }}" maxlength="100" list="qa-project-type-options" placeholder="business_website">
                    <datalist id="qa-project-type-options">
                        @foreach($projectTypes as $type)
                            <option value="{{ $type }}"></option>
                        @endforeach
                    </datalist>
                    @error('project_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="5">{{ old('description', $template->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-4">
                    <label class="form-label" for="sort_order">Sort order</label>
                    <input class="form-control @error('sort_order') is-invalid @enderror" id="sort_order" name="sort_order" type="number" value="{{ old('sort_order', $template->sort_order ?? 0) }}">
                    @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <input name="status" type="hidden" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" id="status" name="status" type="checkbox" value="1" @checked(old('status', $template->status ?? true))>
                    <label class="form-check-label" for="status">Active</label>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ route('admin.qa-checklist-templates.index') }}">Cancel</a>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="card content-card">
            <div class="card-header d-flex flex-column flex-md-row justify-content-between gap-2">
                <div>
                    <h2 class="h5 mb-1">Checklist Items</h2>
                    <p class="text-secondary small mb-0">Add one reusable item for every final delivery check.</p>
                </div>
                <button class="btn btn-outline-primary align-self-start" id="add-template-item" type="button">Add Item</button>
            </div>
            <div class="card-body p-4">
                <div id="template-items" class="vstack gap-3">
                    @foreach($formItems as $index => $item)
                        <div class="border rounded p-3 qa-template-item">
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <h3 class="h6 mb-0">Item <span data-item-number>{{ $loop->iteration }}</span></h3>
                                <button class="btn btn-sm btn-link text-danger p-0" type="button" data-remove-item>Remove</button>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small">Category</label>
                                    <input class="form-control" name="items[{{ $index }}][category]" value="{{ $item['category'] ?? '' }}" maxlength="100">
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label small">Title <span class="text-danger">*</span></label>
                                    <input class="form-control @error('items.'.$index.'.title') is-invalid @enderror" name="items[{{ $index }}][title]" value="{{ $item['title'] ?? '' }}" maxlength="255" required>
                                    @error('items.'.$index.'.title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-12">
                                    <label class="form-label small">Description</label>
                                    <textarea class="form-control" name="items[{{ $index }}][description]" rows="2">{{ $item['description'] ?? '' }}</textarea>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Priority</label>
                                    <select class="form-select" name="items[{{ $index }}][priority]">
                                        @foreach($priorities as $priority)
                                            <option value="{{ $priority }}" @selected(($item['priority'] ?? 'medium') === $priority)>{{ \App\Models\QaChecklistTemplateItem::label($priority) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Sort order</label>
                                    <input class="form-control" name="items[{{ $index }}][sort_order]" type="number" value="{{ $item['sort_order'] ?? $index }}">
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <input name="items[{{ $index }}][is_required]" type="hidden" value="0">
                                    <div class="form-check form-switch mb-2">
                                        <input class="form-check-input" id="item_required_{{ $index }}" name="items[{{ $index }}][is_required]" type="checkbox" value="1" @checked((bool) ($item['is_required'] ?? true))>
                                        <label class="form-check-label" for="item_required_{{ $index }}">Required</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        const qaTemplateItems = document.getElementById('template-items');
        const addTemplateItemButton = document.getElementById('add-template-item');
        const priorities = @json($priorities);
        let nextTemplateItemIndex = {{ count($formItems) }};

        const slugify = (value) => value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        const nameField = document.getElementById('name');
        const slugField = document.getElementById('slug');
        let slugEdited = Boolean(slugField?.value.trim());

        slugField?.addEventListener('input', () => {
            slugEdited = slugField.value.trim() !== '';
        });

        nameField?.addEventListener('input', () => {
            if (slugField && ! slugEdited) {
                slugField.value = slugify(nameField.value);
            }
        });

        const priorityOptions = (selected = 'medium') => priorities
            .map((priority) => `<option value="${priority}" ${priority === selected ? 'selected' : ''}>${priority.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())}</option>`)
            .join('');

        const refreshItemNumbers = () => {
            qaTemplateItems.querySelectorAll('[data-item-number]').forEach((element, index) => {
                element.textContent = String(index + 1);
            });
        };

        addTemplateItemButton?.addEventListener('click', () => {
            const index = nextTemplateItemIndex++;
            const wrapper = document.createElement('div');
            wrapper.className = 'border rounded p-3 qa-template-item';
            wrapper.innerHTML = `
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                    <h3 class="h6 mb-0">Item <span data-item-number></span></h3>
                    <button class="btn btn-sm btn-link text-danger p-0" type="button" data-remove-item>Remove</button>
                </div>
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label small">Category</label><input class="form-control" name="items[${index}][category]" maxlength="100"></div>
                    <div class="col-md-8"><label class="form-label small">Title <span class="text-danger">*</span></label><input class="form-control" name="items[${index}][title]" maxlength="255" required></div>
                    <div class="col-12"><label class="form-label small">Description</label><textarea class="form-control" name="items[${index}][description]" rows="2"></textarea></div>
                    <div class="col-md-4"><label class="form-label small">Priority</label><select class="form-select" name="items[${index}][priority]">${priorityOptions()}</select></div>
                    <div class="col-md-4"><label class="form-label small">Sort order</label><input class="form-control" name="items[${index}][sort_order]" type="number" value="${index}"></div>
                    <div class="col-md-4 d-flex align-items-end">
                        <input name="items[${index}][is_required]" type="hidden" value="0">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" id="item_required_${index}" name="items[${index}][is_required]" type="checkbox" value="1" checked>
                            <label class="form-check-label" for="item_required_${index}">Required</label>
                        </div>
                    </div>
                </div>
            `;
            qaTemplateItems.appendChild(wrapper);
            refreshItemNumbers();
        });

        qaTemplateItems?.addEventListener('click', (event) => {
            const button = event.target.closest('[data-remove-item]');
            if (! button) {
                return;
            }

            if (qaTemplateItems.querySelectorAll('.qa-template-item').length <= 1) {
                return;
            }

            button.closest('.qa-template-item')?.remove();
            refreshItemNumbers();
        });

        refreshItemNumbers();
    </script>
@endpush
