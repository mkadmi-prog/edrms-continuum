<?php

namespace App\Support;

use App\Services\DocumentCapture;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Inline preview of stored files in the browser. Only formats that browsers
 * display safely are served inline (no HTML or SVG, which could run scripts);
 * the response is sandboxed and its type is never guessed by the browser.
 */
class Preview
{
    public const TYPES = [
        'pdf' => 'application/pdf',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/plain; charset=utf-8',
    ];

    public static function kind(?string $filename): ?string
    {
        $extension = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));

        return match (true) {
            $extension === 'pdf' => 'pdf',
            in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) => 'image',
            in_array($extension, ['txt', 'csv'], true) => 'text',
            default => null,
        };
    }

    public static function response(string $path, string $filename): StreamedResponse
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        abort_unless(isset(self::TYPES[$extension]), 415);

        return DocumentCapture::disk()->response($path, $filename, [
            'Content-Type' => self::TYPES[$extension],
            'X-Content-Type-Options' => 'nosniff',
            // Browsers refuse to show a PDF in a sandboxed page, so the sandbox applies to the other types only.
            'Content-Security-Policy' => $extension === 'pdf' ? "default-src 'none'; object-src 'self'; plugin-types application/pdf" : "sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=600',
        ], 'inline');
    }
}
