@extends('layouts.admin')

@section('title', 'Edit Portfolio Item')
@section('page-title', 'Edit Portfolio Item')

@section('content')
    <form method="POST" action="{{ route('admin.portfolios.update', $portfolio) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('admin.portfolios.form', ['submitLabel' => 'Save changes'])
    </form>
@endsection
