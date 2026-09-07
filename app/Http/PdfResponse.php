<?php
declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class PdfResponse
{
    public static function stream(string $binary, string $filename, bool $inline = true): void {
        // Keine PHP-Warnings/HTML-Ausgaben vor dem PDF erlauben.
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!str_starts_with($binary, '%PDF')) {
            throw new RuntimeException('PDF-Ausgabe ist beschädigt oder enthält keine PDF-Signatur.');
        }
        header_remove();
        header('Content-Type: application/pdf');
        header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.addslashes($filename).'"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: '.strlen($binary));
        echo $binary;
        exit;
    }
}
