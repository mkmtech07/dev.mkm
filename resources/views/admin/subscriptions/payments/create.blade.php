@extends('layouts.admin')

@section('title', 'Add Payment')
@section('page-title', 'Add Payment')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-payments.store') }}" enctype="multipart/form-data">
        @csrf
        @include('admin.subscriptions.payments.form', ['submitLabel' => 'Record payment'])
    </form>
@endsection
