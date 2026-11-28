@extends('layouts.admin')

@section('title', $customer->name)
@section('page-title', 'Customer Details')

@section('content')
    @php
        $active = $customer->status === \App\Models\TenantCustomer::ACTIVE;
        $abilities = [\App\Models\TenantCustomer::class, $context];
        $details = [
            'Customer type' => $customer->type->label(),
            'Company name' => $customer->company_name,
            'Mobile number' => $customer->mobile,
            'Email' => $customer->email,
        ];
        if ($fullDetails) {
            $details += [
                'Contact person' => $customer->contact_person,
                'Alternate phone' => $customer->alternate_phone,
                'GSTIN' => $customer->gstin,
                'PAN' => $customer->pan,
                'Billing address' => $customer->billing_address,
                'Shipping address' => $customer->shipping_address,
                'City' => $customer->city,
                'State' => $customer->state,
                'Country' => $customer->country,
                'Postal code' => $customer->postal_code,
                'Notes' => $customer->notes,
                'Created' => $customer->created_at?->toFormattedDateString(),
                'Last updated' => $customer->updated_at?->toFormattedDateString(),
            ];
        }
    @endphp
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="h4 mb-1">{{ $customer->name }}</h2>
            <span class="text-secondary me-2">{{ $customer->code }}</span>
            <span class="badge {{ $active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($customer->status) }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-light" href="{{ route('admin.business.customers.index', $tenant) }}">Back to customers</a>
            @can('changeStatus', $abilities)
                <form method="POST" action="{{ route('admin.business.customers.status', [$tenant, $customer]) }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn {{ $active ? 'btn-outline-danger' : 'btn-outline-success' }}" type="submit" name="status" value="{{ $active ? 'inactive' : 'active' }}">
                        {{ $active ? 'Deactivate customer' : 'Activate customer' }}
                    </button>
                </form>
            @endcan
            @can('update', $abilities)
                <a class="btn btn-primary" href="{{ route('admin.business.customers.edit', [$tenant, $customer]) }}">Edit customer</a>
            @endcan
        </div>
    </div>

    @error('status') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
    <div class="card content-card">
        <div class="card-body p-4">
            <dl class="row mb-0">
                @foreach($details as $label => $value)
                    <dt class="col-sm-4">{{ $label }}</dt>
                    <dd class="col-sm-8 text-break">{!! filled($value) ? nl2br(e($value)) : '—' !!}</dd>
                @endforeach
            </dl>
        </div>
    </div>
    @if($quotationHistory !== null)
        <section class="card content-card mb-3"><div class="card-header d-flex align-items-center justify-content-between gap-2">
            <h3 class="h6 mb-0">Quotation history</h3>
            <a href="{{ route('admin.business.quotations.index', [$tenant, 'customer_code' => $customer->code]) }}">View all</a>
        </div>
            <div class="list-group list-group-flush">
                @forelse($quotationHistory as $quote)
                    <a class="list-group-item list-group-item-action" href="{{ route('admin.business.quotations.show', [$tenant, $quote]) }}">
                        {{ $quote->reference() }} · {{ $quote->quotation_date->toDateString() }} · {{ ucfirst($quote->effectiveStatus()) }}
                        @if($quote->subject)<span class="d-block small text-secondary">{{ $quote->subject }}</span>@endif
                    </a>
                @empty<div class="list-group-item text-secondary">No quotations in this workspace scope.</div>@endforelse
            </div>
            @if($quotationHistory->hasPages())<div class="card-footer">{{ $quotationHistory->links() }}</div>@endif
        </section>
    @endif
    @if($billingHistory !== null)
        @include('admin.business.billing.customer-history')
    @endif
    @if($crmProfile !== null)
        @include('admin.business.crm.customer-profile')
    @endif
@endsection
