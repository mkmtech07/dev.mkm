@extends('layouts.admin')

@section('title', 'Edit QA Run')
@section('page-title', 'Edit QA Run')

@section('content')
    <form method="POST" action="{{ route('admin.qa-checklist-runs.update', $run) }}">
        @csrf
        @method('PUT')
        @include('admin.qa-checklist-runs.form', ['submitLabel' => 'Save changes', 'isEdit' => true])
    </form>
@endsection
