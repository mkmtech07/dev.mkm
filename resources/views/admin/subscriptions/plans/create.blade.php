@extends('layouts.admin')

@section('title', 'Create Subscription Plan')
@section('page-title', 'Create Plan')

@section('content')
    <form method="POST" action="{{ route('admin.subscription-plans.store') }}">
        @csrf
        @include('admin.subscriptions.plans.form', ['submitLabel' => 'Create plan'])
    </form>
@endsection
