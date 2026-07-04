@extends('layouts.admin')

@section('title', 'Edit Redirect')
@section('page-title', 'Edit Redirect')

@section('content')
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Edit redirect</h2>
            <p class="text-secondary mb-0"><code>{{ $redirect->source_path }}</code> to <code>{{ $redirect->target_url }}</code></p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.redirects.index') }}">Back</a>
    </div>

    @include('admin.redirects.form', [
        'action' => route('admin.redirects.update', $redirect),
        'method' => 'PUT',
        'redirect' => $redirect,
        'brokenLink' => null,
    ])
@endsection
