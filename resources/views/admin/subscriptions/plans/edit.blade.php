@extends('layouts.admin')

@section('title', 'Edit '.$subscriptionPlan->name)
@section('page-title', 'Edit Plan')

@section('content')
    <form method="POST" action="{{ route('admin.subscription-plans.update', $subscriptionPlan) }}">
        @csrf
        @method('PUT')
        @include('admin.subscriptions.plans.form', ['submitLabel' => 'Update plan'])
    </form>
@endsection
