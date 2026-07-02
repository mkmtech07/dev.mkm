@extends('layouts.admin')

@section('title', 'Create Project')
@section('page-title', 'Create Project Delivery')

@section('content')
    <form method="POST" action="{{ route('admin.client-projects.store') }}">
        @csrf
        @include('admin.client-projects.form', ['submitLabel' => 'Create Project'])
    </form>
@endsection
