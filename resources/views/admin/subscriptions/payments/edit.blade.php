@extends('layouts.admin')

@section('title', 'Edit '.$tenantPayment->payment_number)
@section('page-title', 'Edit Payment')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-payments.update', $tenantPayment) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('admin.subscriptions.payments.form', ['submitLabel' => 'Update payment'])
    </form>
@endsection
