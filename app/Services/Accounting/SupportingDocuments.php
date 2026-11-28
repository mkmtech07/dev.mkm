<?php

namespace App\Services\Accounting;

use App\Support\SafeMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportingDocuments
{
    public const RULE = 'nullable|file|max:4096|extensions:jpg,jpeg,png,pdf|mimes:jpg,jpeg,png,pdf';

    public static function store(UploadedFile $upload, string $directory): string
    {
        $extension = strtolower($upload->getClientOriginalExtension());
        if (! SafeMedia::isSafeFile($upload->getRealPath(), $extension)) {
            throw ValidationException::withMessages(['attachment' => 'Upload a valid PDF, JPEG or PNG file.']);
        }
        $content = $upload->get();
        $path = $directory.'/'.hash('sha256', $content).'.'.$extension;
        abort_unless(Storage::disk('local')->put($path, $content), 500, 'The private attachment could not be saved.');

        return $path;
    }

    public static function download(?string $path, string $directory, string $filename): StreamedResponse
    {
        $prefix = preg_quote($directory.'/', '~');
        abort_unless($path && preg_match('~\A'.$prefix.'[a-f0-9]{64}\.(pdf|jpg|jpeg|png)\z~', $path, $matches)
            && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $filename.'.'.$matches[1],
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
