<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Reine Vergleichslogik Translogica/WeConnect ↔ VIES für den Translogica-Abgleich (keine Datenbank, kein Netz).
 *
 * Nutzerentscheidungen 19.11.2026 (_docs/translogica-datenmodell.md Nr. 24–27):
 * - In Ländern, deren VIES-Abfrage eine Adresse liefert, ist die VIES-Adresse für die Hauptadresse maßgeblich.
 * - DE und ES liefern über VIES keine Adresse (belegt aus customer_vat_checks); Drittländer sind nicht in VIES.
 * - Schreibweise: Weicht die Translogica-Adresse nur in der Groß-/Kleinschreibung ab, gilt die TL-Schreibweise, sonst VIES.
 * - Schwellwerte in den Einstellungen wartbar (TranslogicaViesThresholds, Startwerte 92/72): ab „same“ gleich (bei
 *   gleicher PLZ), ab „review“ Prüffall, darunter verschieden. Der Testlauf zeigt den Ähnlichkeitswert je Fall.
 */
final class TranslogicaViesMatch
{
    /** VIES liefert für diese Mitgliedstaaten keine Adresse (gespeicherte Prüfungen, Stand 19.11.2026). */
    public const WITHOUT_ADDRESS = ['DE', 'ES'];

    /** Länderkennzeichen der UID im VIES-Format (EL für Griechenland), leer wenn nicht erkennbar. */
    public static function uidCountry(string $uid): string
    {
        $prefix = strtoupper(substr($uid, 0, 2));
        return preg_match('/^[A-Z]{2}$/', $prefix) ? $prefix : '';
    }

    /** Liefert VIES für diese UID voraussichtlich eine Adresse? */
    public static function addressExpected(string $uid): bool
    {
        $country = self::uidCountry($uid);
        if ($country === '' || in_array($country, self::WITHOUT_ADDRESS, true)) {
            return false;
        }
        $iso = $country === 'EL' ? 'GR' : $country;
        return in_array($iso, MonthlyVatCountryPolicyService::EU_COUNTRIES, true);
    }

    /**
     * Zerlegt die VIES-Adresse in Straße, PLZ, Ort und Land.
     *
     * @return array{ok:bool,fields:array{street:string,zip:string,city:string,country_code:string},error:string}
     */
    public static function parse(string $viesAddress, string $uid): array
    {
        $country = self::uidCountry($uid);
        $hint = $country === 'EL' ? 'GR' : $country;
        $parsed = ShippingnetAddressFormatService::text($viesAddress, $hint);
        $fields = $parsed['fields'] ?? null;
        $error = (string)($parsed['error'] ?? '');
        if (!is_array($fields) || $error !== '' || trim((string)$fields['street']) === '' || (trim((string)$fields['zip']) === '' && trim((string)$fields['city']) === '')) {
            return ['ok' => false, 'fields' => ['street' => '', 'zip' => '', 'city' => '', 'country_code' => $hint], 'error' => $error !== '' ? $error : 'Adressformat nicht eindeutig erkannt.'];
        }
        return [
            'ok' => true,
            'fields' => [
                'street' => (string)$fields['street'],
                'zip' => (string)$fields['zip'],
                'city' => (string)$fields['city'],
                'country_code' => (string)($fields['country_code'] !== '' ? $fields['country_code'] : $hint),
            ],
            'error' => '',
        ];
    }

    /**
     * Ähnlichkeit 0–100 zweier Adressen (gleiche Logik wie die UID-Prüfung). Akzent-Unterschiede sind keine Abweichung
     * (Nutzer 19.11.2026): zusätzlich akzentfrei gerechnet, der höhere Wert gilt. VatComparisonService bleibt unverändert.
     */
    public static function score(array $a, array $b): int
    {
        $lineA = self::line($a);
        $lineB = self::line($b);
        $score = VatComparisonService::compareScore(VatComparisonService::compareNormalizeAddress($lineA), VatComparisonService::compareNormalizeAddress($lineB));
        $foldedA = self::fold($lineA);
        $foldedB = self::fold($lineB);
        if ($score < 100 && ($foldedA !== $lineA || $foldedB !== $lineB)) {
            $score = max($score, VatComparisonService::compareScore(VatComparisonService::compareNormalizeAddress($foldedA), VatComparisonService::compareNormalizeAddress($foldedB)));
        }
        return $score;
    }

