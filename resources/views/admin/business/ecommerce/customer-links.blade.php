@extends('layouts.admin')
@section('page-title', 'Storefront customer links')
@section('content')
    @include('admin.business.billing.errors')
    <a class="btn btn-outline-secondary mb-3" href="{{ route('admin.business.ecommerce.index', $tenant) }}">E-commerce</a>
    <form class="d-flex gap-2 mb-3">
        <input class="form-control" type="email" name="email" aria-label="Exact storefront account email" value="{{ request('email') }}">
        <button class="btn btn-outline-primary">Find account</button>
    </form>
    <p>Verify that the shopper controls the storefront account and is authorized to use the selected customer record. Use the exact Customer Management code after resolving duplicate contact details. The link applies to future orders.</p>
    @forelse($identities as $identity)
        <section class="card content-card p-3 mb-3">
            <h2 class="h5">{{ $identity->name }} · {{ $identity->email }}</h2>
            <p>Current customer code {{ $identity->customer_code ?? '—' }}</p>
            <form method="POST" action="{{ route('admin.business.ecommerce.customer-links.save', [$tenant, $identity->id]) }}" class="row g-2 align-items-end">
                @csrf
                <input type="hidden" name="previous_customer_id" value="{{ $identity->customer_id }}">
                <label class="col-md-3">Customer code<input class="form-control" name="customer_code" maxlength="24" required></label>
                <label class="col-md-5">Verification record<input class="form-control" name="reason" minlength="8" maxlength="500" required></label>
                <label class="col-md-4"><input class="form-check-input" type="checkbox" name="verified" value="1" required> I independently verified this account and customer.</label>
                <div class="col-12"><button class="btn btn-primary">Record verified link</button></div>
            </form>
        </section>
    @empty
        <p>No storefront accounts match.</p>
    @endforelse
    {{ $identities->links() }}
@endsection
