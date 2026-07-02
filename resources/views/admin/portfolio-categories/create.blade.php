@extends('layouts.admin')

@section('title', 'Create Portfolio Category')
@section('page-title', 'Create Portfolio Category')

@section('content')
    <form method="POST" action="{{ route('admin.portfolio-categories.store') }}">
        @csrf
        @include('admin.portfolio-categories.form', ['submitLabel' => 'Create category'])
    </form>
@endsection
