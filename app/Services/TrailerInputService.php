<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class TrailerInputService
{
    public static function number(mixed $raw, string $label, float $min, float $max, bool $integer = false): float
    {
        $text = is_scalar($raw) ? str_replace(',', '.', trim((string)$raw)) : '';
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $text)) {
            throw new InvalidArgumentException($label.': Bitte eine gültige Zahl mit höchstens zwei Nachkommastellen eingeben.');
        }
        $value = (float)$text;
        if ($value < $min || $value > $max || ($integer && floor($value) !== $value)) {
            throw new InvalidArgumentException($label.': Erlaubt sind '. $min.' bis '.$max.($integer ? ' (ganze Zahlen).' : '.'));
        }
        return $value;
    }

    public static function text(mixed $raw, string $label, int $max, bool $required = true): string
    {
        $value = is_scalar($raw) ? trim((string)$raw) : '';
        if (($required && $value === '') || mb_strlen($value) > $max) {
            throw new InvalidArgumentException($label.': Bitte '.($required ? '1' : '0').' bis '.$max.' Zeichen eingeben.');
        }
        return $value;
    }

    public static function vehicle(array $raw): array
    {
        $vehicle = [
            'length_cm' => self::number($raw['length_cm'] ?? '', 'Innenlänge (cm)', 20, 2000),
            'width_cm' => self::number($raw['width_cm'] ?? '', 'Innenbreite (cm)', 20, 400),
            'height_cm' => self::number($raw['height_cm'] ?? '', 'Innenhöhe (cm)', 20, 500),
            'payload_kg' => self::number($raw['payload_kg'] ?? '', 'Verfügbare Nutzlast (kg)', 0, 100000),
            'rear_height_cm' => self::number($raw['rear_height_cm'] ?? '', 'Hecköffnung Höhe (cm)', 0, 500),
            'rear_width_cm' => self::number($raw['rear_width_cm'] ?? '', 'Hecköffnung Breite (cm)', 0, 400),
            'side_height_cm' => self::number($raw['side_height_cm'] ?? '', 'Seitenöffnung Höhe (cm)', 0, 500),
            'side_width_cm' => self::number($raw['side_width_cm'] ?? '', 'Seitenöffnung Breite (cm)', 0, 2000),
        ];
        return $vehicle + TrailerSecuringProfileService::normalize($raw, $vehicle['length_cm']);
    }
}
