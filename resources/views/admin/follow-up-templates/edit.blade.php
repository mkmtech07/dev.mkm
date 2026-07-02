@extends('layouts.admin')

@section('title', 'Edit Follow-up Template')
@section('page-title', 'Edit Follow-up Template')

@section('content')
    <form method="POST" action="{{ route('admin.follow-up-templates.update', $template) }}">
        @csrf
        @method('PUT')
        @include('admin.follow-up-templates.form', ['submitLabel' => 'Save Changes'])
    </form>
@endsection
