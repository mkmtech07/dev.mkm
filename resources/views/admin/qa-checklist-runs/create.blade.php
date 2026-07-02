@extends('layouts.admin')

@section('title', 'Create QA Run')
@section('page-title', 'Create QA Run')

@section('content')
    <form method="POST" action="{{ route('admin.qa-checklist-runs.store') }}">
        @csrf
        @include('admin.qa-checklist-runs.form', ['submitLabel' => 'Create QA run', 'isEdit' => false])
    </form>
@endsection
