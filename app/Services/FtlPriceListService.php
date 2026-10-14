<?php
declare(strict_types=1);
namespace App\Services;

/** Offer-owned tariff snapshot. Destination alternatives are never summed. */
final class FtlPriceListService
{
    public const MAX_ROWS = 500;
    public const MAX_SOURCE_BYTES = 200000;

    public static function countries(array $options): array
    {
        $out = [];
        foreach ($options as $code => $label) {
            if (preg_match('/^[A-Z]{2}$/D', (string)$code)) {
                $out[$code] = CountryDisplayService::name((string)$code, $options);
            }
        }
        return $out;
    }

    public static function text(string $source): string
    {
        if (strlen($source) > self::MAX_SOURCE_BYTES) self::fail('Die eingefügte Liste ist zu groß (maximal 200 KB).');
        if (!str_starts_with(ltrim($source), '{')) return $source;
        try { $document = json_decode($source, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { self::fail('Der Editorinhalt ist ungültig.'); }
        if (!is_array($document['blocks'] ?? null)) self::fail('Der Editorinhalt ist ungültig.');
        $lines = [];
        foreach ($document['blocks'] as $block) {
            if (!is_array($block) || !in_array($block['type'] ?? '', ['paragraph', 'header'], true)
                || !is_string($block['data']['text'] ?? null)) {
                self::fail('Für die Preisliste bitte Textzeilen oder Überschriften verwenden.');
            }
            $html = preg_replace('/<br\s*\/?\s*>/i', "\n", $block['data']['text']);
            $lines[] = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return implode("\n", $lines);
    }

    public static function parse(string $source, array $countries): array
    {
        $lines = preg_split('/\R/u', self::text($source));
        $lookup = [];
        foreach (self::countries($countries) as $code => $name) {
            $lookup[mb_strtolower($code)] = $code;
            $lookup[mb_strtolower($name)] = $code;
        }
        $rows = []; $country = ''; $seen = []; $headingHasRow = true;
        foreach ($lines as $i => $line) {
            $line = trim(str_replace(["\u{00A0}", "\u{202F}"], ' ', $line));
            if ($line === '') continue;
            $cells = array_map('trim', preg_split('/\t|\|/u', $line));
            while (count($cells) > 1 && end($cells) === '') array_pop($cells);
            $prefix = 'Zeile '.($i + 1).': ';
            if (preg_match('/\{[^}]*\}/u', $line)) self::fail($prefix.'Bitte Variablen in der Preisliste durch konkrete Länder, Orte und Preise ersetzen.');
            if (count($cells) === 1) {
                $key = mb_strtolower($cells[0]);
                if (!isset($lookup[$key])) self::fail($prefix.'Land nicht erkannt. Ländername oder ISO-Code verwenden.');
                if (!$headingHasRow) self::fail($prefix.'Unter der vorigen Länderüberschrift fehlt eine Preiszeile.');
                $country = $lookup[$key]; $headingHasRow = false;
                continue;
            }
            if (in_array(mb_strtolower($cells[0]), ['land','entladeort','entladestelle','ort'], true)
                && preg_match('/preis|tarif/i', implode(' ', $cells))) continue;
            // Optional separate EUR column from Excel.
            if (count($cells) >= 3 && in_array(mb_strtoupper((string)end($cells)), ['EUR', '€'], true)) array_pop($cells);
            if (count($cells) === 3) {
                $key = mb_strtolower(array_shift($cells));
                if (!isset($lookup[$key])) self::fail($prefix.'Land nicht erkannt.');
                $country = $lookup[$key];
            }
            if (count($cells) !== 2 || $country === '') self::fail($prefix.'Erwartet: Land | Entladeort | Preis oder Entladeort | Preis unter einer Länderüberschrift.');
            [$place, $price] = $cells;
            if ($place === '' || mb_strlen($place) > 250) self::fail($prefix.'Entladeort fehlt oder ist länger als 250 Zeichen.');
            $cents = self::price($price, $prefix);
            $key = $country.'|'.mb_strtolower($place);
            if (isset($seen[$key])) self::fail($prefix.'Entladeort kommt für dieses Land mehrfach vor: '.$place.'.');
            $seen[$key] = true;
            $rows[] = ['country'=>$country, 'country_name'=>CountryDisplayService::name($country, $countries), 'place'=>$place, 'price_cents'=>$cents];
            $headingHasRow = true;
            if (count($rows) > self::MAX_ROWS) self::fail('Maximal 500 Entladestellen pro Baustein.');
        }
        if (!$headingHasRow) self::fail('Unter der letzten Länderüberschrift fehlt eine Preiszeile.');
        return $rows;
    }

    public static function price(string $value, string $prefix = ''): int
    {
        $value = trim(preg_replace('/^(?:EUR|€)\s*|\s*(?:EUR|€)$/iu', '', trim($value)));
        // EUR notation: 1650, 1.650,00, 1 650,00, or 1650.50. Never silently round.
        if (!preg_match('/^(?:\d+|\d{1,3}(?:[. ]\d{3})+)(?:,\d{1,2})?$|^\d+\.\d{1,2}$/D', $value)) {
            self::fail($prefix.'Ungültiger EUR-Preis: '.$value.'. Beispiel: 1.650,00 EUR.');
        }
        if (str_contains($value, ',')) $value = str_replace(',', '.', str_replace(['.', ' '], '', $value));
        elseif (preg_match('/\.\d{1,2}$/D', $value) !== 1) $value = str_replace(['.', ' '], '', $value);
        $parts = explode('.', $value); $euros = (int)$parts[0];
        if (strlen($parts[0]) > 7 || $euros > 9999999) self::fail($prefix.'Der EUR-Preis ist zu groß.');
        return $euros * 100 + (int)str_pad($parts[1] ?? '', 2, '0');
    }

    public static function fromPost(array $post, array $existing, array $countries): array
    {
        if (!isset($post['ftl_price_list_present'])) return self::normalize($existing);
        $source = self::field($post['ftl_price_source'] ?? '', self::MAX_SOURCE_BYTES);
        $loading = trim(self::field($post['ftl_loading_place'] ?? '', 500));
        $rows = self::parse($source, $countries);
        if ($rows && $loading === '') self::fail('Bitte den gemeinsamen Ladeort angeben.');
        return ['loading_place'=>$loading, 'source'=>$source, 'rows'=>$rows];
    }

    public static function normalize(mixed $data): array
    {
        if (!is_array($data)) self::fail('Ungültige Komplettladung-Preisliste.');
        $loading = self::field($data['loading_place'] ?? '', 500);
        $source = self::field($data['source'] ?? '', self::MAX_SOURCE_BYTES);
        $rows = $data['rows'] ?? [];
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > self::MAX_ROWS) self::fail('Ungültige Komplettladung-Preiszeilen.');
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['country'] ?? null) || !preg_match('/^[A-Z]{2}$/D', $row['country'])
                || !is_int($row['price_cents'] ?? null) || $row['price_cents'] < 0 || $row['price_cents'] > 999999999) self::fail('Ungültige Komplettladung-Preiszeile.');
            $name = self::field($row['country_name'] ?? '', 250); $place = self::field($row['place'] ?? '', 1000);
            if (trim($name) === '' || trim($place) === '') self::fail('Land oder Entladeort fehlt in der Komplettladung-Preisliste.');
            $out[] = ['country'=>$row['country'], 'country_name'=>$name, 'place'=>$place, 'price_cents'=>$row['price_cents']];
        }
        return ['loading_place'=>$loading, 'source'=>$source, 'rows'=>$out];
    }

    private static function field(mixed $value, int $limit): string
    {
        if (!is_string($value) || strlen($value) > $limit || !mb_check_encoding($value, 'UTF-8')) self::fail('Ungültiges oder zu langes Feld in der Komplettladung-Preisliste.');
        return $value;
    }

    private static function fail(string $message): never { throw new FtlPriceListValidationException($message); }
}
