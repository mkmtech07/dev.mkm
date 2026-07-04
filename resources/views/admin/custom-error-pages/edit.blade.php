@extends('layouts.admin')

@section('title', 'Edit Error Page')
@section('page-title', 'Edit Error Page')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.custom-error-pages.index') }}">&larr; Error Pages</a>
            <h2 class="h5 mt-2 mb-1">Edit {{ $errorPage->error_code }} error page</h2>
            <p class="text-secondary mb-0">Only safe text and safe links are accepted. Public output is escaped.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('custom_error_pages.preview'))
                <a class="btn btn-outline-primary" href="{{ route('admin.custom-error-pages.preview', $errorPage) }}" target="_blank" rel="noopener">Preview</a>
            @endif
            @if(auth()->user()->hasPermission('custom_error_pages.reset'))
                <form method="POST" action="{{ route('admin.custom-error-pages.reset', $errorPage) }}" onsubmit="return confirm('Reset this error page to its default content?')">
                    @csrf
                    <button class="btn btn-outline-warning" type="submit">Reset Default</button>
                </form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('admin.custom-error-pages.update', $errorPage) }}">
        @csrf
        @method('PUT')
        @include('admin.custom-error-pages.form')
    </form>
@endsection
