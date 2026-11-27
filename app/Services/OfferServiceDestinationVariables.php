<?php
declare(strict_types=1);
namespace App\Services;

/**
 * Nutzerauftrag 25.11.2026: Variablen der Abholadresse aus dem Baustein „Destinationen“ in
 * Leistungsbeschreibungen, z. B. „Ab Werk Österreich bis frei Haus {pickup.zip} {pickup.city}, {pickup.country}“.
 *
 * - Ersetzung erst bei der PDF-Ausgabe; gespeicherte Beschreibungen behalten die Variablen.
 * - Quelle: Destinationen derselben Leistungsgruppe, sonst der einzige Destinationen-Baustein des Angebots.
 * - Fehlt ein in der Beschreibung verwendeter Wert, entfällt die Beschreibung dieser Leistung im PDF.
 * - Land ausgeschrieben; der Ländername kommt vom jeweiligen PDF-Pfad (Wenzel bzw. erfasster Mandantenstand).
 * - Gilt für alle Mandanten; keine Leistungs- oder mandantenspezifischen Sonderwerte.
 */
final class OfferServiceDestinationVariables
{
    /** Variablenname => Feld der Abholadresse. */
    public const FIELDS = ['pickup.zip'=>'zip', 'pickup.city'=>'city', 'pickup.country'=>'country'];
    private const PATTERN = '/\{\{(pickup\.(?:zip|city|country))\}\}|\{(pickup\.(?:zip|city|country))\}/u';

    /** Nicht in Leistungsbeschreibungen angeboten: Seitenumbruch und Unterschriftsgrafiken wirken in der Tabellenzelle nicht. */
    private const EDITOR_EXCLUDED = ['{pdf_pagebreak}', '{mandant_aussendienst_unterschrift:120}', '{mandant_innendienst_unterschrift:60}'];
    private static ?array $editorItems = null;

    /**
     * Variablenauswahl für Leistungsbeschreibungen (Einstellungen und Angebot, Nutzerentscheidung 25.11.2026):
     * Angebotstext-Variablen und Abholadresse. Einmal je Request aufgebaut.
     */
    public static function editorItems(): array
    {
        if (self::$editorItems !== null) return self::$editorItems;
        $items = array_values(array_filter(EditorVariableCatalogService::items('offer-text'),
            static fn(array $item): bool => !in_array($item['token'], self::EDITOR_EXCLUDED, true)));
        foreach (['pickup.zip'=>'PLZ', 'pickup.city'=>'Ort', 'pickup.country'=>'Land (ausgeschrieben)'] as $key => $label) {
            $items[] = ['token'=>'{'.$key.'}', 'label'=>'Abholadresse – '.$label, 'group'=>'Destinationen',
                'description'=>'Abholadresse aus dem Baustein „Destinationen“ derselben Leistungsgruppe (sonst des einzigen Destinationen-Bausteins). Fehlt der Wert, entfällt die Beschreibung im PDF.'];
        }
        return self::$editorItems = $items;
    }

    public static function uses(string $text): bool
    {
        return $text !== '' && str_contains($text, 'pickup.') && preg_match(self::PATTERN, $text) === 1;
    }

    public static function itemsUse(array $items): bool
    {
        foreach ($items as $item) {
            if (is_array($item) && self::uses((string)($item['description'] ?? ''))) return true;
        }
        return false;
    }

    /**
     * Abholadresse für einen Leistungsbaustein: Destinationen derselben Leistungsgruppe,
     * sonst der einzige Destinationen-Baustein des Angebots; andernfalls null.
     *
     * Mehrere Destinationen in derselben Gruppe: der erste in Dokumentreihenfolge (Nutzerentscheidung 25.11.2026).
     *
     * @param callable(array):array $dataOf liefert die Bausteindaten (mit „destinations“) eines Destinationen-Bausteins
     * @param (callable(int):int)|null $parentOf Leistungsgruppe eines Bausteins (0 = keine); Standard: gemeinsame Gruppenzuordnung
     */
    public static function pickupFor(array $blocks, int $serviceBlockId, callable $dataOf, ?callable $parentOf = null): ?array
    {
        $destinations = array_values(array_filter($blocks, static fn($block): bool =>
            is_array($block) && OfferBlockEditorRegistry::kind($block) === 'destination'));
        if (!$destinations) return null;
        $parentOf ??= static fn(int $id): int => (int)(OfferLogisticsContextService::parentForChild($blocks, $id)['id'] ?? 0);
        $chosen = null;
        $parentId = (int)$parentOf($serviceBlockId);
        if ($parentId > 0) {
            foreach ($destinations as $destination) {
                if ((int)$parentOf((int)($destination['id'] ?? 0)) === $parentId) {
                    $chosen = $destination;
                    break;
                }
            }
        }
        if ($chosen === null && count($destinations) === 1) $chosen = $destinations[0];
        if ($chosen === null) return null;
        return OfferDestinationService::normalize($dataOf($chosen))['pickup'];
    }

    /**
     * Ersetzt die Variablen in den Beschreibungen. Nur Beschreibungen mit Variablen werden verändert.
     *
     * @param callable(string):string $countryName ISO-Code => ausgeschriebener Ländername ('' wenn unbekannt)
     */
    public static function resolve(array $items, ?array $pickup, callable $countryName): array
    {
        $values = null;
        foreach ($items as $index => $item) {
            if (!is_array($item)) continue;
            $description = (string)($item['description'] ?? '');
            if (!self::uses($description)) continue;
            $values ??= self::values($pickup, $countryName);
            $items[$index]['description'] = self::resolveText($description, $values);
        }
        return $items;
    }

    /** @return array<string,string> */
    public static function values(?array $pickup, callable $countryName): array
    {
        $values = array_fill_keys(array_keys(self::FIELDS), '');
        if ($pickup === null) return $values;
        foreach (self::FIELDS as $token => $field) {
            $value = trim((string)($pickup[$field] ?? ''));
            $values[$token] = $field === 'country' && $value !== '' ? trim((string)$countryName(strtoupper($value))) : $value;
        }
        return $values;
    }

    private static function resolveText(string $description, array $values): string
    {
        $missing = false;
        $replace = static function (string $text, bool $html) use ($values, &$missing): string {
            return (string)preg_replace_callback(self::PATTERN, static function (array $match) use ($values, $html, &$missing): string {
                $value = $values[$match[1] !== '' ? $match[1] : $match[2]] ?? '';
                if ($value === '') $missing = true;
                return $html ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
            }, $text);
        };
        $trimmed = trim($description);
        if (str_starts_with($trimmed, '{') && preg_match('/^\{\s*"/', $trimmed) === 1) {
            // Editor.js-Inhalt: Werte als HTML-Text in die Textfelder einsetzen, Struktur erhalten.
            $document = json_decode($trimmed, true);
            if (is_array($document)) {
                $walk = static function (mixed $value) use (&$walk, $replace): mixed {
                    if (is_string($value)) return $replace($value, true);
                    if (is_array($value)) { foreach ($value as $key => $child) $value[$key] = $walk($child); }
                    return $value;
                };
                $encoded = json_encode($walk($document), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return $missing || $encoded === false ? '' : $encoded;
            }
        }
        $resolved = $replace($description, false);
        return $missing ? '' : $resolved;
    }
}
