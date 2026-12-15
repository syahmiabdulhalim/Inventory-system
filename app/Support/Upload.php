<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/** Shows a private upload in the browser without letting it run anything (OWASP: unrestricted file upload). */
class Upload
{
    public static function show(string $path, string $name, bool $inline)
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            // No scripts, forms or plugins even if a file pretends to be a page.
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=3600',
        ], $inline ? 'inline' : 'attachment');
    }
}
