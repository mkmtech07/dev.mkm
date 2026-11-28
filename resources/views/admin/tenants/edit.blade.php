@extends('layouts.admin')

@section('title', 'Edit Business')
@section('page-title', 'Edit Business')

@section('content')
    <form method="POST" action="{{ route('admin.tenants.update', $tenant) }}"
        @if(!$tenant->isDefault() && $tenant->status !== \App\Models\Tenant::STATUS_SUSPENDED)
            onsubmit="return this.elements.status.value !== 'suspended' || confirm('Suspend this business? Members will lose workspace access until it is active again.');"
        @endif>
        @csrf
        @method('PUT')
        @include('admin.tenants.form', ['submitLabel' => 'Update business'])
    </form>
@endsection
