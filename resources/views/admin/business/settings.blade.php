@extends('layouts.admin')

@section('title', 'Business Settings')
@section('page-title', 'Business Settings')

@section('content')
    <form class="card content-card" method="POST" action="{{ route('admin.business.settings.update', $tenant) }}">
        @csrf
        @method('PUT')
        <div class="card-body p-4">
            <div class="mb-3">
                <label class="form-label" for="name">Business name</label>
                <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $tenant->name) }}" maxlength="255" required>
                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            @include('admin.business.contact-fields')
        </div>
        <div class="card-footer d-flex gap-2 py-3">
            <button class="btn btn-primary" type="submit">Save settings</button>
            <a class="btn btn-light" href="{{ route('admin.business.dashboard') }}">Cancel</a>
        </div>
    </form>
@endsection
