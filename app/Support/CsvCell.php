<?php

namespace App\Support;

final class CsvCell
{
    public static function protect(int|string|null $value): int|string|null
    {
        if (is_string($value) && preg_match('/\A(?:[\t\r\n]|[\x00-\x20\p{Z}]*[=+\-@＝＋－＠])/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
