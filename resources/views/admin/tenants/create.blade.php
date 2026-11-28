@extends('layouts.admin')

@section('title', 'Create Business')
@section('page-title', 'Create Business')

@section('content')
    <form method="POST" action="{{ route('admin.tenants.store') }}" onsubmit="return this.elements.status.value !== 'suspended' || confirm('Create this business in suspended status?');">
        @csrf
        @include('admin.tenants.form', ['submitLabel' => 'Create business'])
    </form>
@endsection
