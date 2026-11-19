<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Telefonnummern der Ansprechpartner (Nutzerauftrag 19.11.2026, Translogica-Abgleich):
 * - „international“ = beginnt mit „+“ und Landesvorwahl und enthält genau eine Nummer ohne Text.
 * - Übernahme aus Translogica: nur sichere Änderungen (00 → +, „(0)“ nach der Landesvorwahl entfernen,
 *   Leerzeichen bereinigen). Die Gliederung aus Translogica bleibt. Nicht sicher umwandelbare Nummern
 *   werden unverändert übernommen und gelten als „nicht international“ (ausdrückliche Nutzerentscheidung).
 */
final class ContactPhoneNumber
{
    public static function isInternational(mixed $value): bool
    {
        $value = trim((string)$value);
        if ($value === '' || !preg_match('/^\+[1-9][0-9 \-\/().]*$/', $value)) return false;
        if (substr_count($value, '/') > 1) return false;
        $digits = strlen((string)preg_replace('/\D+/', '', $value));
        return $digits >= 7 && $digits <= 17;
    }

    /** Hinweis am Feld nötig: Nummer vorhanden, aber nicht international. */
    public static function needsHint(mixed $value): bool
    {
        return trim((string)$value) !== '' && !self::isInternational($value);
    }

    /** @return array{value:string,international:bool} */
    public static function fromTranslogica(mixed $raw): array
    {
        $original = trim((string)preg_replace('/\s+/u', ' ', (string)$raw));
        if ($original === '') return ['value' => '', 'international' => false];
        $value = $original;
        if (preg_match('/^00[1-9]/', $value)) $value = '+'.substr($value, 2);
        $value = (string)preg_replace('/^(\+\d{1,3})\s*\(0\)\s*/', '$1 ', $value);
        $value = trim((string)preg_replace('/\s+/', ' ', $value));
        if (self::isInternational($value)) return ['value' => $value, 'international' => true];
        return ['value' => $original, 'international' => false];
    }

    /** Vergleichsschlüssel: nur Ziffern und führendes „+“ (Schreibweise ist keine Abweichung). */
    public static function key(mixed $value): string
    {
        $value = trim((string)$value);
        if (preg_match('/^00[1-9]/', $value)) $value = '+'.substr($value, 2);
        $value = (string)preg_replace('/^(\+\d{1,3})\s*\(0\)/', '$1', $value);
        return (str_starts_with($value, '+') ? '+' : '').preg_replace('/\D+/', '', $value);
    }
}
