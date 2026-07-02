@extends('layouts.admin')

@section('title', 'Edit Portfolio Category')
@section('page-title', 'Edit Portfolio Category')

@section('content')
    <form method="POST" action="{{ route('admin.portfolio-categories.update', $category) }}">
        @csrf
        @method('PUT')
        @include('admin.portfolio-categories.form', ['submitLabel' => 'Save changes'])
    </form>
@endsection
