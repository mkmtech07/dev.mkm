@extends('layouts.admin')

@section('title', $package->name)
@section('page-title', 'Package Details')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.service-packages.index') }}">&larr; Service packages</a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h2 class="h4 mb-0">{{ $package->name }}</h2>
                <span class="badge {{ $package->statusBadgeClass() }}">{{ $package->status ? 'Active' : 'Inactive' }}</span>
                @if($package->is_featured)<span class="badge text-bg-warning">Featured</span>@endif
            </div>
            <p class="text-secondary mb-0 mt-1">{{ \App\Models\ServicePackage::label($package->type) }} &middot; {{ $package->price_label ?: 'Quote based' }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('service_packages.edit'))<a class="btn btn-primary" href="{{ route('admin.service-packages.edit', $package) }}">Edit</a>@endif
            @if(auth()->user()->hasPermission('service_packages.create'))<form method="POST" action="{{ route('admin.service-packages.duplicate', $package) }}">@csrf<button class="btn btn-outline-secondary" type="submit">Duplicate</button></form>@endif
            @if(auth()->user()->hasPermission('service_packages.status'))<form method="POST" action="{{ route('admin.service-packages.toggle-status', $package) }}" onsubmit="return confirm('Toggle this package status?')">@csrf @method('PATCH')<button class="btn btn-outline-info" type="submit">{{ $package->status ? 'Deactivate' : 'Activate' }}</button></form>@endif
            @if(auth()->user()->hasPermission('service_packages.delete'))<form method="POST" action="{{ route('admin.service-packages.destroy', $package) }}" onsubmit="return confirm('Delete this service package?')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete</button></form>@endif
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Package overview</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Slug</dt><dd class="col-sm-8"><code>{{ $package->slug }}</code></dd>
                        <dt class="col-sm-4">Short description</dt><dd class="col-sm-8">{{ $package->short_description ?: 'Not provided' }}</dd>
                        <dt class="col-sm-4">Description</dt><dd class="col-sm-8 mb-0"><div style="white-space: pre-wrap;">{{ $package->description ?: 'Not provided' }}</div></dd>
                    </dl>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-4"><div class="card content-card h-100"><div class="card-header"><h3 class="h6 mb-0">Features</h3></div><div class="card-body p-4">@forelse($package->features ?: [] as $feature)<div class="mb-2"><i class="bi {{ ($feature['included'] ?? true) ? 'bi-check2 text-success' : 'bi-x text-secondary' }} me-1"></i>{{ is_array($feature) ? ($feature['text'] ?? '') : $feature }}</div>@empty<div class="text-secondary">No features.</div>@endforelse</div></div></div>
                <div class="col-lg-4"><div class="card content-card h-100"><div class="card-header"><h3 class="h6 mb-0">Deliverables</h3></div><div class="card-body p-4">@forelse($package->deliverables ?: [] as $item)<div class="mb-2"><i class="bi bi-check2 text-primary me-1"></i>{{ $item }}</div>@empty<div class="text-secondary">No deliverables.</div>@endforelse</div></div></div>
                <div class="col-lg-4"><div class="card content-card h-100"><div class="card-header"><h3 class="h6 mb-0">Requirements</h3></div><div class="card-body p-4">@forelse($package->requirements ?: [] as $item)<div class="mb-2"><i class="bi bi-dot me-1"></i>{{ $item }}</div>@empty<div class="text-secondary">No requirements.</div>@endforelse</div></div></div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Pricing</h3></div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-6">Price label</dt><dd class="col-6 text-end">{{ $package->price_label ?: 'Quote based' }}</dd>
                        <dt class="col-6">Starting</dt><dd class="col-6 text-end">{{ $package->starting_price === null ? 'Not set' : $package->currency.' '.number_format((float) $package->starting_price, 2) }}</dd>
                        <dt class="col-6">Maximum</dt><dd class="col-6 text-end">{{ $package->max_price === null ? 'Not set' : $package->currency.' '.number_format((float) $package->max_price, 2) }}</dd>
                        <dt class="col-6">Billing</dt><dd class="col-6 text-end">{{ \App\Models\ServicePackage::label($package->billing_cycle) }}</dd>
                        <dt class="col-6">Timeline</dt><dd class="col-6 text-end">{{ $package->timeline ?: 'Not set' }}</dd>
                        <dt class="col-6">Support</dt><dd class="col-6 text-end mb-0">{{ $package->support_period ?: 'Not set' }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">CTA and audit</h3></div>
                <div class="card-body p-4">
                    <dl class="mb-0">
                        <dt class="small text-secondary fw-normal">Button</dt><dd class="mb-3">{{ $package->button_text ?: 'No button' }}@if($package->button_url)<div><code>{{ $package->button_url }}</code></div>@endif</dd>
                        <dt class="small text-secondary fw-normal">Created by</dt><dd class="mb-3">{{ $package->creator?->name ?: 'System' }}</dd>
                        <dt class="small text-secondary fw-normal">Updated by</dt><dd class="mb-0">{{ $package->updater?->name ?: 'System' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
