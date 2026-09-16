<?php
namespace App\Views;
use Throwable;

final class QrCodeRenderer
{
    public static function dataUri(string $value, int $size = 116): string {
    $value = trim($value);
    if ($value === '') { return ''; }
    try {
        if (!class_exists('Endroid\\QrCode\\QrCode') || !class_exists('Endroid\\QrCode\\Writer\\SvgWriter')) { return ''; }
        $qrCodeClass = 'Endroid\\QrCode\\QrCode';
        $writerClass = 'Endroid\\QrCode\\Writer\\SvgWriter';
        $qrCode = new $qrCodeClass(data: $value, size: max(32, $size), margin: 6);
        $writer = new $writerClass();
        $result = $writer->write($qrCode);
        if (method_exists($result, 'getString')) {
            $svg = $result->getString();
            if (trim($svg) !== '') { return 'data:image/svg+xml;base64,' . base64_encode($svg); }
        }
    } catch (Throwable $e) {}
    return '';
}

}
