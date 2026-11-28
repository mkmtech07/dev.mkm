@extends('layouts.admin')

@section('title', 'Customers')
@section('page-title', 'Customers')

@section('content')
    @php
        $index = route('admin.business.customers.index', $tenant);
        $hasFilters = isset($filters['search']) || isset($filters['type']) || isset($filters['status']);
    @endphp
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="h5 mb-0">{{ $tenant->name }}</h2>
        @can('create', [\App\Models\TenantCustomer::class, $context])
            <a class="btn btn-primary" href="{{ route('admin.business.customers.create', $tenant) }}">Create customer</a>
        @endcan
    </div>

    <div class="card content-card">
        <div class="card-body border-bottom">
            <form class="row g-3 align-items-end" method="GET" action="{{ $index }}">
                <div class="col-md-5">
                    <label class="form-label" for="search">{{ $fullDetails ? 'Search by name, code, phone, email or GSTIN' : 'Search by name, code, phone or email' }}</label>
                    <input class="form-control @error('search') is-invalid @enderror" id="search" name="search" type="search" maxlength="120" value="{{ $filters['search'] ?? '' }}">
                    @error('search') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-4 col-md-2">
                    <label class="form-label" for="type">Customer type</label>
                    <select class="form-select @error('type') is-invalid @enderror" id="type" name="type">
                        <option value="">All types</option>
                        @foreach(\App\Enums\CustomerType::cases() as $type)
                            <option value="{{ $type->value }}" @selected(($filters['type'] ?? null) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-4 col-md-2">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select @error('status') is-invalid @enderror" id="status" name="status">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\TenantCustomer::STATUSES as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                    @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-auto d-flex gap-2">
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                    @if($hasFilters)
                        <a class="btn btn-light" href="{{ $index }}">Clear</a>
                    @endif
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Customer</th>
                        <th scope="col">Code</th>
                        <th scope="col">Type</th>
                        <th scope="col">Contact</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($customers as $customer)
                        <tr>
                            <td>
                                <a class="fw-semibold" href="{{ route('admin.business.customers.show', [$tenant, $customer]) }}">{{ $customer->name }}</a>
                                @if($customer->company_name)<div class="small text-secondary">{{ $customer->company_name }}</div>@endif
                            </td>
                            <td class="text-nowrap">{{ $customer->code }}</td>
                            <td>{{ $customer->type->label() }}</td>
                            <td>
                                @if($customer->mobile)<div>{{ $customer->mobile }}</div>@endif
                                @if($customer->email)<div class="small text-secondary">{{ $customer->email }}</div>@endif
                                @if(!$customer->mobile && !$customer->email)<span class="text-secondary">—</span>@endif
                            </td>
                            <td><span class="badge {{ $customer->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($customer->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-4 text-center text-secondary">{{ $hasFilters ? 'No customers match these filters.' : 'No customers have been added.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
            <div class="card-footer py-3">{{ $customers->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
