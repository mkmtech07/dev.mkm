<?php

namespace App\Services\Erp;

use App\Services\Accounting\SupportingDocuments;
use App\Services\BusinessDataContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class PrivateAttachments
{
    public function __construct(
        private readonly OperationsAccess $access,
        private readonly Projects $projects,
        private readonly FixedAssets $assets,
    ) {}

    public function store(BusinessDataContext $context, array $subject, string $label, UploadedFile $file): string
    {
        $key = (string) Str::uuid();
        $path = SupportingDocuments::store($file, $this->directory($context, $key));
        try {
            $this->access->saveNew($context, 'erp_attachments', [
                ...$subject, 'label' => $label, 'directory_key' => $key, 'path' => $path, 'actor_id' => $context->membership->user_id,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return $path;
    }

    public function download(BusinessDataContext $context, int $id): StreamedResponse
    {
        $document = $this->access->business($context, 'erp_attachments')->find($id) ?? abort(404);
        if ($document->asset_id) {
            $this->assets->asset($context, $document->asset_id);
        } else {
            $project = $this->projects->project($context, $document->project_id);
            if ($document->task_id) {
                abort_unless($this->projects->tasks($context, $project->id)->find($document->task_id), 404);
            }
        }

        return SupportingDocuments::download($document->path, $this->directory($context, $document->directory_key), 'erp-document-'.$id);
    }

    private function directory(BusinessDataContext $context, string $key): string
    {
        return 'erp-documents/'.$context->tenant()->id.'/'.$key;
    }
}
