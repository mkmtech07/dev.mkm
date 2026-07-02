@extends('layouts.admin')

@section('title', 'Edit QA Template')
@section('page-title', 'Edit QA Template')

@section('content')
    <form method="POST" action="{{ route('admin.qa-checklist-templates.update', $template) }}">
        @csrf
        @method('PUT')
        @include('admin.qa-checklist-templates.form', ['submitLabel' => 'Save changes'])
    </form>
@endsection
