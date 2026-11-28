<h2 class="h5">Private documents</h2>
<ul>
    @forelse($attachments as $document)
        <li><a href="{{ route('admin.business.erp.attachments.download', [$tenant, $document->id]) }}">{{ $document->label }}</a></li>
    @empty
        <li>No documents uploaded.</li>
    @endforelse
</ul>
{{ $attachments->links() }}
<form method="post" enctype="multipart/form-data" action="{{ $attachmentUrl }}" class="row g-2 align-items-end mb-3">
    @include('admin.business.erp.scope')
    @isset($task)<input type="hidden" name="task_id" value="{{ $task->id }}">@endisset
    @include('admin.business.erp.fields', ['fields' => ['label' => ['Document label', 'text'], 'attachment' => ['PDF, JPEG or PNG (up to 4 MB)', 'file']]])
    <div class="col-auto mb-2"><button class="btn btn-outline-primary">Upload document</button></div>
</form>
