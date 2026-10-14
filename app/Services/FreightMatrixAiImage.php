<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Decode and re-encode uploaded screenshots; never send original metadata or a remote image URL. */
final class FreightMatrixAiImage
{
    public const MAX_BYTES = 8388608;

    public static function fromBytes(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException('Bitte einen Screenshot bis 8 MB auswählen.', 422);
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Der Screenshot muss eine gültige PNG-, JPG- oder WebP-Datei sein.', 422);
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > 6000 || $height > 6000 || $width * $height > 12000000) {
            throw new RuntimeException('Der Screenshot darf höchstens 6.000 Pixel je Seite und 12 Millionen Pixel insgesamt enthalten. Bitte auf die Matrix zuschneiden.', 422);
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) {
            throw new RuntimeException('Für Screenshots benötigt der Server die PHP-Erweiterung GD. Der Textimport bleibt verfügbar.', 503);
        }
        $limit = ini_parse_quantity((string)ini_get('memory_limit'));
        if ($limit > 0 && memory_get_usage(true) + $width * $height * 10 + strlen($bytes) + 33554432 > $limit) {
            throw new RuntimeException('Der Screenshot ist für den verfügbaren Bildspeicher zu groß. Bitte auf die Matrix zuschneiden.', 422);
        }
        $decoded = @imagecreatefromstring($bytes);
        if ($decoded === false) {
            throw new RuntimeException('Der Screenshot konnte nicht vollständig gelesen werden.', 422);
        }
        imagesavealpha($decoded, true);
        ob_start();
        try {
            if (!imagepng($decoded)) {
                throw new RuntimeException('Der Screenshot konnte nicht vorbereitet werden.', 422);
            }
            $png = (string)ob_get_contents();
        } finally {
            ob_end_clean();
            unset($decoded);
        }
        if (strlen($png) > self::MAX_BYTES) {
            throw new RuntimeException('Der vorbereitete Screenshot ist größer als 8 MB. Bitte auf die Matrix zuschneiden.', 422);
        }
        return ['data_url'=>'data:image/png;base64,'.base64_encode($png), 'width'=>$width, 'height'=>$height, 'sha256'=>hash('sha256', $png)];
    }

    /** OCR text is a reviewable transcription, not a byte-exact reading of the source image. */
    public static function transcribedSource(array $cells): string
    {
        if (!$cells || count($cells) > 15000) {
            throw new RuntimeException('Der Screenshot enthält keine vollständig lesbare Tabelle oder zu viele Zellen.', 422);
        }
        $rows = []; $maxRow = $maxCol = 0;
        foreach ($cells as $cell) {
            if (!is_array($cell) || array_diff(['r','c','t'], array_keys($cell)) || count($cell) !== 3
                || !is_int($cell['r']) || !is_int($cell['c']) || !is_string($cell['t'])
                || $cell['r'] < 1 || $cell['r'] > 2500 || $cell['c'] < 1 || $cell['c'] > 250
                || strlen($cell['t']) > 10000 || !mb_check_encoding($cell['t'], 'UTF-8')
                || isset($rows[$cell['r']][$cell['c']])) {
                throw new RuntimeException('Die Bildabschrift enthält ungültige oder doppelte Zellkoordinaten.', 422);
            }
            $rows[$cell['r']][$cell['c']] = $cell['t'];
            $maxRow = max($maxRow, $cell['r']); $maxCol = max($maxCol, $cell['c']);
        }
        $stream = fopen('php://temp', 'w+');
        try {
            for ($r = 1; $r <= $maxRow; $r++) {
                $row = [];
                for ($c = 1; $c <= $maxCol; $c++) { $row[] = $rows[$r][$c] ?? ''; }
                fputcsv($stream, $row, "\t", '"', '', "\n");
                if (ftell($stream) > 1048576) { throw new RuntimeException('Die Bildabschrift überschreitet 1 MB.', 422); }
            }
            rewind($stream);
            return (string)stream_get_contents($stream);
        } finally { fclose($stream); }
    }
}