    /**
     * Einstufung zweier Adressen: 'same' (gleicher Ort und Straße normalisiert gleich oder Ähnlichkeit ab „same“),
     * 'review' (Ähnlichkeit ab „review“, sonst nicht gleich) oder 'different'.
     *
     * @param array{same:int,review:int}|null $thresholds null = Startwerte
     */
    public static function classify(array $a, array $b, ?array $thresholds = null): string
    {
        $thresholds ??= ['same' => TranslogicaViesThresholds::DEFAULT_SAME, 'review' => TranslogicaViesThresholds::DEFAULT_REVIEW];
        $samePlace = self::samePlace($a, $b);
        if ($samePlace && self::key((string)($a['street'] ?? '')) !== '' && self::keysEqual((string)($a['street'] ?? ''), (string)($b['street'] ?? ''))) {
            return 'same';
        }
        $score = self::score($a, $b);
        // Die Ähnlichkeit der UID-Prüfung übergeht einstellige Zahlen („Hofer Straße 1“ = „Hofer Straße 6“: 100 %).
        // Abweichende Hausnummern gelten deshalb nie als gleich, höchstens als Prüffall.
        if ($samePlace && $score >= (int)$thresholds['same'] && self::numbers($a) === self::numbers($b)) {
            return 'same';
        }
        return $score >= (int)$thresholds['review'] ? 'review' : 'different';
    }

    /** Gleiche Adresse nach classify(). */
    public static function same(array $a, array $b, ?array $thresholds = null): bool
    {
        return self::classify($a, $b, $thresholds) === 'same';
    }

    /** Gleicher Ort: PLZ stimmt überein (auch mit Zusatz wie „3194AR“), ohne PLZ der Ort. */
    public static function samePlace(array $a, array $b): bool
    {
        $zipA = self::key((string)($a['zip'] ?? ''));
        $zipB = self::key((string)($b['zip'] ?? ''));
        if ($zipA !== '' && $zipB !== '') {
            return str_starts_with($zipA, $zipB) || str_starts_with($zipB, $zipA);
        }
        // Ort in beiden Schreibweisen der Umlaute vergleichen („München“ = „Muenchen“ = „Munchen“).
        foreach ([[self::key((string)($a['city'] ?? '')), self::key((string)($b['city'] ?? ''))], [self::keyFolded((string)($a['city'] ?? '')), self::keyFolded((string)($b['city'] ?? ''))]] as [$cityA, $cityB]) {
            if ($cityA !== '' && $cityB !== '' && (str_contains($cityA, $cityB) || str_contains($cityB, $cityA))) return true;
        }
        return false;
    }

    /** Unterscheiden sich die Adressen ausschließlich in der Groß-/Kleinschreibung (oder gar nicht)? */
    public static function caseOnly(array $a, array $b): bool
    {
        foreach (['street', 'zip', 'city'] as $field) {
            if (mb_strtolower(TranslogicaSyncComparison::text($a[$field] ?? ''), 'UTF-8') !== mb_strtolower(TranslogicaSyncComparison::text($b[$field] ?? ''), 'UTF-8')) {
                return false;
            }
        }
        return true;
    }

