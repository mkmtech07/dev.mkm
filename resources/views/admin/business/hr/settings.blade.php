@extends('layouts.admin')
@section('page-title', 'HR settings')
@section('content')
    @include('admin.business.billing.errors')
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="btn btn-outline-primary" href="{{ route('admin.business.hr.leave.types', $tenant) }}">Leave types</a>
        <a class="btn btn-outline-primary" href="{{ route('admin.business.hr.profile.corrections', $tenant) }}">Profile correction requests</a>
    </div>
    <form method="POST" action="{{ route('admin.business.hr.settings.save', $tenant) }}" class="card content-card p-3">
        @csrf
        @foreach(['self_service' => 'Enable My HR for linked employees', 'employee_clock' => 'Allow self-service check-in and check-out'] as $field => $label)
            <label class="mb-3"><input type="hidden" name="{{ $field }}" value="0"><input type="checkbox" class="form-check-input" name="{{ $field }}" value="1" @checked(old($field, $settings?->{$field}))> {{ $label }}</label>
        @endforeach
        <div><button class="btn btn-primary">Save settings</button></div>
    </form>
@endsection
