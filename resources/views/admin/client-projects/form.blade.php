@if ($errors->any())
    <div class="alert alert-danger"><strong>Please check the highlighted fields.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Client Link</h2>
                <p class="small text-secondary mb-0">Attach the tracker to the original lead, proposal, requirement, package, or tenant when available.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="lead_id">Lead / Enquiry</label>
                        <select class="form-select @error('lead_id') is-invalid @enderror" id="lead_id" name="lead_id">
                            <option value="">No lead attached</option>
                            @foreach($leads as $lead)
                                <option value="{{ $lead->id }}" @selected((int) old('lead_id', $project->lead_id) === $lead->id)>{{ $lead->name }}{{ $lead->company_name ? ' - '.$lead->company_name : '' }}</option>
                            @endforeach
                        </select>
                        @error('lead_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="proposal_id">Proposal / Quotation</label>
                        <select class="form-select @error('proposal_id') is-invalid @enderror" id="proposal_id" name="proposal_id">
                            <option value="">No proposal attached</option>
                            @foreach($proposals as $proposal)
                                <option value="{{ $proposal->id }}" @selected((int) old('proposal_id', $project->proposal_id) === $proposal->id)>{{ $proposal->proposal_no ?: $proposal->title }} - {{ $proposal->client_name }}</option>
                            @endforeach
                        </select>
                        @error('proposal_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_requirement_id">Client Requirement</label>
                        <select class="form-select @error('client_requirement_id') is-invalid @enderror" id="client_requirement_id" name="client_requirement_id">
                            <option value="">No requirement attached</option>
                            @foreach($requirements as $requirement)
                                <option value="{{ $requirement->id }}" @selected((int) old('client_requirement_id', $project->client_requirement_id) === $requirement->id)>{{ $requirement->requirement_no ?: 'Requirement #'.$requirement->id }} - {{ $requirement->client_name }}</option>
                            @endforeach
                        </select>
                        @error('client_requirement_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_id">Tenant / Client Demo</label>
                        <select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id">
                            <option value="">No tenant attached</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $project->tenant_id) === $tenant->id)>{{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}</option>
                            @endforeach
                        </select>
                        @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="service_package_id">Service Package</label>
                        <select class="form-select @error('service_package_id') is-invalid @enderror" id="service_package_id" name="service_package_id">
                            <option value="">No package attached</option>
                            @foreach($servicePackages as $package)
                                <option value="{{ $package->id }}" @selected((int) old('service_package_id', $project->service_package_id) === $package->id)>{{ $package->name }}{{ $package->price_label ? ' - '.$package->price_label : '' }}</option>
                            @endforeach
                        </select>
                        @error('service_package_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="package_name">Package name</label>
                        <input class="form-control @error('package_name') is-invalid @enderror" id="package_name" name="package_name" value="{{ old('package_name', $project->package_name) }}" maxlength="255">
                        @error('package_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Client and Project</h2></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_name">Client name <span class="text-danger">*</span></label>
                        <input class="form-control @error('client_name') is-invalid @enderror" id="client_name" name="client_name" value="{{ old('client_name', $project->client_name) }}" required maxlength="255">
                        @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_business_name">Business name</label>
                        <input class="form-control @error('client_business_name') is-invalid @enderror" id="client_business_name" name="client_business_name" value="{{ old('client_business_name', $project->client_business_name) }}" maxlength="255">
                        @error('client_business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_phone">Phone</label>
                        <input class="form-control @error('client_phone') is-invalid @enderror" id="client_phone" name="client_phone" value="{{ old('client_phone', $project->client_phone) }}" maxlength="30">
                        @error('client_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_email">Email</label>
                        <input class="form-control @error('client_email') is-invalid @enderror" id="client_email" name="client_email" type="email" value="{{ old('client_email', $project->client_email) }}" maxlength="255">
                        @error('client_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label" for="project_title">Project title <span class="text-danger">*</span></label>
                        <input class="form-control @error('project_title') is-invalid @enderror" id="project_title" name="project_title" value="{{ old('project_title', $project->project_title) }}" required maxlength="255">
                        @error('project_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="project_type">Project type</label>
                        <input class="form-control @error('project_type') is-invalid @enderror" id="project_type" name="project_type" value="{{ old('project_type', $project->project_type) }}" maxlength="100" list="project_type_options">
                        <datalist id="project_type_options">
                            @foreach(\App\Models\Proposal::PROJECT_TYPES as $type)<option value="{{ $type }}"></option>@endforeach
                        </datalist>
                        @error('project_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <label class="form-label" for="project_summary">Project summary</label>
                <textarea class="form-control @error('project_summary') is-invalid @enderror" id="project_summary" name="project_summary" rows="5">{{ old('project_summary', $project->project_summary) }}</textarea>
                @error('project_summary')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Delivery Links and Notes</h2></div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label" for="demo_url">Demo URL</label>
                        <input class="form-control @error('demo_url') is-invalid @enderror" id="demo_url" name="demo_url" type="url" value="{{ old('demo_url', $project->demo_url) }}" maxlength="255">
                        @error('demo_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="final_url">Final URL</label>
                        <input class="form-control @error('final_url') is-invalid @enderror" id="final_url" name="final_url" type="url" value="{{ old('final_url', $project->final_url) }}" maxlength="255">
                        @error('final_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="admin_url">Admin URL</label>
                        <input class="form-control @error('admin_url') is-invalid @enderror" id="admin_url" name="admin_url" type="url" value="{{ old('admin_url', $project->admin_url) }}" maxlength="255">
                        @error('admin_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="domain_name">Domain name</label>
                        <input class="form-control @error('domain_name') is-invalid @enderror" id="domain_name" name="domain_name" value="{{ old('domain_name', $project->domain_name) }}" maxlength="255">
                        @error('domain_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="hosting_provider">Hosting provider</label>
                        <input class="form-control @error('hosting_provider') is-invalid @enderror" id="hosting_provider" name="hosting_provider" value="{{ old('hosting_provider', $project->hosting_provider) }}" maxlength="255">
                        @error('hosting_provider')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="internal_notes">Internal notes</label>
                        <textarea class="form-control @error('internal_notes') is-invalid @enderror" id="internal_notes" name="internal_notes" rows="5">{{ old('internal_notes', $project->internal_notes) }}</textarea>
                        @error('internal_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_notes">Client-facing notes</label>
                        <textarea class="form-control @error('client_notes') is-invalid @enderror" id="client_notes" name="client_notes" rows="5">{{ old('client_notes', $project->client_notes) }}</textarea>
                        @error('client_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Tracking</h2></div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="project_no">Project number</label>
                    <input class="form-control" id="project_no" value="{{ $project->project_no ?: 'Auto generated on save' }}" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="current_stage">Current stage</label>
                    <select class="form-select @error('current_stage') is-invalid @enderror" id="current_stage" name="current_stage">
                        @foreach(\App\Models\ClientProject::STAGES as $stage)
                            <option value="{{ $stage }}" @selected(old('current_stage', $project->current_stage ?: 'lead_received') === $stage)>{{ \App\Models\ClientProject::label($stage) }}</option>
                        @endforeach
                    </select>
                    @error('current_stage')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="priority">Priority</label>
                        <select class="form-select @error('priority') is-invalid @enderror" id="priority" name="priority">
                            @foreach(\App\Models\ClientProject::PRIORITIES as $priority)
                                <option value="{{ $priority }}" @selected(old('priority', $project->priority ?: 'medium') === $priority)>{{ \App\Models\ClientProject::label($priority) }}</option>
                            @endforeach
                        </select>
                        @error('priority')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="status">Status</label>
                        <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                            @foreach(\App\Models\ClientProject::STATUSES as $status)
                                <option value="{{ $status }}" @selected(old('status', $project->status ?: 'active') === $status)>{{ \App\Models\ClientProject::label($status) }}</option>
                            @endforeach
                        </select>
                        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Payment</h2></div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="payment_status">Payment status</label>
                    <select class="form-select @error('payment_status') is-invalid @enderror" id="payment_status" name="payment_status">
                        @foreach(\App\Models\ClientProject::PAYMENT_STATUSES as $paymentStatus)
                            <option value="{{ $paymentStatus }}" @selected(old('payment_status', $project->payment_status ?: 'unpaid') === $paymentStatus)>{{ \App\Models\ClientProject::label($paymentStatus) }}</option>
                        @endforeach
                    </select>
                    @error('payment_status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="total_amount">Total</label>
                        <input class="form-control @error('total_amount') is-invalid @enderror" id="total_amount" name="total_amount" type="number" min="0" step="0.01" value="{{ old('total_amount', $project->total_amount) }}">
                        @error('total_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="advance_amount">Advance</label>
                        <input class="form-control @error('advance_amount') is-invalid @enderror" id="advance_amount" name="advance_amount" type="number" min="0" step="0.01" value="{{ old('advance_amount', $project->advance_amount) }}">
                        @error('advance_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="paid_amount">Paid</label>
                        <input class="form-control @error('paid_amount') is-invalid @enderror" id="paid_amount" name="paid_amount" type="number" min="0" step="0.01" value="{{ old('paid_amount', $project->paid_amount) }}">
                        @error('paid_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="due_amount_preview">Due</label>
                        <input class="form-control" id="due_amount_preview" value="{{ $project->due_amount === null ? 'Calculated on save' : number_format((float) $project->due_amount, 2) }}" readonly>
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Dates</h2></div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="start_date">Start</label>
                        <input class="form-control @error('start_date') is-invalid @enderror" id="start_date" name="start_date" type="date" value="{{ old('start_date', $project->start_date?->format('Y-m-d')) }}">
                        @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="expected_delivery_date">Expected delivery</label>
                        <input class="form-control @error('expected_delivery_date') is-invalid @enderror" id="expected_delivery_date" name="expected_delivery_date" type="date" value="{{ old('expected_delivery_date', $project->expected_delivery_date?->format('Y-m-d')) }}">
                        @error('expected_delivery_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="actual_delivery_date">Actual delivery</label>
                        <input class="form-control @error('actual_delivery_date') is-invalid @enderror" id="actual_delivery_date" name="actual_delivery_date" type="date" value="{{ old('actual_delivery_date', $project->actual_delivery_date?->format('Y-m-d')) }}">
                        @error('actual_delivery_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="maintenance_start_date">Maintenance start</label>
                        <input class="form-control @error('maintenance_start_date') is-invalid @enderror" id="maintenance_start_date" name="maintenance_start_date" type="date" value="{{ old('maintenance_start_date', $project->maintenance_start_date?->format('Y-m-d')) }}">
                        @error('maintenance_start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="maintenance_end_date">Maintenance end</label>
                        <input class="form-control @error('maintenance_end_date') is-invalid @enderror" id="maintenance_end_date" name="maintenance_end_date" type="date" value="{{ old('maintenance_end_date', $project->maintenance_end_date?->format('Y-m-d')) }}">
                        @error('maintenance_end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        @unless($project->exists)
            <input name="create_default_tasks" type="hidden" value="0">
            <div class="card content-card mb-4">
                <div class="card-body p-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" id="create_default_tasks" name="create_default_tasks" type="checkbox" value="1" @checked(old('create_default_tasks', true))>
                        <label class="form-check-label" for="create_default_tasks">Create default delivery checklist</label>
                    </div>
                </div>
            </div>
        @endunless

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ $project->exists ? route('admin.client-projects.show', $project) : route('admin.client-projects.index') }}">Cancel</a>
        </div>
    </div>
</div>
