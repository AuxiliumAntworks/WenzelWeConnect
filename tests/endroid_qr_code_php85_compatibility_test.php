<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$writerFiles = glob($root.'/vendor/endroid/qr-code/src/Writer/*.php') ?: [];
foreach ($writerFiles as $writerFile) {
    $source = file_get_contents($writerFile);
    if ($source === false) {
        throw new RuntimeException('QR writer source unavailable: '.$writerFile);
    }
    if (preg_match('/(?<!\?)\b(?:LogoInterface|LabelInterface)\s+\$\w+\s*=\s*null/', $source) === 1) {
        throw new RuntimeException('Implicit nullable QR writer parameter remains: '.$writerFile);
    }
}

set_error_handler(
    static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    },
    E_DEPRECATED | E_USER_DEPRECATED
);

try {
    $qrCodeClass = 'Endroid\\QrCode\\QrCode';
    $writerClass = 'Endroid\\QrCode\\Writer\\SvgWriter';
    $qrCode = new $qrCodeClass(data: 'mailto:test@example.com', size: 116, margin: 6);
    $result = (new $writerClass())->write($qrCode);
    if (!method_exists($result, 'getString')
        || !str_contains($result->getString(), '<svg')
        || $qrCode->getSize() !== 116
        || $qrCode->getMargin() !== 6
        || !str_contains($result->getString(), 'width="128px"')) {
        throw new RuntimeException('SVG QR code generation failed');
    }
} finally {
    restore_error_handler();
}

echo "endroid QR code PHP 8.5 compatibility test passed\n";