    /**
     * Zieladresse für ein bestehendes Unternehmen bei vorhandener VIES-Adresse, feldweise (Nutzerentscheidungen 19.11.2026,
     * Regel „Schreibweise VIES + Auffüllen“, Beispiel TL 210414):
     * - Unterscheidet sich der WeConnect-Wert nur in der Groß-/Kleinschreibung von VIES, bleibt der WeConnect-Wert
     *   („Oberwart“ wird nicht zu „OBERWART“).
     * - Italien: Hängt VIES die Provinz an den Ort an („Milano Mi“, „Ora .Auer. Bz“), wird der VIES-Ort nicht übernommen;
     *   der Ort bleibt der WeConnect-Wert.
     * - Sonst gilt der VIES-Wert (auch bei abweichender Schreibweise wie „Str 9“ → „Straße 9“).
     *
     * @param array<string,mixed> $current WeConnect-Hauptadresse (street, zip, city, country_code)
     * @param array{street:string,zip:string,city:string,country_code:string} $vies
     * @return array{street:string,zip:string,city:string,country_code:string}
     */
    public static function target(array $current, array $vies): array
    {
        $target = $vies;
        foreach (['street', 'zip', 'city'] as $field) {
            $own = TranslogicaSyncComparison::text($current[$field] ?? '');
            $other = TranslogicaSyncComparison::text($vies[$field] ?? '');
            if ($own === '') {
                continue;
            }
            if ($field === 'city' && self::hasProvinceSuffix($other, (string)($vies['country_code'] ?? ''))) {
                $target[$field] = $own;
            } elseif (mb_strtolower($own, 'UTF-8') === mb_strtolower($other, 'UTF-8')) {
                $target[$field] = $own;
            }
        }
        return $target;
    }

    /** Italienischer VIES-Ort mit angehängter Provinz (zwei Buchstaben, auch in Klammern), z. B. „Brescia Bs“. */
    public static function hasProvinceSuffix(string $city, string $countryCode): bool
    {
        return strtoupper(trim($countryCode)) === 'IT' && preg_match('/\S\s+\(?\p{L}{2}\)?$/u', trim($city)) === 1;
    }

    /** Hausnummern der Straße (Zahlenfolgen ohne führende Nullen), z. B. „1a/401“ → [1, 401]. */
    private static function numbers(array $address): array
    {
        preg_match_all('/\d+/', (string)($address['street'] ?? ''), $m);
        return array_map(static fn(string $n): string => ltrim($n, '0') === '' ? '0' : ltrim($n, '0'), $m[0]);
    }

    /** Einzeilige Darstellung „Straße, PLZ Ort“. */
    public static function line(array $address): string
    {
        $place = trim(((string)($address['zip'] ?? '')).' '.((string)($address['city'] ?? '')));
        return trim(implode(', ', array_filter([(string)($address['street'] ?? ''), $place], static fn(string $v): bool => $v !== '')));
    }

