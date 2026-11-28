@extends('layouts.admin')
@section('page-title', 'Quotation settings')
@section('content')
    @include('admin.business.billing.errors')
    <form method="POST" action="{{ route('admin.business.quotations.settings.update', $tenant) }}" class="card content-card">
        @csrf
        @method('PUT')
        <div class="card-body row g-3">
            <label class="col-md-4">Validity in days<input class="form-control" type="number" min="1" max="365" name="validity_days" required value="{{ old('validity_days', $settings['validity_days']) }}"></label>
            <label class="col-md-4">Default series<input class="form-control" name="series" maxlength="4" pattern="[A-Za-z0-9]{1,4}" value="{{ old('series', $settings['series']) }}">
                <span class="form-text">A blank value uses the effective billing profile series for each branch.</span></label>
            <label class="col-md-4">Document title<select class="form-select" name="title">
                @foreach(['Quotation', 'Estimate'] as $title)<option @selected(old('title', $settings['title']) === $title)>{{ $title }}</option>@endforeach
            </select></label>
            @include('admin.business.quotations.text-fields', ['values' => $settings, 'includeInternal' => false])
        </div>
        <div class="card-footer"><button class="btn btn-primary">Save settings</button></div>
    </form>
@endsection
