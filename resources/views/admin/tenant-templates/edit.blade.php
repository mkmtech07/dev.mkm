@extends('layouts.admin')

@section('title', 'Edit Tenant Template')
@section('page-title', 'Edit Tenant Template')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-templates.update', $tenantTemplate) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('admin.tenant-templates.form', ['submitLabel' => 'Save changes'])
    </form>
@endsection
