@extends('layouts.admin')

@section('title', 'Service Packages')
@section('page-title', 'Packages / Pricing')

@section('content')
    @php($filtersActive = $search !== '' || $type !== '' || $status !== '' || $featured !== '')

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Service Packages</h2>
            <p class="text-secondary mb-0">Manage reusable website, CMS, software, SEO, hosting, and maintenance sales packages.</p>
        </div>
        @if(auth()->user()->hasPermission('service_packages.create'))
            <a class="btn btn-primary" href="{{ route('admin.service-packages.create') }}">
                <i class="bi bi-box-seam me-1"></i>Create Package
            </a>
        @endif
    </div>

    <form id="package-sort-form" method="POST" action="{{ route('admin.service-packages.sort') }}">
        @csrf
    </form>

    <div class="card content-card">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.service-packages.index') }}">
                <div class="col-lg-3 col-md-6"><input class="form-control" name="search" value="{{ $search }}" placeholder="Search package, slug, type"></div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="type">
                        <option value="">All types</option>
                        @foreach(\App\Models\ServicePackage::TYPES as $item)
                            <option value="{{ $item }}" @selected($type === $item)>{{ \App\Models\ServicePackage::label($item) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="status">
                        <option value="">All statuses</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select" name="featured">
                        <option value="">Featured / all</option>
                        <option value="yes" @selected($featured === 'yes')>Featured only</option>
                        <option value="no" @selected($featured === 'no')>Not featured</option>
                    </select>
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                @if($filtersActive)<div class="col-auto"><a class="btn btn-light" href="{{ route('admin.service-packages.index') }}">Clear</a></div>@endif
            </form>
        </div>

        <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Package</th>
                            <th>Type</th>
                            <th>Price</th>
                            <th>Billing</th>
                            <th>Featured</th>
                            <th>Status</th>
                            <th style="width: 8rem;">Sort</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($packages as $package)
                            <tr>
                                <td>
                                    <a class="fw-semibold" href="{{ route('admin.service-packages.show', $package) }}">{{ $package->name }}</a>
                                    <div class="small text-secondary text-truncate" style="max-width: 18rem;">{{ $package->short_description ?: $package->slug }}</div>
                                </td>
                                <td>{{ \App\Models\ServicePackage::label($package->type) }}</td>
                                <td>{{ $package->price_label ?: app(\App\Services\ServicePackageService::class)->formatPriceLabel($package) ?: 'Quote based' }}</td>
                                <td>{{ \App\Models\ServicePackage::label($package->billing_cycle) }}</td>
                                <td>@if($package->is_featured)<span class="badge text-bg-warning">Featured</span>@else<span class="text-secondary">No</span>@endif</td>
                                <td><span class="badge {{ $package->statusBadgeClass() }}">{{ $package->status ? 'Active' : 'Inactive' }}</span></td>
                                <td>
                                    <input form="package-sort-form" name="packages[{{ $loop->index }}][id]" type="hidden" value="{{ $package->id }}">
                                    <input form="package-sort-form" class="form-control form-control-sm" name="packages[{{ $loop->index }}][sort_order]" type="number" value="{{ $package->sort_order }}">
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.service-packages.show', $package) }}">View</a>
                                        @if(auth()->user()->hasPermission('service_packages.edit'))
                                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.service-packages.edit', $package) }}">Edit</a>
                                        @endif
                                        @if(auth()->user()->hasPermission('service_packages.create'))
                                            <form method="POST" action="{{ route('admin.service-packages.duplicate', $package) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Duplicate</button></form>
                                        @endif
                                        @if(auth()->user()->hasPermission('service_packages.status'))
                                            <form method="POST" action="{{ route('admin.service-packages.toggle-status', $package) }}" onsubmit="return confirm('Toggle this package status?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-info" type="submit">{{ $package->status ? 'Deactivate' : 'Activate' }}</button></form>
                                        @endif
                                        @if(auth()->user()->hasPermission('service_packages.delete'))
                                            <form method="POST" action="{{ route('admin.service-packages.destroy', $package) }}" onsubmit="return confirm('Delete this service package?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="py-5 text-center text-secondary" colspan="8">{{ $filtersActive ? 'No packages match the filters.' : 'No service packages created yet.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
        </div>
        @if($packages->count() && auth()->user()->hasPermission('service_packages.edit'))
            <div class="card-footer d-flex justify-content-end py-3">
                <button class="btn btn-outline-primary" form="package-sort-form" type="submit">Save Sort Order</button>
            </div>
        @endif

        @if($packages->hasPages())
            <div class="card-footer py-3">{{ $packages->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
