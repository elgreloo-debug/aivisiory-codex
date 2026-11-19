<?php
declare(strict_types=1);
/**
 * Test-only PDF text extraction using Poppler's local pdftotext.
 * Never invokes a network service. Fail closed when the binary is unavailable.
 */
final class PdfUnicodeText {
    public static function extract(string $pdf): string {
        if (!str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('PDF_TEXT_INVALID_DOCUMENT');
        }
        $base = tempnam(sys_get_temp_dir(), 'aivisiory_pdf_');
        if ($base === false) throw new RuntimeException('PDF_TEXT_TEMP_UNAVAILABLE');
        $input = $base.'.pdf';
        $output = $base.'.txt';
        try {
            if (!rename($base, $input)) throw new RuntimeException('PDF_TEXT_TEMP_RENAME');
            if (file_put_contents($input, $pdf) !== strlen($pdf)) throw new RuntimeException('PDF_TEXT_WRITE');
            $command = 'pdftotext -enc UTF-8 -layout '.escapeshellarg($input).' '.escapeshellarg($output).' 2>&1';
            $messages = [];
            $status = 0;
            exec($command, $messages, $status);
            if ($status !== 0 || !is_file($output)) {
                throw new RuntimeException('PDF_TEXT_EXTRACTION_FAILED: '.implode(' ', array_slice($messages, 0, 3)));
            }
            $text = file_get_contents($output);
            if (!is_string($text) || $text === '') throw new RuntimeException('PDF_TEXT_EMPTY');
            return $text;
        } finally {
            @unlink($input);
            @unlink($output);
            @unlink($base);
        }
    }
}
