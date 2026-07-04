@extends('layouts.admin')

@section('title', 'Create Redirect')
@section('page-title', 'Create Redirect')

@section('content')
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Create redirect</h2>
            <p class="text-secondary mb-0">Send an old public URL to the current page.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.redirects.index') }}">Back</a>
    </div>

    @include('admin.redirects.form', [
        'action' => route('admin.redirects.store'),
        'method' => 'POST',
        'redirect' => $redirect,
        'brokenLink' => $brokenLink,
    ])
@endsection
