@extends('layouts.admin')

@section('title', 'Error Pages')
@section('page-title', 'Error Pages')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">Custom error page manager</h2>
            <p class="text-secondary mb-0">Edit safe branded content for Laravel error pages without changing exception handling.</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.system-health.dashboard') }}">System Health</a>
    </div>

    <div class="card content-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Updated</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pages as $page)
                        <tr>
                            <td><span class="badge text-bg-light border">{{ $page->error_code }}</span></td>
                            <td>
                                <div class="fw-semibold">{{ $page->title ?: \App\Models\CustomErrorPage::label($page->error_code) }}</div>
                                <div class="small text-secondary text-truncate" style="max-width: 34rem;">{{ $page->subtitle ?: $page->message }}</div>
                            </td>
                            <td><span class="badge {{ $page->statusBadgeClass() }}">{{ $page->status ? 'Active' : 'Inactive' }}</span></td>
                            <td>
                                <div>{{ $page->updated_at?->format('d M Y') ?: '-' }}</div>
                                <div class="small text-secondary">{{ $page->updater?->name ?: 'System' }}</div>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-2">
                                    @if(auth()->user()->hasPermission('custom_error_pages.preview'))
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.custom-error-pages.preview', $page) }}" target="_blank" rel="noopener">Preview</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('custom_error_pages.edit'))
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.custom-error-pages.edit', $page) }}">Edit</a>
                                        <form method="POST" action="{{ route('admin.custom-error-pages.toggle-status', $page) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-sm btn-outline-warning" type="submit">{{ $page->status ? 'Disable' : 'Enable' }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-5 text-center text-secondary" colspan="5">No error pages found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
