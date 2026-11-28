@extends('layouts.admin')

@section('title', 'Legal Page Preview')
@section('page-title', 'Legal Page Preview')

@section('content')
    @php
        $value = fn (string $key, mixed $default = '') => $payload[$key] ?? $default;
        $status = $value('status', 'draft');
        $statusClass = $status === 'published' ? 'text-bg-success' : 'text-bg-secondary';
        $hiddenFields = [
            'page_type', 'existing_page_id', 'title', 'slug', 'business_name', 'website_url',
            'contact_email', 'phone', 'address', 'country', 'state', 'effective_date',
            'last_updated_date', 'status', 'add_to_footer', 'regenerate', 'meta_title',
            'meta_description',
        ];
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h2 class="h5 mb-1">{{ $readOnly ? 'Preview saved legal page' : 'Confirm generated legal page' }}</h2>
            <p class="text-secondary mb-0">{{ $typeLabel }} saved as <code>/{{ $value('slug') }}</code></p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.legal-pages.index') }}">Back to legal pages</a>
    </div>

    <div class="alert alert-warning border-0" role="alert">
        This is a general template. Please review and customize it according to your business and legal requirements.
    </div>

    @if(! $readOnly && $existingPage)
        <div class="alert alert-info border-0" role="alert">
            Confirming will update the existing CMS page <strong>/{{ $existingPage->slug }}</strong>.
        </div>
    @endif

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card">
                <div class="card-header">
                    <h2 class="h5 mb-1">{{ $value('title') }}</h2>
                    <p class="small text-secondary mb-0">{{ $typeLabel }}</p>
                </div>
                <div class="card-body p-4">
                    <article class="legal-preview-content" data-safe-html-preview>
                        <textarea hidden data-preview-source>{{ $content }}</textarea>
                        <div data-preview-target>Enable JavaScript to view the sanitized preview.</div>
                    </article>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header">
                    <h2 class="h5 mb-1">Page details</h2>
                </div>
                <div class="card-body p-4">
                    <dl class="row mb-0">
                        <dt class="col-5">Type</dt>
                        <dd class="col-7">{{ $typeLabel }}</dd>
                        <dt class="col-5">Slug</dt>
                        <dd class="col-7"><code>/{{ $value('slug') }}</code></dd>
                        <dt class="col-5">Status</dt>
                        <dd class="col-7"><span class="badge {{ $statusClass }}">{{ ucfirst($status) }}</span></dd>
                        <dt class="col-5">Footer link</dt>
                        <dd class="col-7">{{ $value('add_to_footer') ? 'Yes' : 'No' }}</dd>
                        @if($existingPage)
                            <dt class="col-5">CMS page</dt>
                            <dd class="col-7">Page #{{ $existingPage->id }}</dd>
                        @endif
                    </dl>
                </div>
            </div>

            @if(! $readOnly)
                <div class="card content-card mb-4">
                    <div class="card-header">
                        <h2 class="h5 mb-1">Business info</h2>
                    </div>
                    <div class="card-body p-4">
                        <dl class="row mb-0">
                            <dt class="col-5">Business</dt>
                            <dd class="col-7">{{ $businessInfo['business_name'] ?: '-' }}</dd>
                            <dt class="col-5">Website</dt>
                            <dd class="col-7 text-break">{{ $businessInfo['website_url'] ?: '-' }}</dd>
                            <dt class="col-5">Email</dt>
                            <dd class="col-7 text-break">{{ $businessInfo['contact_email'] ?: '-' }}</dd>
                            <dt class="col-5">Phone</dt>
                            <dd class="col-7">{{ $businessInfo['phone'] ?: '-' }}</dd>
                            <dt class="col-5">Address</dt>
                            <dd class="col-7">{{ $businessInfo['address'] ?: '-' }}</dd>
                            <dt class="col-5">Region</dt>
                            <dd class="col-7">{{ trim(($businessInfo['state'] ?: '').' '.($businessInfo['country'] ?: '')) ?: '-' }}</dd>
                        </dl>
                    </div>
                </div>
            @endif

            <div class="card content-card mb-4">
                <div class="card-header">
                    <h2 class="h5 mb-1">SEO</h2>
                </div>
                <div class="card-body p-4">
                    <div class="small text-secondary mb-1">Meta title</div>
                    <div class="fw-semibold mb-3">{{ $value('meta_title') ?: '-' }}</div>
                    <div class="small text-secondary mb-1">Meta description</div>
                    <div>{{ $value('meta_description') ?: '-' }}</div>
                </div>
            </div>

            <div class="card content-card">
                <div class="card-body d-grid gap-2">
                    @if($readOnly)
                        @if(auth()->user()->hasPermission('legal_pages.edit'))
                            <a class="btn btn-primary" href="{{ route('admin.legal-pages.edit', $existingPage) }}">Edit content</a>
                            <a class="btn btn-outline-secondary" href="{{ route('admin.legal-pages.regenerate', $existingPage) }}">Regenerate draft</a>
                        @endif
                        @if($existingPage?->status)
                            <a class="btn btn-outline-success" href="{{ $generator->publicUrl($existingPage) }}" target="_blank" rel="noopener">View public page</a>
                        @endif
                    @else
                        <form method="POST" action="{{ route('admin.legal-pages.store') }}">
                            @csrf
                            <input type="hidden" name="confirmed" value="1">
                            @foreach($hiddenFields as $field)
                                @if(array_key_exists($field, $payload))
                                    <input type="hidden" name="{{ $field }}" value="{{ $payload[$field] }}">
                                @endif
                            @endforeach
                            <textarea class="d-none" name="content">{{ $content }}</textarea>
                            <button class="btn btn-primary btn-lg w-100" type="submit">
                                {{ $existingPage ? 'Confirm update' : 'Confirm generate' }}
                            </button>
                        </form>
                        <button class="btn btn-light" type="button" onclick="history.back()">Back / Edit</button>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .legal-preview-content {
            color: #495057;
            font-size: 1.03rem;
            line-height: 1.75;
        }

        .legal-preview-content h2 {
            color: #212529;
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 0.85rem;
            margin-top: 1.75rem;
        }

        .legal-preview-content h2:first-child {
            margin-top: 0;
        }
    </style>
@endpush
