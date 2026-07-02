@extends('layouts.admin')

@section('title', 'Create Service Package')
@section('page-title', 'Create Package')

@section('content')
    <form method="POST" action="{{ route('admin.service-packages.store') }}">
        @csrf
        @include('admin.service-packages.form', ['submitLabel' => 'Create Package'])
    </form>
@endsection
