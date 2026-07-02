@extends('layouts.admin')

@section('title', 'Create Client Subscription')
@section('page-title', 'Create Subscription')

@section('content')
    <form method="POST" action="{{ route('admin.tenant-subscriptions.store') }}">
        @csrf
        @include('admin.subscriptions.tenant-subscriptions.form', ['submitLabel' => 'Create subscription'])
    </form>
@endsection
