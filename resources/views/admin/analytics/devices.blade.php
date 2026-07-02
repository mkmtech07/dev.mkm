@extends('layouts.admin')

@section('title', 'Devices')
@section('page-title', 'Devices')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Device and browser report</h2>
            <p class="text-secondary mb-0">Break down page views by device type, browser, and operating system.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.analytics.dashboard', request()->query()) }}">Dashboard</a>
    </div>

    <div class="card content-card mb-4">
        <div class="card-header">
            <form class="row g-2" method="GET" action="{{ route('admin.analytics.devices') }}">
                @include('admin.analytics.partials.filter-fields')
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
                <div class="col-auto"><a class="btn btn-light" href="{{ route('admin.analytics.devices') }}">Clear</a></div>
            </form>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card content-card h-100">
                <div class="card-header"><h2 class="h5 mb-1">Devices</h2></div>
                <div class="card-body p-4">@include('admin.analytics.partials.bar-list', ['items' => $devices])</div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card content-card h-100">
                <div class="card-header"><h2 class="h5 mb-1">Browsers</h2></div>
                <div class="card-body p-4">@include('admin.analytics.partials.bar-list', ['items' => $browsers])</div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card content-card h-100">
                <div class="card-header"><h2 class="h5 mb-1">Operating systems</h2></div>
                <div class="card-body p-4">@include('admin.analytics.partials.bar-list', ['items' => $operatingSystems])</div>
            </div>
        </div>
    </div>
@endsection
