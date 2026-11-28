@extends('layouts.admin')

@section('title', $customer->exists ? 'Edit Customer' : 'Create Customer')
@section('page-title', $customer->exists ? 'Edit Customer' : 'Create Customer')

@section('content')
    @php
        $fieldValue = fn (string $field) => is_string($value = old($field, $customer->{$field})) ? $value : '';
        $destination = $customer->exists
            ? route('admin.business.customers.show', [$tenant, $customer])
            : route('admin.business.customers.index', $tenant);
        $action = $customer->exists
            ? route('admin.business.customers.update', [$tenant, $customer])
            : route('admin.business.customers.store', $tenant);
        $contactFields = [
            ['company_name', 'Company name', 'text', 255],
            ['mobile', 'Mobile number', 'tel', 40],
            ['email', 'Email', 'email', 255],
        ];
        if ($fullDetails) {
            $contactFields[] = ['contact_person', 'Contact person', 'text', 255];
            $contactFields[] = ['alternate_phone', 'Alternate phone', 'tel', 40];
        }
    @endphp

    <form class="card content-card" method="POST" action="{{ $action }}">
        @csrf
        @if($customer->exists) @method('PATCH') @endif
        <div class="card-header d-flex justify-content-between gap-2">
            <h2 class="h5 mb-0">{{ $tenant->name }}</h2>
            @if($customer->exists)<span class="text-secondary">{{ $customer->code }}</span>@endif
        </div>
        <div class="card-body p-4">
            @error('customer_limit') <div class="alert alert-warning" role="alert">{{ $message }}</div> @enderror
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label" for="name">Customer name</label>
                    <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" maxlength="255" value="{{ $fieldValue('name') }}" required>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="type">Customer type</label>
                    <select class="form-select @error('type') is-invalid @enderror" id="type" name="type" required>
                        @foreach(\App\Enums\CustomerType::cases() as $type)
                            <option value="{{ $type->value }}" @selected(old('type', $customer->type?->value ?? 'individual') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @foreach($contactFields as [$field, $label, $inputType, $length])
                    <div class="col-sm-6 col-lg-4">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" type="{{ $inputType }}" maxlength="{{ $length }}" value="{{ $fieldValue($field) }}">
                        @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endforeach
            </div>

            @if($fullDetails)
                <fieldset class="mt-4">
                    <legend class="h6">Tax identifiers</legend>
                    <div class="row g-3">
                        @foreach([['gstin', 'GSTIN', 15], ['pan', 'PAN', 10]] as [$field, $label, $length])
                            <div class="col-sm-6">
                                <label class="form-label" for="{{ $field }}">{{ $label }} <span class="text-secondary">(optional)</span></label>
                                <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $length }}" value="{{ $fieldValue($field) }}">
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="mt-4">
                    <legend class="h6">Addresses</legend>
                    <div class="row g-3">
                        @foreach([['billing_address', 'Billing address'], ['shipping_address', 'Shipping address']] as [$field, $label])
                            <div class="col-md-6">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <textarea class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" rows="2" maxlength="500">{{ $fieldValue($field) }}</textarea>
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                        @foreach([['city', 'City', 120], ['state', 'State', 120], ['country', 'Country', 120], ['postal_code', 'Postal code', 20]] as [$field, $label, $length])
                            <div class="col-sm-6 col-lg-3">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $length }}" value="{{ $fieldValue($field) }}">
                                @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                    </div>
                </fieldset>

                <div class="mt-4">
                    <label class="form-label" for="notes">Notes</label>
                    <textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" maxlength="5000" rows="3">{{ $fieldValue('notes') }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            @endif
        </div>
        <div class="card-footer d-flex gap-2 py-3">
            <button class="btn btn-primary" type="submit">{{ $customer->exists ? 'Save customer' : 'Create customer' }}</button>
            <a class="btn btn-light" href="{{ $destination }}">Cancel</a>
        </div>
    </form>
@endsection
