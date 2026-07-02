@extends('layouts.admin')

@section('title', 'Edit '.$tenantSubscription->subscription_number)
@section('page-title', 'Edit Subscription')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-subscriptions.update', $tenantSubscription) }}">
        @csrf
        @method('PUT')
        @include('admin.subscriptions.tenant-subscriptions.form', ['submitLabel' => 'Update subscription'])
    </form>
@endsection
