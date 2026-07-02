@extends('layouts.admin')

@section('title', 'Create Portfolio Item')
@section('page-title', 'Create Portfolio Item')

@section('content')
    <form method="POST" action="{{ route('admin.portfolios.store') }}" enctype="multipart/form-data">
        @csrf
        @include('admin.portfolios.form', ['submitLabel' => 'Create case study'])
    </form>
@endsection
