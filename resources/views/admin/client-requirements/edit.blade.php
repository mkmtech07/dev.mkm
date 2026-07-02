@extends('layouts.admin')

@section('title', 'Edit '.$requirement->requirement_no)
@section('page-title', 'Edit Requirement Form')

@section('content')
    <form method="POST" action="{{ route('admin.client-requirements.update', $requirement) }}">
        @csrf
        @method('PUT')
        @include('admin.client-requirements.form', ['submitLabel' => 'Save Changes'])
    </form>
@endsection
