<?php
declare(strict_types=1);

namespace App\Services;


final class PersonNameService
{
    /** Compact display in first-name / last-name order, including admin labels. */
    public static function initials(string $name): string {
        $name = trim($name);
        if ($name === '') { return '—'; }
        if (str_contains($name, ',')) {
            [$lastName, $firstName] = array_map('trim', explode(',', $name, 2));
        } else {
            $parts = self::parts($name);
            $firstName = $parts['first_name'];
            $lastName = $parts['last_name'];
        }
        return mb_strtoupper(mb_substr($firstName, 0, 1, 'UTF-8').mb_substr($lastName, 0, 1, 'UTF-8'), 'UTF-8') ?: '—';
    }

    public static function parts(string $name): array {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        if ($name === '') { return ['first_name'=>'', 'last_name'=>'']; }
        $parts = explode(' ', $name);
        if (count($parts) === 1) { return ['first_name'=>$name, 'last_name'=>'']; }
        $lastName = array_pop($parts);
        return ['first_name'=>trim(implode(' ', $parts)), 'last_name'=>trim((string)$lastName)];
    }

    public static function display(string $firstName, string $lastName, string $fallback = ''): string {
        $name = trim(preg_replace('/\s+/', ' ', trim($firstName).' '.trim($lastName)) ?? '');
        $fallback = trim(preg_replace('/\s+/', ' ', $fallback) ?? $fallback);
        return $name !== '' ? $name : $fallback;
    }

    public static function admin(array $row, string $fallbackKey = 'name'): string {
        // Funktionspostfach (Nutzerauftrag 19.11.2026): Bezeichnung statt Personenname.
        if (self::isFunctionMailbox($row)) { return self::functionMailboxLabel($row); }
        $firstName = trim((string)($row['first_name'] ?? ''));
        $lastName = trim((string)($row['last_name'] ?? ''));
        $fallback = trim((string)($row[$fallbackKey] ?? $row['name'] ?? ''));
        if ($firstName === '' && $lastName === '' && $fallback !== '') {
            // Already formatted labels and mail addresses must not be split again.
            if (str_contains($fallback, ',') || filter_var($fallback, FILTER_VALIDATE_EMAIL)) { return $fallback; }
            $parts = \App\Services\PersonNameService::parts($fallback);
            $firstName = $parts['first_name'];
            $lastName = $parts['last_name'];
        }
        if ($lastName !== '' && $firstName !== '') { return $lastName.', '.$firstName; }
        if ($lastName !== '') { return $lastName; }
        if ($firstName !== '') { return $firstName; }
        return $fallback;
    }

    /** Display only: stored names and names used in correspondence stay untouched. */
    public static function listLabel(array $row): string {
        if (self::isFunctionMailbox($row)) { return self::functionMailboxLabel($row); }
        $role = (string)($row['contact_role_code'] ?? $row['role_code'] ?? '');
        $name = in_array($role, ['mailbox', 'booking_mailbox'], true)
            ? trim((string)($row['name'] ?? '')) : self::admin($row);
        if ($name === '') { return trim((string)($row['email'] ?? $row['username'] ?? '')); }
        $title = trim((string)($row['title'] ?? ''));
        $suffix = $title !== '' ? ' ('.$title.')' : '';
        return $suffix !== '' && !str_ends_with($name, $suffix) ? $name.$suffix : $name;
    }

    /** Funktionspostfach (Kunden-Ansprechpartner, Migration 522); CustomerContactFunctionMailbox nutzt dieselbe Regel. */
    public static function isFunctionMailbox(array $row): bool {
        return (int)($row['is_function_mailbox'] ?? 0) === 1;
    }

    /** Bezeichnung des Funktionspostfachs, sonst E-Mail. */
    public static function functionMailboxLabel(array $row): string {
        $label = trim((string)($row['function_label'] ?? ''));
        return $label !== '' ? $label : trim((string)($row['email'] ?? ''));
    }

    /** Alphabetical display order; IDs, keys, metadata and selections are preserved. */
    public static function sorted(array $rows): array {
        $labels = [];
        foreach ($rows as $key => $row) { $labels[$key] = self::listLabel($row); }
        uksort($rows, static fn($left, $right): int => self::compareLabels($labels[$left], $labels[$right]));
        return $rows;
    }

    public static function compareLabels(string $a, string $b): int {
        static $collator = false;
        if ($collator === false) {
            $collator = class_exists(\Collator::class) ? new \Collator('de_AT') : null;
            if ($collator) { $collator->setStrength(\Collator::PRIMARY); }
        }
        if ($a === '' || $b === '') { return ($a === '') <=> ($b === ''); }
        return $collator ? (int)$collator->compare($a, $b) : strnatcmp(self::sortKey($a), self::sortKey($b));
    }

    /** Prepare a copy for list/dropdown rendering, never for persistence. */
    public static function forList(array $rows): array {
        $rows = self::sorted($rows);
        foreach ($rows as &$row) { $row['name'] = self::listLabel($row); }
        unset($row);
        return $rows;
    }

    private static function sortKey(string $name): string {
        $name = mb_strtolower($name, 'UTF-8');
        return strtr($name, ['ä'=>'a','ö'=>'o','ü'=>'u','ß'=>'ss','é'=>'e','è'=>'e','ê'=>'e','á'=>'a','à'=>'a','â'=>'a','å'=>'a','ó'=>'o','ò'=>'o','ô'=>'o','ú'=>'u','ù'=>'u','í'=>'i','ì'=>'i','ç'=>'c','ñ'=>'n',"\u{0308}"=>'',"\u{0301}"=>'',"\u{0300}"=>'']);
    }
}
