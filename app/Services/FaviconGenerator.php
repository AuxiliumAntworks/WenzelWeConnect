<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class FaviconGenerator
{
    /** @var array<int,string> */
    private const PNG_FILES = [
        16 => 'favicon-16x16.png',
        32 => 'favicon-32x32.png',
        48 => 'favicon-48x48.png',
        180 => 'apple-touch-icon.png',
        192 => 'icon-192.png',
        512 => 'icon-512.png',
    ];

    public static function generate(string $svgPath, string $publicRoot): void
    {
        if (!class_exists(\Imagick::class)) {
            throw new RuntimeException('PHP-Erweiterung Imagick ist für die automatische SVG-Konvertierung erforderlich.');
        }
        $svg = file_get_contents($svgPath);
        if ($svg === false || $svg === '') {
            throw new RuntimeException('Das bereinigte SVG konnte nicht gelesen werden.');
        }
        if (!is_dir($publicRoot) || !is_writable($publicRoot)) {
            throw new RuntimeException('Das öffentliche Verzeichnis ist für die Icon-Ausgabe nicht beschreibbar.');
        }

        $pngBySize = [];
        foreach (self::PNG_FILES as $size => $filename) {
            $png = self::renderPng($svg, $size);
            self::writeAtomic($publicRoot.'/'.$filename, $png);
            $pngBySize[$size] = $png;
        }
        self::writeAtomic($publicRoot.'/favicon.ico', self::buildIco([
            16 => $pngBySize[16], 32 => $pngBySize[32], 48 => $pngBySize[48],
        ]));
    }

    private static function renderPng(string $svg, int $size): string
    {
        try {
            $image = new \Imagick();
            $image->setBackgroundColor(new \ImagickPixel('transparent'));
            $image->readImageBlob($svg);
            $image->setIteratorIndex(0);
            $image->setImageBackgroundColor(new \ImagickPixel('transparent'));
            $image->setImageFormat('png32');
            $image->thumbnailImage($size, $size, true, true);
            $canvas = new \Imagick();
            $canvas->newImage($size, $size, new \ImagickPixel('transparent'), 'png32');
            $canvas->compositeImage($image, \Imagick::COMPOSITE_OVER, (int)floor(($size - $image->getImageWidth()) / 2), (int)floor(($size - $image->getImageHeight()) / 2));
            $canvas->stripImage();
            $blob = $canvas->getImageBlob();
            $image->clear();
            $canvas->clear();
        } catch (\Throwable $exception) {
            throw new RuntimeException('SVG konnte nicht in PNG umgewandelt werden: '.$exception->getMessage(), 0, $exception);
        }
        if ($blob === '') {
            throw new RuntimeException('Die PNG-Konvertierung hat eine leere Datei erzeugt.');
        }
        return $blob;
    }

    /** @param array<int,string> $images */
    private static function buildIco(array $images): string
    {
        $header = pack('vvv', 0, 1, count($images));
        $directory = '';
        $payload = '';
        $offset = 6 + count($images) * 16;
        foreach ($images as $size => $png) {
            $dimension = $size >= 256 ? 0 : $size;
            $directory .= pack('CCCCvvVV', $dimension, $dimension, 0, 0, 1, 32, strlen($png), $offset);
            $payload .= $png;
            $offset += strlen($png);
        }
        return $header.$directory.$payload;
    }

    private static function writeAtomic(string $target, string $content): void
    {
        $temporary = $target.'.tmp-'.bin2hex(random_bytes(5));
        if (file_put_contents($temporary, $content, LOCK_EX) !== strlen($content) || !@rename($temporary, $target)) {
            @unlink($temporary);
            throw new RuntimeException('Icon-Datei konnte nicht geschrieben werden: '.basename($target));
        }
        @chmod($target, 0664);
    }
}
