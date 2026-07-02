@extends('layouts.admin')

@section('title', 'Create QA Template')
@section('page-title', 'Create QA Template')

@section('content')
    <form method="POST" action="{{ route('admin.qa-checklist-templates.store') }}">
        @csrf
        @include('admin.qa-checklist-templates.form', ['submitLabel' => 'Create template'])
    </form>
@endsection
