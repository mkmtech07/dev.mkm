@extends('layouts.admin')

@section('title', 'Create Follow-up Template')
@section('page-title', 'Create Follow-up Template')

@section('content')
    <form method="POST" action="{{ route('admin.follow-up-templates.store') }}">
        @csrf
        @include('admin.follow-up-templates.form', ['submitLabel' => 'Create Template'])
    </form>
@endsection
