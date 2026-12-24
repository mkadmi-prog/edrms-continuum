<?php

namespace App\Services\Assistant;

use ZipArchive;

/**
 * Text of a plain-text or Word (.docx) file. The text of a PDF is read in the
 * user's browser (public/js/pdfjs), so nothing has to be installed on the server.
 */
class TextExtractor
{
    public const EXTENSIONS = ['txt', 'docx'];

    private const MAX_XML = 20_000_000;

    public static function extract(string $path, string $extension): ?string
    {
        return match (strtolower($extension)) {
            'txt' => self::utf8((string) file_get_contents($path)),
            'docx' => self::docx($path),
            default => null,
        };
    }

    private static function utf8(string $s): string
    {
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        if (str_starts_with($s, "\xFF\xFE") || str_starts_with($s, "\xFE\xFF")) {
            return (string) iconv('UTF-16', 'UTF-8//IGNORE', $s);
        }

        return mb_check_encoding($s, 'UTF-8') ? $s : (string) iconv('CP1256', 'UTF-8//IGNORE', $s);
    }

    private static function docx(string $path): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return null;
        }
        $stat = $zip->statName('word/document.xml');
        $xml = $stat && $stat['size'] <= self::MAX_XML ? $zip->getFromName('word/document.xml') : false;
        $zip->close();
        if ($xml === false) {
            return null;
        }
        $xml = preg_replace(['~</w:p>|<w:br[^>]*/>~', '~<w:tab[^>]*/>~', '~<w:(delText|instrText)[^>]*>.*?</w:\1>~s'], ["\n", ' ', ''], $xml);

        return trim(html_entity_decode(strip_tags((string) $xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }
}
