<?php

namespace App\Services\Preservation;

/**
 * Conversion of a file to PDF for preservation (ISO 19005 spirit: one fixed,
 * self-contained, widely readable format). Done on the server with PHP alone,
 * so it works on ordinary shared hosting:
 *  - images (JPEG, PNG, GIF, WebP) become a one-page PDF holding the image;
 *  - plain text (TXT, CSV) in Latin script becomes a paginated PDF.
 * Office files (Word, Excel...) need LibreOffice, which shared hosting lacks:
 * they should be exported to PDF/A from the office suite before capture.
 */
class FormatConverter
{
    public const IMAGE = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public const TEXT = ['txt', 'csv'];

    public static function supports(?string $extension): bool
    {
        $extension = strtolower((string) $extension);

        return in_array($extension, self::IMAGE, true) || in_array($extension, self::TEXT, true);
    }

    /**
     * @return string the PDF bytes
     *
     * @throws ConversionException
     */
    public function toPdf(string $contents, string $extension, string $title): string
    {
        $extension = strtolower($extension);
        if (in_array($extension, self::IMAGE, true)) {
            return $this->imageToPdf($contents, $title);
        }
        if (in_array($extension, self::TEXT, true)) {
            return $this->textToPdf($contents, $title);
        }
        throw new ConversionException(__('This format cannot be converted on the server. Export it to PDF/A from its application, then add it as a new version.'));
    }

    private function imageToPdf(string $contents, string $title): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new ConversionException(__('The GD image extension of PHP is not available on this server.'));
        }
        $image = @imagecreatefromstring($contents);
        if (! $image) {
            throw new ConversionException(__('The image could not be read.'));
        }
        $w = imagesx($image);
        $h = imagesy($image);
        // Flatten transparency on white, then encode as JPEG (DCTDecode in PDF).
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 92);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($canvas);

        // A4 portrait or landscape, 36 pt margins, image scaled to fit.
        [$pw, $ph] = $w > $h ? [842, 595] : [595, 842];
        $scale = min(($pw - 72) / $w, ($ph - 72) / $h, 1.0);
        $dw = round($w * $scale, 2);
        $dh = round($h * $scale, 2);
        $x = round(($pw - $dw) / 2, 2);
        $y = round(($ph - $dh) / 2, 2);
        $content = "q\n$dw 0 0 $dh $x $y cm\n/Im1 Do\nQ\n";

        return $this->assemble([
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pw $ph] /Resources << /XObject << /Im1 4 0 R >> >> /Contents 5 0 R >>",
            "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream",
            '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream',
        ], $title);
    }

    private function textToPdf(string $contents, string $title): string
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }
        $latin = @iconv('UTF-8', 'Windows-1252', $contents);
        if ($latin === false) {
            throw new ConversionException(__('The text contains characters (for example Arabic) that this simple converter cannot draw. Export it to PDF/A from a word processor, then add it as a new version.'));
        }
        $esc = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
        $lines = [];
        foreach (preg_split("/\r\n|\n|\r/", $latin) as $line) {
            $line = str_replace("\t", '    ', $line);
            foreach (explode("\n", wordwrap($line, 100, "\n", true)) as $part) {
                $lines[] = $part;
            }
        }
        $pages = array_chunk($lines ?: [''], 60);

        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '', '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>'];
        $kids = [];
        foreach ($pages as $i => $pageLines) {
            $stream = "BT\n/F1 9 Tf\n40 800 Td\n12.5 TL\n";
            foreach ($pageLines as $l) {
                $stream .= '('.$esc($l).") '\n";
            }
            $stream .= "ET\n";
            $pageNo = count($objects) + 1;
            $kids[] = "$pageNo 0 R";
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($pageNo + 1).' 0 R >>';
            $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $objects[1] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';

        return $this->assemble($objects, $title);
    }

    /** @param array<int,string> $objects */
    private function assemble(array $objects, string $title): string
    {
        $info = count($objects) + 1;
        $t = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], @iconv('UTF-8', 'Windows-1252//TRANSLIT', $title) ?: 'Document');
        $objects[] = '<< /Title ('.$t.') /Producer (EDRMS-Continuum) /CreationDate (D:'.now()->format('YmdHis').') >>';
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R /Info $info 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

        return $pdf;
    }
}
