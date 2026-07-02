@extends('layouts.admin')

@section('title', 'Follow-up Message')
@section('page-title', 'Follow-up Message')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="{{ $backUrl }}">&larr; Back</a>
            <h2 class="h4 mt-2 mb-1">{{ $contextTitle }}</h2>
            <p class="text-secondary mb-0">{{ $contextSubtitle }}</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('admin.follow-up-templates.index') }}">Manage templates</a>
    </div>

    <div
        class="row g-4"
        data-follow-up-use
        data-render-url="{{ route('admin.follow-up-templates.render') }}"
        data-context-type="{{ $contextType }}"
        data-context-id="{{ $contextId }}"
        data-token="{{ csrf_token() }}"
    >
        <div class="col-xl-8">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-1">Template</h3><p class="small text-secondary mb-0">Choose an active template and generate a copyable message.</p></div>
                <div class="card-body p-4">
                    @if($templates->isEmpty())
                        <div class="alert alert-warning mb-0">No active follow-up templates are available.</div>
                    @else
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="template_id">Message template</label>
                                <select class="form-select" id="template_id" data-template-select>
                                    @foreach($templates as $template)
                                        <option value="{{ $template->id }}" @selected($selectedTemplate?->id === $template->id)>
                                            {{ $template->name }} - {{ \App\Models\FollowUpMessageTemplate::label($template->type) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="client_phone">Client phone</label>
                                <input class="form-control" id="client_phone" value="{{ $clientPhone }}" maxlength="30" data-client-phone>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card content-card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 class="h6 mb-1">Generated Message</h3>
                        <p class="small text-secondary mb-0">Copy the text or open WhatsApp Web. Nothing is sent automatically.</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-refresh-message @disabled($templates->isEmpty())>Refresh</button>
                        <button class="btn btn-sm btn-outline-primary" type="button" data-copy-generated @disabled($templates->isEmpty())>Copy message</button>
                        <a class="btn btn-sm btn-outline-success {{ $whatsappUrl ? '' : 'disabled' }}" href="{{ $whatsappUrl ?: '#' }}" target="_blank" rel="noopener" data-whatsapp-link>Open WhatsApp</a>
                    </div>
                </div>
                <div class="card-body p-4">
                    <label class="form-label" for="rendered_subject">Subject / label</label>
                    <input class="form-control mb-3" id="rendered_subject" value="{{ $renderedSubject }}" readonly data-rendered-subject>
                    <label class="form-label" for="rendered_message">Message</label>
                    <textarea class="form-control font-monospace" id="rendered_message" rows="12" readonly data-rendered-message>{{ $renderedMessage }}</textarea>
                    <div class="small text-secondary mt-3" data-render-status></div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card content-card mb-4">
                <div class="card-header"><h3 class="h6 mb-0">Context Data</h3></div>
                <div class="card-body p-4">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <tbody>
                                @foreach($data as $key => $value)
                                    @if($value !== '')
                                        <tr>
                                            <th><code>{{ '{'.$key.'}' }}</code></th>
                                            <td class="text-break">{{ $value }}</td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="card content-card">
                <div class="card-header"><h3 class="h6 mb-0">Available Variables</h3></div>
                <div class="card-body p-3">
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($variables as $variable => $description)
                            <span class="badge text-bg-light" title="{{ $description }}">{{ '{'.$variable.'}' }}</span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const root = document.querySelector('[data-follow-up-use]');
            if (!root) return;

            const templateSelect = root.querySelector('[data-template-select]');
            const phoneInput = root.querySelector('[data-client-phone]');
            const subjectInput = root.querySelector('[data-rendered-subject]');
            const messageInput = root.querySelector('[data-rendered-message]');
            const whatsappLink = root.querySelector('[data-whatsapp-link]');
            const status = root.querySelector('[data-render-status]');

            const setStatus = (message) => {
                if (status) status.textContent = message || '';
            };

            const updateWhatsapp = (url) => {
                if (!whatsappLink) return;
                whatsappLink.href = url || '#';
                whatsappLink.classList.toggle('disabled', !url);
            };

            const refresh = async () => {
                if (!templateSelect?.value) return;
                setStatus('Rendering message...');
                try {
                    const response = await fetch(root.dataset.renderUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': root.dataset.token,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            template_id: templateSelect.value,
                            context_type: root.dataset.contextType,
                            context_id: root.dataset.contextId,
                            client_phone: phoneInput?.value || '',
                        }),
                    });
                    const payload = await response.json();
                    if (!response.ok) throw new Error(payload.message || 'Unable to render message.');
                    subjectInput.value = payload.subject || '';
                    messageInput.value = payload.message || '';
                    updateWhatsapp(payload.whatsapp_url || '');
                    setStatus('Message ready.');
                } catch (error) {
                    setStatus(error.message || 'Unable to render message.');
                }
            };

            root.querySelector('[data-refresh-message]')?.addEventListener('click', refresh);
            templateSelect?.addEventListener('change', refresh);

            root.querySelector('[data-copy-generated]')?.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(messageInput.value || '');
                    setStatus('Message copied.');
                } catch {
                    messageInput.focus();
                    messageInput.select();
                    setStatus('Copy failed. Select the message manually.');
                }
            });
        })();
    </script>
@endpush
