@extends('layouts.admin')

@section('title', 'Create Tenant Template')
@section('page-title', 'Create Tenant Template')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-templates.store') }}" enctype="multipart/form-data">
        @csrf
        @include('admin.tenant-templates.form', ['submitLabel' => 'Create template'])
    </form>
@endsection
