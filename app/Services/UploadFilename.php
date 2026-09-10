<?php
declare(strict_types=1);

namespace App\Services;

final class UploadFilename
{
    /** A portable filename, independent of the server locale and intl extension. */
    public static function normalize(string $filename, string $fallback = 'dokument', int $maxLength = 200): string
    {
        $clean = static function (string $value): string {
            $value = basename(str_replace('\\', '/', $value));
            $value = strtr($value, [
                'ä'=>'ae', 'ö'=>'oe', 'ü'=>'ue', 'Ä'=>'Ae', 'Ö'=>'Oe', 'Ü'=>'Ue', 'ß'=>'ss', 'ẞ'=>'SS',
                // macOS uploads can contain a letter followed by a combining diaeresis.
                "a\u{0308}"=>'ae', "o\u{0308}"=>'oe', "u\u{0308}"=>'ue',
                "A\u{0308}"=>'Ae', "O\u{0308}"=>'Oe', "U\u{0308}"=>'Ue',
            ]);
            return trim((string)preg_replace('/[^A-Za-z0-9._-]+/', '_', $value), '._-');
        };
        $name = $clean($filename);
        if ($name === '') {
            $name = $clean($fallback);
            if ($name === '') { $name = 'dokument'; }
        }
        $maxLength = max(32, min(200, $maxLength));
        if (strlen($name) <= $maxLength) { return $name; }

        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $suffix = $extension !== '' && strlen($extension) < $maxLength - 1 ? '.'.$extension : '';
        return rtrim(substr($name, 0, $maxLength - strlen($suffix)), '._-').$suffix;
    }
}
