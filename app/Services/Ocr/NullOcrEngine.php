<?php

namespace App\Services\Ocr;

use App\Contracts\OcrEngine;

class NullOcrEngine implements OcrEngine
{
    public function name(): string
    {
        return 'none';
    }

    public function extractText(string $absolutePath, ?string $language = null): ?string
    {
        return null;
    }
}
