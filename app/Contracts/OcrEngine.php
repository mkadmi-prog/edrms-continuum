<?php

namespace App\Contracts;

/**
 * Optical character recognition. Choose the driver with EDRMS_OCR_DRIVER.
 * 'none' (shared hosting) returns null; a later driver (Tesseract on a VPS,
 * or an online OCR service) can be added without changing any module.
 */
interface OcrEngine
{
    public function name(): string;

    /** Returns the text found in the file, or null when OCR is not available. */
    public function extractText(string $absolutePath, ?string $language = null): ?string;
}
