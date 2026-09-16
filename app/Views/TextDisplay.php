<?php
namespace App\Views;
use Throwable;

final class TextDisplay
{
    public static function decode(?string $value): string
    {
        return html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function truncated(?string $value, int $limit = 30, string $fallback = '—'): string
    {
        $text = trim(\App\Views\TextDisplay::decode($value));
        if ($text === '') {
            return e($fallback);
        }

        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return e($text);
        }

        $short = mb_substr($text, 0, max(1, $limit - 1), 'UTF-8') . '…';
        return '<span title="' . e($text) . '" uk-tooltip>' . e($short) . '</span>';
    }

    public static function euro(float $value): string {
    return number_format($value, 2, ',', '.') . ' EUR';
}

    public static function price(float $value): string {
    return number_format($value, 2, ',', '.');
}

    public static function yesNo(mixed $value): string { return ((string)$value === '1' || $value === 1 || $value === true || (string)$value === 'yes') ? 'Ja' : 'Nein'; }

}
