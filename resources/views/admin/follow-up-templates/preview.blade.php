@extends('layouts.admin')

@section('title', 'Preview Follow-up Template')
@section('page-title', 'Follow-up Template Preview')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ route('admin.follow-up-templates.show', $template) }}">&larr; {{ $template->name }}</a>
            <h2 class="h4 mt-2 mb-1">Preview: {{ $template->name }}</h2>
            <p class="text-secondary mb-0">Rendered with sample data only. No WhatsApp message is sent.</p>
        </div>
        @if(auth()->user()->hasPermission('follow_up_templates.edit'))
            <a class="btn btn-outline-secondary" href="{{ route('admin.follow-up-templates.edit', $template) }}">Edit template</a>
        @endif
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Subject Preview</h3></div>
                <div class="card-body p-4 fw-semibold">{{ $renderedSubject ?: 'No subject configured.' }}</div>
            </div>
            <div class="card content-card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h3 class="h6 mb-0">Message Preview</h3>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-sm btn-outline-primary" type="button" data-copy-message="#preview-message">Copy message</button>
                        @if($whatsappUrl)
                            <a class="btn btn-sm btn-outline-success" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">Open WhatsApp</a>
                        @endif
                    </div>
                </div>
                <div class="card-body p-4 bg-light">
                    <div class="bg-white border rounded p-4">
                        <div id="preview-message" style="white-space: pre-wrap;">{{ $renderedMessage }}</div>
                    </div>
                    <div class="small text-secondary mt-3" data-copy-status></div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Sample Data</h3></div>
                <div class="card-body p-4">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <tbody>
                                @foreach($sampleData as $key => $value)
                                    <tr>
                                        <th><code>{{ '{'.$key.'}' }}</code></th>
                                        <td class="text-break">{{ $value }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-copy-message]').forEach((button) => {
            button.addEventListener('click', async () => {
                const target = document.querySelector(button.dataset.copyMessage);
                const status = document.querySelector('[data-copy-status]');
                try {
                    await navigator.clipboard.writeText(target?.textContent || '');
                    if (status) status.textContent = 'Message copied.';
                } catch {
                    if (status) status.textContent = 'Copy failed. Select the message manually.';
                }
            });
        });
    </script>
@endpush
