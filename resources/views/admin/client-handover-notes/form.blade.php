@php
    $featureRows = old('delivered_features', $note->delivered_features ?: []);
    if ($featureRows === []) {
        $featureRows = [['name' => '', 'note' => '']];
    }
    $pageRows = old('delivered_pages', $note->delivered_pages ?: []);
    if ($pageRows === []) {
        $pageRows = [''];
    }
    $pendingRows = old('pending_items', $note->pending_items ?: []);
    if ($pendingRows === []) {
        $pendingRows = [''];
    }
    $responsibilityRows = old('client_responsibilities', $note->client_responsibilities ?: []);
    if ($responsibilityRows === []) {
        $responsibilityRows = [''];
    }
@endphp

@if ($errors->any())
    <div class="alert alert-danger">Please correct the highlighted handover note fields.</div>
@endif

<div class="row g-4" data-handover-form data-create-url="{{ route('admin.client-handover-notes.create') }}" data-existing="{{ $note->exists ? '1' : '0' }}">
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Client Details</h2></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_project_id">Project Delivery Tracker</label>
                        <select class="form-select @error('client_project_id') is-invalid @enderror" id="client_project_id" name="client_project_id" data-prefill-key="client_project_id">
                            <option value="">No project attached</option>
                            @foreach($projects as $project)
                                <option value="{{ $project->id }}" @selected((int) old('client_project_id', $note->client_project_id) === $project->id)>{{ $project->project_no ?: $project->project_title }} - {{ $project->client_name }}</option>
                            @endforeach
                        </select>
                        @error('client_project_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="proposal_id">Proposal / Quotation</label>
                        <select class="form-select @error('proposal_id') is-invalid @enderror" id="proposal_id" name="proposal_id" data-prefill-key="proposal_id">
                            <option value="">No proposal attached</option>
                            @foreach($proposals as $proposal)
                                <option value="{{ $proposal->id }}" @selected((int) old('proposal_id', $note->proposal_id) === $proposal->id)>{{ $proposal->proposal_no ?: $proposal->title }} - {{ $proposal->client_name }}</option>
                            @endforeach
                        </select>
                        @error('proposal_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_requirement_id">Client Requirement</label>
                        <select class="form-select @error('client_requirement_id') is-invalid @enderror" id="client_requirement_id" name="client_requirement_id" data-prefill-key="client_requirement_id">
                            <option value="">No requirement attached</option>
                            @foreach($requirements as $requirement)
                                <option value="{{ $requirement->id }}" @selected((int) old('client_requirement_id', $note->client_requirement_id) === $requirement->id)>{{ $requirement->requirement_no ?: $requirement->client_name }} - {{ $requirement->client_business_name ?: $requirement->client_name }}</option>
                            @endforeach
                        </select>
                        @error('client_requirement_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="service_package_id">Service Package</label>
                        <select class="form-select @error('service_package_id') is-invalid @enderror" id="service_package_id" name="service_package_id" data-prefill-key="service_package_id">
                            <option value="">No package attached</option>
                            @foreach($servicePackages as $package)
                                <option value="{{ $package->id }}" @selected((int) old('service_package_id', $note->service_package_id) === $package->id)>{{ $package->name }}{{ $package->price_label ? ' - '.$package->price_label : '' }}</option>
                            @endforeach
                        </select>
                        @error('service_package_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_id">Tenant / Client Demo</label>
                        <select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id">
                            <option value="">No tenant attached</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $note->tenant_id) === $tenant->id)>{{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}</option>
                            @endforeach
                        </select>
                        @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_name">Client name <span class="text-danger">*</span></label>
                        <input class="form-control @error('client_name') is-invalid @enderror" id="client_name" name="client_name" value="{{ old('client_name', $note->client_name) }}" required maxlength="255">
                        @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_business_name">Business name</label>
                        <input class="form-control @error('client_business_name') is-invalid @enderror" id="client_business_name" name="client_business_name" value="{{ old('client_business_name', $note->client_business_name) }}" maxlength="255">
                        @error('client_business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_phone">Phone</label>
                        <input class="form-control @error('client_phone') is-invalid @enderror" id="client_phone" name="client_phone" value="{{ old('client_phone', $note->client_phone) }}" maxlength="30">
                        @error('client_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_email">Email</label>
                        <input class="form-control @error('client_email') is-invalid @enderror" id="client_email" name="client_email" type="email" value="{{ old('client_email', $note->client_email) }}" maxlength="255">
                        @error('client_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Project Details</h2></div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="project_title">Project title <span class="text-danger">*</span></label>
                        <input class="form-control @error('project_title') is-invalid @enderror" id="project_title" name="project_title" value="{{ old('project_title', $note->project_title) }}" required maxlength="255">
                        @error('project_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="handover_no">Handover number</label>
                        <input class="form-control" id="handover_no" value="{{ $note->handover_no ?: 'Auto generated on save' }}" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="project_type">Project type</label>
                        <input class="form-control @error('project_type') is-invalid @enderror" id="project_type" name="project_type" value="{{ old('project_type', $note->project_type) }}" maxlength="100">
                        @error('project_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @foreach([
                        'website_url' => 'Website URL',
                        'demo_url' => 'Demo URL',
                        'final_url' => 'Final URL',
                        'admin_url' => 'Admin URL',
                    ] as $field => $label)
                        <div class="col-md-4">
                            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                            <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" type="url" value="{{ old($field, $note->{$field}) }}" maxlength="255">
                            @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                    <div class="col-md-6">
                        <label class="form-label" for="domain_name">Domain name</label>
                        <input class="form-control @error('domain_name') is-invalid @enderror" id="domain_name" name="domain_name" value="{{ old('domain_name', $note->domain_name) }}" maxlength="255">
                        @error('domain_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="hosting_provider">Hosting provider</label>
                        <input class="form-control @error('hosting_provider') is-invalid @enderror" id="hosting_provider" name="hosting_provider" value="{{ old('hosting_provider', $note->hosting_provider) }}" maxlength="255">
                        @error('hosting_provider')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Admin Access Info</h2></div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="admin_username">Admin username</label>
                        <input class="form-control @error('admin_username') is-invalid @enderror" id="admin_username" name="admin_username" value="{{ old('admin_username', $note->admin_username) }}" maxlength="255">
                        @error('admin_username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="admin_email">Admin email</label>
                        <input class="form-control @error('admin_email') is-invalid @enderror" id="admin_email" name="admin_email" type="email" value="{{ old('admin_email', $note->admin_email) }}" maxlength="255">
                        @error('admin_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="password_note">Password note</label>
                        <textarea class="form-control @error('password_note') is-invalid @enderror" id="password_note" name="password_note" rows="3">{{ old('password_note', $note->password_note) }}</textarea>
                        @error('password_note')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <input name="password_sent_separately" type="hidden" value="0">
                        <div class="form-check">
                            <input class="form-check-input" id="password_sent_separately" name="password_sent_separately" type="checkbox" value="1" @checked(old('password_sent_separately', $note->password_sent_separately ?? true))>
                            <label class="form-check-label" for="password_sent_separately">Password sent separately</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center gap-3">
                <h2 class="h5 mb-0">Delivered Features</h2>
                <button class="btn btn-sm btn-outline-primary" type="button" data-add-row="features">Add feature</button>
            </div>
            <div class="card-body p-4" data-repeatable="features">
                @foreach($featureRows as $index => $feature)
                    <div class="border rounded p-3 mb-3" data-row>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label">Feature name</label>
                                <input class="form-control" name="delivered_features[{{ $index }}][name]" value="{{ data_get($feature, 'name') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Short note</label>
                                <input class="form-control" name="delivered_features[{{ $index }}][note]" value="{{ data_get($feature, 'note') }}">
                            </div>
                            <div class="col-md-1">
                                <button class="btn btn-outline-danger w-100" type="button" data-remove-row>&times;</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center gap-3">
                <h2 class="h5 mb-0">Delivered Pages</h2>
                <button class="btn btn-sm btn-outline-primary" type="button" data-add-row="pages">Add page</button>
            </div>
            <div class="card-body p-4" data-repeatable="pages">
                @foreach($pageRows as $index => $page)
                    <div class="input-group mb-2" data-row>
                        <input class="form-control" name="delivered_pages[{{ $index }}]" value="{{ $page }}" placeholder="Page name">
                        <button class="btn btn-outline-danger" type="button" data-remove-row>&times;</button>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Instructions</h2></div>
            <div class="card-body p-4">
                <div class="row g-3">
                    @foreach([
                        'login_instructions' => ['Login instructions', 5],
                        'content_update_instructions' => ['Content update instructions', 5],
                        'backup_instructions' => ['Backup instructions', 4],
                        'maintenance_terms' => ['Maintenance instructions / terms', 5],
                    ] as $field => [$label, $rows])
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                            <textarea class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}">{{ old($field, $note->{$field}) }}</textarea>
                            @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Payment / Pending Items</h2></div>
            <div class="card-body p-4">
                <label class="form-label" for="payment_summary">Payment summary</label>
                <textarea class="form-control @error('payment_summary') is-invalid @enderror mb-4" id="payment_summary" name="payment_summary" rows="4">{{ old('payment_summary', $note->payment_summary) }}</textarea>
                @error('payment_summary')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label mb-0">Pending items</label>
                    <button class="btn btn-sm btn-outline-primary" type="button" data-add-row="pending">Add pending item</button>
                </div>
                <div data-repeatable="pending">
                    @foreach($pendingRows as $index => $item)
                        <div class="input-group mb-2" data-row>
                            <input class="form-control" name="pending_items[{{ $index }}]" value="{{ $item }}" placeholder="Pending item">
                            <button class="btn btn-outline-danger" type="button" data-remove-row>&times;</button>
                        </div>
                    @endforeach
                </div>

                <label class="form-label mt-4" for="final_notes">Final notes</label>
                <textarea class="form-control @error('final_notes') is-invalid @enderror" id="final_notes" name="final_notes" rows="4">{{ old('final_notes', $note->final_notes) }}</textarea>
                @error('final_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4 sticky-xl-top" style="top: 96px;">
            <div class="card-header"><h2 class="h5 mb-1">Status & Sharing</h2></div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                        @foreach(\App\Models\ClientHandoverNote::STATUSES as $item)
                            <option value="{{ $item }}" @selected(old('status', $note->status ?: 'draft') === $item)>{{ \App\Models\ClientHandoverNote::label($item) }}</option>
                        @endforeach
                    </select>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <input name="is_public_enabled" type="hidden" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" id="is_public_enabled" name="is_public_enabled" type="checkbox" value="1" @checked(old('is_public_enabled', $note->is_public_enabled))>
                    <label class="form-check-label" for="is_public_enabled">Enable secure public link</label>
                </div>
            </div>
            <div class="card-footer bg-white d-flex gap-2 py-3">
                <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
                <a class="btn btn-light" href="{{ $note->exists ? route('admin.client-handover-notes.show', $note) : route('admin.client-handover-notes.index') }}">Cancel</a>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Support / Maintenance</h2></div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="support_period">Support period</label>
                    <input class="form-control @error('support_period') is-invalid @enderror" id="support_period" name="support_period" value="{{ old('support_period', $note->support_period) }}" maxlength="100">
                    @error('support_period')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="support_start_date">Start date</label>
                        <input class="form-control @error('support_start_date') is-invalid @enderror" id="support_start_date" name="support_start_date" type="date" value="{{ old('support_start_date', $note->support_start_date?->format('Y-m-d')) }}">
                        @error('support_start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="support_end_date">End date</label>
                        <input class="form-control @error('support_end_date') is-invalid @enderror" id="support_end_date" name="support_end_date" type="date" value="{{ old('support_end_date', $note->support_end_date?->format('Y-m-d')) }}">
                        @error('support_end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <label class="form-label" for="maintenance_plan">Maintenance plan</label>
                <input class="form-control @error('maintenance_plan') is-invalid @enderror" id="maintenance_plan" name="maintenance_plan" value="{{ old('maintenance_plan', $note->maintenance_plan) }}" maxlength="255">
                @error('maintenance_plan')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center gap-3">
                <h2 class="h5 mb-0">Client Responsibilities</h2>
                <button class="btn btn-sm btn-outline-primary" type="button" data-add-row="responsibilities">Add</button>
            </div>
            <div class="card-body p-4" data-repeatable="responsibilities">
                @foreach($responsibilityRows as $index => $item)
                    <div class="input-group mb-2" data-row>
                        <input class="form-control" name="client_responsibilities[{{ $index }}]" value="{{ $item }}" placeholder="Client responsibility">
                        <button class="btn btn-outline-danger" type="button" data-remove-row>&times;</button>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Security Notes</h2></div>
            <div class="card-body p-4">
                <textarea class="form-control @error('security_notes') is-invalid @enderror" id="security_notes" name="security_notes" rows="8">{{ old('security_notes', $note->security_notes) }}</textarea>
                @error('security_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('[data-handover-form]');
            if (!form) return;

            if (form.dataset.existing !== '1') {
                form.querySelectorAll('[data-prefill-key]').forEach((select) => {
                    select.addEventListener('change', () => {
                        if (!select.value) return;
                        const url = new URL(form.dataset.createUrl, window.location.origin);
                        url.searchParams.set(select.dataset.prefillKey, select.value);
                        window.location.href = url.toString();
                    });
                });
            }

            const renumber = (container, prefix) => {
                container.querySelectorAll('[data-row]').forEach((row, index) => {
                    row.querySelectorAll('[name]').forEach((field) => {
                        field.name = field.name.replace(new RegExp(`${prefix}\\[\\d+\\]`), `${prefix}[${index}]`);
                    });
                });
            };

            const templates = {
                features: (index) => `
                    <div class="border rounded p-3 mb-3" data-row>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5"><label class="form-label">Feature name</label><input class="form-control" name="delivered_features[${index}][name]"></div>
                            <div class="col-md-6"><label class="form-label">Short note</label><input class="form-control" name="delivered_features[${index}][note]"></div>
                            <div class="col-md-1"><button class="btn btn-outline-danger w-100" type="button" data-remove-row>&times;</button></div>
                        </div>
                    </div>`,
                pages: (index) => `<div class="input-group mb-2" data-row><input class="form-control" name="delivered_pages[${index}]" placeholder="Page name"><button class="btn btn-outline-danger" type="button" data-remove-row>&times;</button></div>`,
                pending: (index) => `<div class="input-group mb-2" data-row><input class="form-control" name="pending_items[${index}]" placeholder="Pending item"><button class="btn btn-outline-danger" type="button" data-remove-row>&times;</button></div>`,
                responsibilities: (index) => `<div class="input-group mb-2" data-row><input class="form-control" name="client_responsibilities[${index}]" placeholder="Client responsibility"><button class="btn btn-outline-danger" type="button" data-remove-row>&times;</button></div>`,
            };
            const prefixes = {
                features: 'delivered_features',
                pages: 'delivered_pages',
                pending: 'pending_items',
                responsibilities: 'client_responsibilities',
            };

            form.querySelectorAll('[data-add-row]').forEach((button) => {
                button.addEventListener('click', () => {
                    const key = button.dataset.addRow;
                    const container = form.querySelector(`[data-repeatable="${key}"]`);
                    const index = container.querySelectorAll('[data-row]').length;
                    container.insertAdjacentHTML('beforeend', templates[key](index));
                });
            });

            form.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-row]');
                if (!button) return;
                const container = button.closest('[data-repeatable]');
                const rows = container.querySelectorAll('[data-row]');
                if (rows.length === 1) {
                    rows[0].querySelectorAll('input').forEach((input) => input.value = '');
                    return;
                }
                button.closest('[data-row]').remove();
                const key = container.dataset.repeatable;
                renumber(container, prefixes[key]);
            });
        });
    </script>
@endpush
