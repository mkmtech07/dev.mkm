@php
    $publicUrl = $requirement->exists ? $requirement->publicUrl() : null;
@endphp

@if ($errors->any())
    <div class="alert alert-danger"><strong>Please check the highlighted fields.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card content-card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-1">Client Link</h2>
                <p class="small text-secondary mb-0">Attach the requirement form to a lead, proposal, package, or tenant when available.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="lead_id">Lead / Enquiry</label>
                        <select class="form-select @error('lead_id') is-invalid @enderror" id="lead_id" name="lead_id">
                            <option value="">No lead attached</option>
                            @foreach($leads as $lead)
                                <option value="{{ $lead->id }}" @selected((int) old('lead_id', $requirement->lead_id) === $lead->id)>{{ $lead->name }}{{ $lead->company_name ? ' - '.$lead->company_name : '' }}</option>
                            @endforeach
                        </select>
                        @error('lead_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="proposal_id">Proposal / Quotation</label>
                        <select class="form-select @error('proposal_id') is-invalid @enderror" id="proposal_id" name="proposal_id">
                            <option value="">No proposal attached</option>
                            @foreach($proposals as $proposal)
                                <option value="{{ $proposal->id }}" @selected((int) old('proposal_id', $requirement->proposal_id) === $proposal->id)>{{ $proposal->proposal_no ?: $proposal->title }} - {{ $proposal->client_name }}</option>
                            @endforeach
                        </select>
                        @error('proposal_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="service_package_id">Service Package</label>
                        <select class="form-select @error('service_package_id') is-invalid @enderror" id="service_package_id" name="service_package_id">
                            <option value="">No package attached</option>
                            @foreach($servicePackages as $package)
                                <option value="{{ $package->id }}" @selected((int) old('service_package_id', $requirement->service_package_id) === $package->id)>{{ $package->name }}{{ $package->price_label ? ' - '.$package->price_label : '' }}</option>
                            @endforeach
                        </select>
                        @error('service_package_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_id">Tenant / Client Demo</label>
                        <select class="form-select @error('tenant_id') is-invalid @enderror" id="tenant_id" name="tenant_id">
                            <option value="">No tenant attached</option>
                            @foreach($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((int) old('tenant_id', $requirement->tenant_id) === $tenant->id)>{{ $tenant->name }}{{ $tenant->client_email ? ' - '.$tenant->client_email : '' }}</option>
                            @endforeach
                        </select>
                        @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_name">Client name <span class="text-danger">*</span></label>
                        <input class="form-control @error('client_name') is-invalid @enderror" id="client_name" name="client_name" value="{{ old('client_name', $requirement->client_name) }}" required maxlength="255">
                        @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="client_business_name">Business name</label>
                        <input class="form-control @error('client_business_name') is-invalid @enderror" id="client_business_name" name="client_business_name" value="{{ old('client_business_name', $requirement->client_business_name) }}" maxlength="255">
                        @error('client_business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label" for="client_phone">Phone</label>
                        <input class="form-control @error('client_phone') is-invalid @enderror" id="client_phone" name="client_phone" value="{{ old('client_phone', $requirement->client_phone) }}" maxlength="30">
                        @error('client_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="client_email">Email</label>
                        <input class="form-control @error('client_email') is-invalid @enderror" id="client_email" name="client_email" type="email" value="{{ old('client_email', $requirement->client_email) }}" maxlength="255">
                        @error('client_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="business_type">Business type</label>
                        <input class="form-control @error('business_type') is-invalid @enderror" id="business_type" name="business_type" value="{{ old('business_type', $requirement->business_type) }}" maxlength="100">
                        @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="project_type">Project type</label>
                        <select class="form-select @error('project_type') is-invalid @enderror" id="project_type" name="project_type">
                            <option value="">Select project type</option>
                            @foreach(\App\Models\ClientRequirement::PROJECT_TYPES as $type)
                                <option value="{{ $type }}" @selected(old('project_type', $requirement->project_type) === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                        @error('project_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="expected_timeline">Expected timeline</label>
                        <input class="form-control @error('expected_timeline') is-invalid @enderror" id="expected_timeline" name="expected_timeline" value="{{ old('expected_timeline', $requirement->expected_timeline) }}" maxlength="100" placeholder="Example: 15 days">
                        @error('expected_timeline')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="project_budget">Budget</label>
                        <input class="form-control @error('project_budget') is-invalid @enderror" id="project_budget" name="project_budget" value="{{ old('project_budget', $requirement->project_budget) }}" maxlength="100">
                        @error('project_budget')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card content-card">
            <div class="card-header"><h2 class="h5 mb-1">Notes</h2></div>
            <div class="card-body p-4">
                <label class="form-label" for="internal_notes">Internal notes</label>
                <textarea class="form-control @error('internal_notes') is-invalid @enderror" id="internal_notes" name="internal_notes" rows="5">{{ old('internal_notes', $requirement->internal_notes) }}</textarea>
                @error('internal_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Public Form</h2></div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label class="form-label" for="requirement_no">Requirement number</label>
                    <input class="form-control" id="requirement_no" value="{{ $requirement->requirement_no ?: 'Auto generated on save' }}" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="public_token">Public token</label>
                    <input class="form-control @error('public_token') is-invalid @enderror" id="public_token" name="public_token" value="{{ old('public_token', $requirement->public_token) }}" readonly>
                    @error('public_token')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">A secure random token is used in the public URL.</div>
                </div>
                <input name="is_public_enabled" type="hidden" value="0">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" id="is_public_enabled" name="is_public_enabled" type="checkbox" value="1" @checked(old('is_public_enabled', $requirement->is_public_enabled ?? true))>
                    <label class="form-check-label" for="is_public_enabled">Enable public form link</label>
                </div>

                @if($publicUrl)
                    <label class="form-label" for="public_link">Public link</label>
                    <div class="input-group">
                        <input class="form-control" id="public_link" value="{{ $publicUrl }}" readonly>
                        <button class="btn btn-outline-primary" type="button" data-copy-link data-copy-value="{{ $publicUrl }}">Copy</button>
                    </div>
                @else
                    <div class="alert alert-info mb-0">Save this requirement to generate the public link.</div>
                @endif
            </div>
        </div>

        <div class="card content-card mb-4">
            <div class="card-header"><h2 class="h5 mb-1">Status</h2></div>
            <div class="card-body p-4">
                <label class="form-label" for="status">Requirement status</label>
                <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                    @foreach(\App\Models\ClientRequirement::STATUSES as $status)
                        <option value="{{ $status }}" @selected(old('status', $requirement->status ?: 'draft') === $status)>{{ \App\Models\ClientRequirement::label($status) }}</option>
                    @endforeach
                </select>
                @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary flex-grow-1" type="submit">{{ $submitLabel }}</button>
            <a class="btn btn-light" href="{{ $requirement->exists ? route('admin.client-requirements.show', $requirement) : route('admin.client-requirements.index') }}">Cancel</a>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.querySelectorAll('[data-copy-link]').forEach((button) => {
            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(button.dataset.copyValue || '');
                    button.textContent = 'Copied';
                    setTimeout(() => { button.textContent = 'Copy'; }, 1600);
                } catch {
                    const input = document.getElementById('public_link');
                    input?.focus();
                    input?.select();
                }
            });
        });
    </script>
@endpush
