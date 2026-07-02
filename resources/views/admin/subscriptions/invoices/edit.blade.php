@extends('layouts.admin')

@section('title', 'Edit '.$tenantInvoice->invoice_number)
@section('page-title', 'Edit Invoice')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-invoices.update', $tenantInvoice) }}">
        @csrf
        @method('PUT')
        @include('admin.subscriptions.invoices.form', ['submitLabel' => 'Update invoice'])
    </form>
@endsection
