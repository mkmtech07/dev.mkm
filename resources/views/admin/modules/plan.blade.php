@extends('layouts.admin')

@section('page-title', 'Plan modules')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h2 class="h5 mb-0">{{ $plan->name }}</h2>
        <a class="btn btn-light" href="{{ route('admin.subscription-plans.show', $plan) }}">Plan details</a>
    </div>
    <form class="card content-card" method="POST" action="{{ route('admin.subscription-plans.modules.update', $plan) }}">
        @csrf
        @method('PUT')
        <div class="card-body">
            <p class="mb-0">Assignments apply to eligible subscriptions on this plan. Saving replaces the plan’s module list.</p>
            @error('modules') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
        </div>
        @include('admin.modules.fields', ['settings' => $plan->module_entitlements ?? [], 'isBusiness' => false])
        <div class="card-footer"><button class="btn btn-primary" type="submit">Save plan modules</button></div>
    </form>
@endsection
