<?php

namespace App\Support;

use finfo;

class SafeMedia
{
    /** Actual detected MIME types, not the client-provided content type. */
    private const TYPES = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'webp' => ['image/webp'], 'gif' => ['image/gif'],
        'ico' => ['image/x-icon', 'image/vnd.microsoft.icon'],
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    public static function isSafeFile(string|false $path, string $extension): bool
    {
        $extension = strtolower($extension);
        if (! $path || ! is_file($path) || ! isset(self::TYPES[$extension])) {
            return false;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, self::TYPES[$extension], true)) {
            return false;
        }

        if (self::isImageExtension($extension)) {
            $image = @getimagesize($path);

            return is_array($image) && in_array($image['mime'] ?? '', self::TYPES[$extension], true);
        }

        return true;
    }

    public static function isImageExtension(string $extension): bool
    {
        return in_array(strtolower($extension), ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico'], true);
    }
}
