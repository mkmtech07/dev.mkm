@extends('layouts.admin')

@section('title', 'Create Invoice')
@section('page-title', 'Create Invoice')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-invoices.store') }}">
        @csrf
        @include('admin.subscriptions.invoices.form', ['submitLabel' => 'Create invoice'])
    </form>
@endsection
