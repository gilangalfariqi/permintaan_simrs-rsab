<?php

use Illuminate\Support\Facades\Storage;

if (!function_exists('get_file_s3')) {
    function get_file_s3($path)
    {
        if (!Storage::disk('s3')->exists($path)) {
        return false;
    }

        $file = Storage::disk('s3')->get($path);
        $mime = Storage::disk('s3')->mimeType($path);

        return [
            'file' => $file,
            'mime' => $mime
        ];
    }
}