    /**
     * Vergleichsschlüssel: Kleinschreibung, Umlaute/ß, „Straße/Str.“, ohne Satzzeichen, ohne führende Nullen in Zahlen.
     * Akzente (z. B. „Đ“, „č“, „é“) zählen nicht (Nutzer 19.11.2026); deutsche Umlaute werden hier zu „ae/oe/ue“.
     */
    public static function key(string $value): string
    {
        $value = mb_strtolower(TranslogicaSyncComparison::text($value), 'UTF-8');
        $value = self::fold(strtr($value, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']));
        $value = str_replace(['strasse', 'str.'], 'str', $value);
        $value = (string)preg_replace_callback('/\d+/', static fn(array $m): string => ltrim($m[0], '0') === '' ? '0' : ltrim($m[0], '0'), $value);
        return (string)preg_replace('/[^\p{L}\p{N}]/u', '', $value);
    }

    /** Wie key(), aber Umlaute zum Grundbuchstaben („ü“ → „u“), für Schreibweisen ohne Umlaut. */
    public static function keyFolded(string $value): string
    {
        return self::key(self::fold(mb_strtolower(TranslogicaSyncComparison::text($value), 'UTF-8')));
    }

    /** Gleich ohne Groß-/Kleinschreibung, Akzente und „Straße/Str.“; Umlaute als „ae“ oder als Grundbuchstabe. */
    public static function keysEqual(string $a, string $b): bool
    {
        return self::key($a) === self::key($b) || self::keyFolded($a) === self::keyFolded($b);
    }

    /** Diakritische Zeichen entfernen („Tuđmana“ → „Tudmana“, „Poličnik“ → „Policnik“); ß bleibt „ss“. */
    public static function fold(string $value): string
    {
        $value = strtr($value, ['ß' => 'ss', 'ẞ' => 'SS', 'đ' => 'd', 'Đ' => 'D', 'ð' => 'd', 'Ð' => 'D', 'ł' => 'l', 'Ł' => 'L', 'ø' => 'o', 'Ø' => 'O',
            'æ' => 'ae', 'Æ' => 'AE', 'œ' => 'oe', 'Œ' => 'OE', 'þ' => 'th', 'Þ' => 'TH', 'ı' => 'i', 'ħ' => 'h', 'Ħ' => 'H', 'ŧ' => 't', 'Ŧ' => 'T']);
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($value, \Normalizer::FORM_D);
            if (is_string($decomposed)) return (string)preg_replace('/\p{Mn}+/u', '', $decomposed);
        }
        return self::foldWithoutIntl($value);
    }

    /** Ersatz ohne intl: gängige lateinische Buchstaben mit Akzent (aus Unicode-NFD erzeugt). */
    private static function foldWithoutIntl(string $value): string
    {
        return strtr($value, ['à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c', 'ĉ' => 'c', 'ċ' => 'c', 'č' => 'c', 'ď' => 'd', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ĕ' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e', 'ĝ' => 'g', 'ğ' => 'g', 'ġ' => 'g', 'ģ' => 'g', 'ĥ' => 'h', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ĩ' => 'i', 'ī' => 'i', 'ĭ' => 'i', 'į' => 'i', 'ĵ' => 'j', 'ķ' => 'k', 'ĺ' => 'l', 'ļ' => 'l', 'ľ' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ņ' => 'n', 'ň' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ō' => 'o', 'ŏ' => 'o', 'ő' => 'o', 'ŕ' => 'r', 'ŗ' => 'r', 'ř' => 'r', 'ś' => 's', 'ŝ' => 's', 'ş' => 's', 'š' => 's', 'ţ' => 't', 'ť' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ũ' => 'u', 'ū' => 'u', 'ŭ' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u', 'ŵ' => 'w', 'ý' => 'y', 'ÿ' => 'y', 'ŷ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z', 'ș' => 's', 'ț' => 't', 'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Ā' => 'A', 'Ă' => 'A', 'Ą' => 'A', 'Ç' => 'C', 'Ć' => 'C', 'Ĉ' => 'C', 'Ċ' => 'C', 'Č' => 'C', 'Ď' => 'D', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ē' => 'E', 'Ĕ' => 'E', 'Ė' => 'E', 'Ę' => 'E', 'Ě' => 'E', 'Ĝ' => 'G', 'Ğ' => 'G', 'Ġ' => 'G', 'Ģ' => 'G', 'Ĥ' => 'H', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ĩ' => 'I', 'Ī' => 'I', 'Ĭ' => 'I', 'Į' => 'I', 'Ĵ' => 'J', 'Ķ' => 'K', 'Ĺ' => 'L', 'Ļ' => 'L', 'Ľ' => 'L', 'Ñ' => 'N', 'Ń' => 'N', 'Ņ' => 'N', 'Ň' => 'N', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ō' => 'O', 'Ŏ' => 'O', 'Ő' => 'O', 'Ŕ' => 'R', 'Ŗ' => 'R', 'Ř' => 'R', 'Ś' => 'S', 'Ŝ' => 'S', 'Ş' => 'S', 'Š' => 'S', 'Ţ' => 'T', 'Ť' => 'T', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ũ' => 'U', 'Ū' => 'U', 'Ŭ' => 'U', 'Ů' => 'U', 'Ű' => 'U', 'Ų' => 'U', 'Ŵ' => 'W', 'Ý' => 'Y', 'Ÿ' => 'Y', 'Ŷ' => 'Y', 'Ź' => 'Z', 'Ż' => 'Z', 'Ž' => 'Z', 'Ș' => 'S', 'Ț' => 'T', 'İ' => 'I']);
    }
}
