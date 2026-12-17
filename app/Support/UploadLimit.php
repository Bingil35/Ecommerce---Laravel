<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

class UploadLimit
{
    public static function catalogKiB(): int
    {
        $limit = min(5 * 1024 * 1024, UploadedFile::getMaxFilesize());
        $postMax = ini_parse_quantity((string) ini_get('post_max_size'));

        // PHP limits the complete multipart request, including its headers and boundaries.
        if ($postMax > 0) {
            $limit = min($limit, max(0, $postMax - 64 * 1024));
        }

        return intdiv((int) $limit, 1024);
    }
}
