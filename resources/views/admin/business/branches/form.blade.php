@extends('layouts.admin')

@section('title', $branch->exists ? 'Edit Branch' : 'Create Branch')
@section('page-title', $branch->exists ? 'Edit Branch' : 'Create Branch')

@section('content')
    @php
        $destination = $branch->exists
            ? route('admin.business.branches.show', [$tenant, $branch])
            : route('admin.business.branches.index', $tenant);
        $fieldValue = fn (string $field) => is_string($value = old($field, $branch->{$field})) ? $value : '';
    @endphp
    <form class="card content-card" method="POST" action="{{ $branch->exists ? route('admin.business.branches.update', [$tenant, $branch]) : route('admin.business.branches.store', $tenant) }}">
        @csrf
        @if($branch->exists) @method('PATCH') @endif
        <div class="card-header"><h2 class="h5 mb-0">{{ $tenant->name }}</h2></div>
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="name">Branch name</label>
                    <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ $fieldValue('name') }}" maxlength="255" required>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="code">Branch code</label>
                    <input class="form-control @error('code') is-invalid @enderror" id="code" name="code" value="{{ $fieldValue('code') }}" maxlength="32" pattern="[A-Za-z0-9_\-]+" aria-describedby="code-help" required>
                    <div class="form-text" id="code-help">Letters, numbers, hyphens and underscores.</div>
                    @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="type">Branch type</label>
                    <select class="form-select @error('type') is-invalid @enderror" id="type" name="type" required>
                        <option value="">Select a type</option>
                        @foreach(\App\Enums\BranchType::cases() as $type)
                            <option value="{{ $type->value }}" @selected(old('type', $branch->type?->value) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="address">Address</label>
                    <textarea class="form-control @error('address') is-invalid @enderror" id="address" name="address" maxlength="500" rows="2">{{ $fieldValue('address') }}</textarea>
                    @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @foreach([
                    ['city', 'City', 'text', 120, 'col-sm-6 col-lg-3'],
                    ['state', 'State', 'text', 120, 'col-sm-6 col-lg-3'],
                    ['country', 'Country', 'text', 120, 'col-sm-6 col-lg-3'],
                    ['postal_code', 'Postal code', 'text', 20, 'col-sm-6 col-lg-3'],
                    ['contact_person', 'Contact person', 'text', 255, 'col-md-4'],
                    ['phone', 'Phone', 'tel', 40, 'col-md-4'],
                    ['email', 'Email', 'email', 255, 'col-md-4'],
                ] as [$field, $label, $inputType, $length, $size])
                    <div class="{{ $size }}">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" type="{{ $inputType }}" value="{{ $fieldValue($field) }}" maxlength="{{ $length }}">
                        @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endforeach
            </div>
        </div>
        <div class="card-footer d-flex gap-2 py-3">
            <button class="btn btn-primary" type="submit">{{ $branch->exists ? 'Save branch' : 'Create branch' }}</button>
            <a class="btn btn-light" href="{{ $destination }}">Cancel</a>
        </div>
    </form>
@endsection
