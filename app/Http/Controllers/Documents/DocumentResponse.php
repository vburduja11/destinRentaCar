<?php

namespace App\Http\Controllers\Documents;

use Illuminate\Http\Response;

final class DocumentResponse
{
    public static function make(string $bytes, string $fileName, bool $download): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$fileName.'"',
        ]);
    }
}
