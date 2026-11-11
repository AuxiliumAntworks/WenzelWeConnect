<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Angebotsweise Auswahl, ob die Funktion der Personen in Einleitung, Signatur bzw.
 * Kontaktbaustein (Abschnitt „Ansprechpartner“) des PDFs angedruckt wird.
 * Gespeichert unter KEY in offers.contact_pdf_roles_json. Fehlt der Schlüssel oder
 * ein Bereich, bleibt das bisherige Verhalten (Funktion angedruckt) erhalten.
 */
final class OfferContactFunctionPdfService
{
    public const KEY = 'function_display';
    public const AREAS = ['intro' => 'Funktion in der Einleitung', 'signature' => 'Funktion in der Signatur', 'contact' => 'Funktion im Kontaktbaustein'];
    public const DEFAULTS = ['intro' => true, 'signature' => true, 'contact' => true];

    /** @return array{intro:bool,signature:bool,contact:bool}|null null = keine ausdrückliche Auswahl gespeichert */
    public static function fromJson(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') return null;
        if (!is_string($raw)) throw new DomainException('Ungültige Auswahl der Personenfunktion im PDF.');
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !array_key_exists(self::KEY, $decoded)) return null;
        return self::normalize($decoded[self::KEY]);
    }

    /** @return array{intro:bool,signature:bool,contact:bool} */
    public static function normalize(mixed $state): array
    {
        if (!is_array($state)) throw new DomainException('Ungültige Auswahl der Personenfunktion im PDF.');
        $values = self::DEFAULTS;
        foreach ($state as $area => $value) {
            if (!array_key_exists($area, self::DEFAULTS) || !is_bool($value)) throw new DomainException('Ungültige Auswahl der Personenfunktion im PDF.');
            $values[$area] = $value;
        }
        return $values;
    }

    public static function stored(PDO $pdo, int $offerId): ?array
    {
        if ($offerId < 1 || !DatabaseSchema::hasColumn($pdo, 'offers', 'contact_pdf_roles_json')) return null;
        $q = $pdo->prepare('SELECT contact_pdf_roles_json FROM offers WHERE id=?');
        $q->execute([$offerId]);
        return self::fromJson($q->fetchColumn() ?: null);
    }

    /** @return array{intro:bool,signature:bool,contact:bool} */
    public static function forOffer(PDO $pdo, int $offerId): array
    {
        return self::stored($pdo, $offerId) ?? self::DEFAULTS;
    }

    /**
     * Für PDF-Renderer: nutzt die bereits geladene bzw. erfasste Angebotszeile;
     * nur wenn die Spalte darin fehlt, wird sie gezielt nachgeladen.
     * @return array{intro:bool,signature:bool,contact:bool}
     */
    public static function fromOffer(array $offer): array
    {
        if (array_key_exists('contact_pdf_roles_json', $offer)) return self::fromJson($offer['contact_pdf_roles_json']) ?? self::DEFAULTS;
        $pdo = Database::optionalPdo();
        return $pdo !== null ? self::forOffer($pdo, (int)($offer['id'] ?? 0)) : self::DEFAULTS;
    }

    /** Liefert den zu speichernden Stand; ohne Formularfeld bleibt der bisherige Stand erhalten. */
    public static function fromPost(PDO $pdo, int $offerId, array $post): ?array
    {
        $previous = self::stored($pdo, $offerId);
        if (!isset($post['offer_contact_function_present'])) return $previous;
        $posted = is_array($post['offer_contact_function'] ?? null) ? $post['offer_contact_function'] : [];
        $values = [];
        foreach (array_keys(self::DEFAULTS) as $area) {
            $values[$area] = isset($posted[$area]) && is_scalar($posted[$area]) && !empty($posted[$area]);
        }
        // Unveränderter Standard ohne bisherige Auswahl wird nicht gespeichert.
        return ($previous === null && $values === self::DEFAULTS) ? null : $values;
    }

    /** Funktions-Variablen von Innendienst/Kundenbetreuer in allen Schreibweisen ({…}, {{…}}, mandant_/wenzel_). */
    private const FUNCTION_VARIABLE = '\{\{?(?:mandant|wenzel)_(?:innendienst|aussendienst)_funktion\}\}?';

    public static function containsFunctionVariable(string $content): bool
    {
        return str_contains($content, '_funktion') && preg_match('~'.self::FUNCTION_VARIABLE.'~', EditorVariableTokenService::joinFormattingRuns($content)) === 1;
    }

    /**
     * PDF-Text bei abgewählter „Funktion in der Signatur“: Zeilen bzw. Absätze, die nur aus
     * Funktions-Variablen bestehen, entfallen; sonst wird nur der Variablenwert leer.
     */
    public static function removeFunctionVariables(string $content): string
    {
        if (!str_contains($content, '_funktion')) return $content;
        $trimmed = trim($content);
        if (str_starts_with($trimmed, '{') && preg_match('/^\{\s*"/', $trimmed)) {
            $document = json_decode($content, true);
            if (!is_array($document) || !is_array($document['blocks'] ?? null)) return $content;
            $changed = false;
            $blocks = [];
            foreach ($document['blocks'] as $block) {
                if (is_array($block) && in_array($block['type'] ?? '', ['paragraph', 'header'], true) && is_string($block['data']['text'] ?? null)) {
                    $text = self::removeFromLines($block['data']['text'], '~(<br\s*/?>)~i');
                    if ($text !== $block['data']['text']) $changed = true;
                    if ($text === null) continue;
                    $block['data']['text'] = $text;
                } else {
                    $replaced = self::replaceRecursive($block);
                    if ($replaced !== $block) { $changed = true; $block = $replaced; }
                }
                $blocks[] = $block;
            }
            if (!$changed) return $content;
            $document['blocks'] = $blocks;
            return json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $content;
        }
        return self::removeFromLines($content, '~(\r?\n)~') ?? '';
    }

    /** null = alle Zeilen bestanden nur aus Funktions-Variablen. */
    private static function removeFromLines(string $original, string $separator): ?string
    {
        $text = EditorVariableTokenService::joinFormattingRuns($original);
        if (!preg_match('~'.self::FUNCTION_VARIABLE.'~', $text)) return $original;
        $parts = preg_split($separator, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $kept = [];
        for ($i = 0; $i < count($parts); $i += 2) {
            $line = $parts[$i];
            $before = $i > 0 ? $parts[$i - 1] : '';
            $hasVariable = preg_match('~'.self::FUNCTION_VARIABLE.'~', $line) === 1;
            $line = preg_replace('~'.self::FUNCTION_VARIABLE.'~', '', $line) ?? $line;
            $rest = trim(str_replace(["\u{00A0}", '&nbsp;'], ' ', strip_tags($line)));
            if ($hasVariable && $rest === '') continue;
            $kept[] = [$before, $line];
        }
        if (!$kept) return null;
        $kept[0][0] = '';
        return implode('', array_map(static fn(array $part): string => $part[0].$part[1], $kept));
    }

    private static function replaceRecursive(mixed $value): mixed
    {
        if (is_string($value)) return preg_replace('~'.self::FUNCTION_VARIABLE.'~', '', EditorVariableTokenService::joinFormattingRuns($value)) ?? $value;
        if (is_array($value)) { foreach ($value as $key => $item) $value[$key] = self::replaceRecursive($item); }
        return $value;
    }

    /**
     * Ansprechpartner des Kontaktbausteins ohne hinterlegte Funktion (function_title),
     * wenn „Funktion im Kontaktbaustein“ abgewählt ist. role_title bleibt erhalten
     * (Nutzerentscheidung 10.11.2026).
     */
    public static function contactBlockPersons(array $persons, array $selection): array
    {
        if (!empty($selection['contact'])) return $persons;
        foreach ($persons as &$person) {
            if (is_array($person) && array_key_exists('function_title', $person)) $person['function_title'] = '';
        }
        unset($person);
        return $persons;
    }

    /** Kontakt ohne Funktionsangaben (für die Einleitung). */
    public static function withoutFunction(?array $contact): ?array
    {
        if ($contact === null) return null;
        $contact['function_title'] = '';
        $contact['role_title'] = '';
        return $contact;
    }

    /** Entfernt Signaturzeilen, die genau der hinterlegten Funktion der Person entsprechen. */
    public static function stripFunctionLines(array $lines, ?array $contact): array
    {
        $titles = [];
        foreach (['function_title', 'role_title'] as $field) {
            $title = trim((string)($contact[$field] ?? ''));
            if ($title !== '') $titles[] = $title;
        }
        if (!$titles) return array_values($lines);
        $result = [];
        foreach ($lines as $line) {
            if (in_array(trim((string)$line), $titles, true)) continue;
            $result[] = $line;
        }
        // Keine doppelten Leerzeilen durch entfernte Zeilen hinterlassen.
        $clean = [];
        foreach ($result as $line) {
            if (trim((string)$line) === '' && ($clean === [] || trim((string)end($clean)) === '')) continue;
            $clean[] = $line;
        }
        while ($clean && trim((string)end($clean)) === '') array_pop($clean);
        return $clean;
    }
}
