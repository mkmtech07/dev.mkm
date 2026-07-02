@extends('layouts.admin')

@section('title', 'Create Requirement Form')
@section('page-title', 'Create Requirement Form')

@section('content')
    <form method="POST" action="{{ route('admin.client-requirements.store') }}">
        @csrf
        @include('admin.client-requirements.form', ['submitLabel' => 'Create Requirement'])
    </form>
@endsection
