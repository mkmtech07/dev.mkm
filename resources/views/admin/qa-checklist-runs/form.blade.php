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
                <h2 class="h5 mb-1">QA Run Details</h2>
                <p class="text-secondary small mb-0">Attach the final checklist to a project, demo tenant, or manual delivery.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="qa_checklist_template_id">Checklist template</label>
                        <select class="form-select @error('qa_checklist_template_id') is-invalid @enderror" id="qa_checklist_template_id" name="qa_checklist_template_id">
                            <option value="">Use default checklist items</option>
                            @foreach($templates as $template)
                                <option value="{{ $template->id }}" @selected((int) old('qa_checklist_template_id', $run->qa_checklist_template_id) === $template->id)>
                                    {{ $template->name }}{{ $template->project_type ? ' - '.\App\Models\QaChecklistTemplate::label($template->project_type) : '' }}
                                </option>
                            @endforeach
                        </select>
                        @if($isEdit)
                            <div class="form-text">Changing this reference will not rewrite already copied run items.</div>
                        @endif
                        @error('qa_checklist_template_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="title">Title <span class="text-danger">*</span></label>
                        <input class="form-control @error('title') is-invalid @enderror" id="title" name="title" value="{{ old('title', $run->title) }}" maxlength="255" required>
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_project_id">Client project</label>
                        <select class="form-select @error('client_project_id') is-invalid @enderror" id="client_project_id" name="client_project_id">
                            <option value="">No project attached</option>
                            @foreach($clientProjects as $project)
                                <option value="{{ $project->id }}" @selected((int) old('client_project_id', $run->client_project_id) === $project->id)>
                                    {{ $project->project_no ?: 'Project #'.$project->id }} - {{ $project->project_title ?: $project->client_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('client_project_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_id">Tenant / client demo</label>
                        <select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id">
                            <option value="">No tenant attached</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $run->tenant_id) === $tenant->id)>
                                    {{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="project_name">Project name</label>
                        <input class="form-control @error('project_name') is-invalid @enderror" id="project_name" name="project_name" value="{{ old('project_name', $run->project_name) }}" maxlength="255">
                        @error('project_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_name">Client name</label>
                        <input class="form-control @error('client_name') is-invalid @enderror" id="client_name" name="client_name" value="{{ old('client_name', $run->client_name) }}" maxlength="255">
                        @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="business_name">Business name</label>
                        <input class="form-control @error('business_name') is-invalid @enderror" id="business_name" name="business_name" value="{{ old('business_name', $run->business_name) }}" maxlength="255">
                        @error('business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="status">Status</label>
                        <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                            @foreach(\App\Models\QaChecklistRun::STATUSES as $item)
                                <option value="{{ $item }}" @selected(old('status', $run->status ?: 'draft') === $item)>{{ \App\Models\QaChecklistRun::label($item) }}</option>
                            @endforeach
                        </select>
                        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="website_url">Website URL</label>
                        <input class="form-control @error('website_url') is-invalid @enderror" id="website_url" name="website_url" type="url" value="{{ old('website_url', $run->website_url) }}" maxlength="255">
                        @error('website_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="admin_url">Admin URL</label>
                        <input class="form-control @error('admin_url') is-invalid @enderror" id="admin_url" name="admin_url" type="url" value="{{ old('admin_url', $run->admin_url) }}" maxlength="255">
                        @error('admin_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Final Notes</h2>
            </div>
            <div class="card-body p-4">
                <textarea class="form-control @error('final_notes') is-invalid @enderror" id="final_notes" name="final_notes" rows="10">{{ old('final_notes', $run->final_notes) }}</textarea>
                @error('final_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ $run->exists ? route('admin.qa-checklist-runs.show', $run) : route('admin.qa-checklist-runs.index') }}">Cancel</a>
        </div>
    </div>
</div>
