@extends('layouts.admin')

@section('title', 'Edit '.$package->name)
@section('page-title', 'Edit Package')

@section('content')
    <form method="POST" action="{{ route('admin.service-packages.update', $package) }}">
        @csrf
        @method('PUT')
        @include('admin.service-packages.form', ['submitLabel' => 'Update Package'])
    </form>
@endsection
