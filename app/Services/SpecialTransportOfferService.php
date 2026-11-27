<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Angebotsbaustein „Projekt- u. Sondertransporte“ (Nutzerauftrag 26.11.2026, Vorlage „Angebot Sonder.docx“).
 *
 * Instanzdaten unter data_json.special_transport:
 *  - transports: Transporte mit Lade-/Entladestelle (Standortname, Straße, PLZ, Ort, Land), Daten,
 *    Genehmigungsdauer, Transportgut (Editor.js) mit Anzahl/Gewicht/Maßen, Preis und Hinweis (Editor.js)
 *  - included / excluded: Punkte „In der Frachtpauschale inkludiert / nicht inkludiert“ als Angebotsstand
 *    (Bezeichnung, Text als Editor.js, Aufpreis in € oder % – nur Anzeige)
 *  - lists_saved: true, sobald die Listen im Angebot gespeichert wurden (danach kein Nachladen aus dem Katalog)
 * Katalog: default_data_json.special_transport.catalog des Bausteins, gepflegt unter Einstellungen →
 * „Projekt- u. Sondertransporte“ (global für alle Mandanten). „enabled“ = Standard (in neuen Bausteinen angehakt).
 * Stand vom 26.11.2026 (Ladestelle als ein Text, Punkte mit text/has_value/value) wird beim Lesen übernommen.
 */
final class SpecialTransportOfferService
{
    public const KEY = 'special_transport';
    public const EDITOR = 'special_transport';
    public const CODE = 'special.transport';
    public const PRICE_LABELS = ['freight' => 'Frachtpreis', 'indication' => 'Preisindikation lt. heutigem Kostenniveau'];
    public const LISTS = ['included' => 'In der Frachtpauschale inkludiert', 'excluded' => 'In der Frachtpauschale nicht inkludiert'];
    /** Bisherige feste Einheiten (Stand 26.11.2026) als Ausgabetexte; Grundlage der Grundwerte der Einheitenliste. */
    public const SURCHARGE_UNITS = ['eur' => '€ {betrag}', 'percent' => '{betrag} %'];
    public const MAX_UNITS = 40;
    public const STOPS = ['loading' => 'Ladestelle', 'unloading' => 'Entladestelle'];
    public const ADDRESS_FIELDS = ['name' => 250, 'street' => 250, 'zip' => 20, 'city' => 120, 'country' => 2];
    public const MAX_TRANSPORTS = 50;
    public const MAX_ITEMS = 80;
    public const MAX_TITLE = 300;
    public const MAX_RICH_TEXT = 50000;
    private const TEXT_FIELDS = ['loading_date' => 120, 'unloading_date' => 120, 'permit_duration' => 120, 'price_note' => 250];
    private const RICH_FIELDS = ['goods' => 'Transportgut', 'notes' => 'Hinweis'];
    private const NUMBER_FIELDS = [
        'quantity' => 'Anzahl', 'weight' => 'Gewicht je Stück', 'length' => 'Länge', 'width' => 'Breite', 'height' => 'Höhe', 'price' => 'Betrag',
    ];

    /** Grundwerte aus „Angebot Sonder.docx“ (Nutzerentscheidung 26.11.2026), Tippfehler korrigiert. */
    public static function defaultCatalog(): array
    {
        $item = static fn(string $code, string $title, string $text = ''): array => [
            'code' => $code, 'title' => $title, 'text' => $text, 'surcharge' => '', 'surcharge_unit' => 'eur', 'enabled' => true,
        ];
        return [
            'included' => [
                $item('special_trailer', 'Transporte auf Spezialaufliegern'),
                $item('cmr_liability', 'Versicherungstransporthaftung bis zu einem Wert von 8,33 SZR/kg nach den Bedingungen der CMR-Konvention'),
                $item('load_securing', 'Sicherung (Befestigung) der Ware auf dem Auflieger (mit Ketten, Spanngurten usw.)'),
                $item('permits', 'Genehmigungen'),
                $item('civil_escort', 'Zivilbegleitung'),
                $item('waiting_time', 'Standzeiten an der Lade-/Entladestelle sowie an der Grenze bis zu 2 Std. frei'),
            ],
            'excluded' => [
                $item('vat', 'MwSt.'),
                $item('loading', 'Verladung / Entladung'),
                $item('delay', 'Verspätung bei der Be-/Entladung, die nicht in unserem Ermessen lag'),
                $item('demurrage', 'Standgeld', 'je angefangene Stunde € …,-- bzw. max. € …,-- je Tag und Fahrzeug'),
                $item('cargo_insurance', 'Zusätzliche Versicherung der Ware bis zum Gesamtwert der Ware (Cargo-Versicherung)'),
                $item('transport_insurance', 'Transportversicherung, falls von Ihnen gewünscht'),
                $item('packaging', 'Vorbereitung und Verpackung der Ware für den Transport (inkl. zusätzlicher Unterleghölzer, Metallkonstruktionen, Schutz der scharfen Kanten der Ware)'),
                $item('weather_protection', 'Für den 100%igen Schutz der Ware vor jeglichen Wetterverhältnissen und Verschmutzungen ist es notwendig, die Ware vorher komplett in PVC-Folie einzuwickeln und erst danach mit einer Überwurfplane zu bedecken.'),
                $item('tarpaulin', 'Bedeckung einer Überwurfplane', '€ …'),
                $item('route_change', 'Änderung der Route durch den Besteller (wie z. B. Entladeort, Verzollung usw.)'),
                $item('traffic_measures', 'Verkehrslenkende Maßnahmen (zusätzliche Arbeiten auf den Trassen, Anhebungen von Drähten, Änderung bzw. Erweiterung der Route wegen Straßenarbeiten, Sperrung, Stau), Statik, Streckenprüfung, TÜV'),
                $item('police_escort', 'Polizeibegleitung und zusätzlich BF4-, BF3-, BF2-Begleitung in Deutschland, insofern es durch die Genehmigung verlangt wird (Polizeikosten werden mit + 5 % Gebühr abgerechnet)'),
                $item('customs', 'Kosten Einfuhr/Ausfuhr, Verzollung, T1, T2, ATA-Dokument, Garantiebezahlung an den Grenzen im Falle eines hohen Warenwertes'),
                $item('port_costs', 'Hafenkosten (Kosten des Hafens, Speditionskosten und Manipulationskosten im Hafen)'),
            ],
            'units' => self::defaultUnits(),
        ];
    }

    /** Grundwerte der Einheitenliste (Nutzerentscheidung 26.11.2026). */
    public static function defaultUnits(): array
    {
        return [
            ['code' => 'eur', 'label' => '€ pauschal', 'text' => '€ {betrag}'],
            ['code' => 'percent', 'label' => '%', 'text' => '{betrag} %'],
            ['code' => 'per_hour_vehicle', 'label' => 'je Std. und Fahrzeug', 'text' => '€ {betrag} je Std. und Fahrzeug'],
            ['code' => 'per_day_vehicle', 'label' => 'je Tag und Fahrzeug', 'text' => '€ {betrag} je Tag und Fahrzeug'],
        ];
    }

    /** Einheitenliste normalisieren; fehlende Liste = Grundwerte. @return list<array{code:string,label:string,text:string}> */
    public static function units(mixed $raw): array
    {
        if (!is_array($raw)) { return self::defaultUnits(); }
        $units = [];
        foreach (array_values($raw) as $row) {
            if (!is_array($row) || count($units) >= self::MAX_UNITS) { continue; }
            $label = is_scalar($row['label'] ?? null) ? mb_substr(trim((string)$row['label']), 0, 120) : '';
            $text = is_scalar($row['text'] ?? null) ? mb_substr(trim((string)$row['text']), 0, 200) : '';
            if ($label === '' && $text === '') { continue; }
            $code = self::slug(is_scalar($row['code'] ?? null) ? (string)$row['code'] : '');
            if ($code === '') { $code = self::slug(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label !== '' ? $label : $text) ?: ''); }
            if ($code === '' || isset($units[$code])) { $code = 'unit_'.(count($units) + 1).'_'.substr(md5($label.$text), 0, 6); }
            $units[$code] = ['code' => $code, 'label' => $label !== '' ? $label : $text, 'text' => $text !== '' ? $text : '{betrag}'];
        }
        return array_values($units);
    }

    /** Ausgabetext einer Einheit (Liste vor gespeicherter Kopie vor den bisherigen festen Einheiten). */
    public static function unitTemplate(array $item, array $units): string
    {
        $code = (string)($item['surcharge_unit'] ?? 'eur');
        foreach ($units as $unit) { if ($unit['code'] === $code) { return $unit['text']; } }
        $stored = trim((string)($item['surcharge_template'] ?? ''));
        return $stored !== '' ? $stored : (self::SURCHARGE_UNITS[$code] ?? self::SURCHARGE_UNITS['eur']);
    }

    public static function emptyTransport(): array
    {
        $transport = [];
        foreach (array_keys(self::STOPS) as $stop) {
            foreach (array_keys(self::ADDRESS_FIELDS) as $field) { $transport[$stop.'_'.$field] = ''; }
        }
        return $transport + [
            'loading_date' => '', 'unloading_date' => '', 'permit_duration' => '', 'quantity' => '', 'goods' => '', 'weight' => '',
            'length' => '', 'width' => '', 'height' => '', 'price_label' => 'freight', 'price' => '', 'price_note' => '', 'notes' => '',
        ];
    }

    public static function emptyItem(bool $custom = false): array
    {
        return ['code' => '', 'title' => '', 'text' => '', 'surcharge' => '', 'surcharge_unit' => 'eur', 'enabled' => true, 'custom' => $custom];
    }

    /** Katalog aus einem gespeicherten Rohwert; fehlender Katalog = Grundwerte, bewusst leerer Katalog bleibt leer. */
    public static function catalog(mixed $raw): array
    {
        if (!is_array($raw)) { return self::defaultCatalog(); }
        $catalog = [];
        foreach (array_keys(self::LISTS) as $list) {
            $catalog[$list] = array_key_exists($list, $raw) ? self::items($raw[$list], false) : self::defaultCatalog()[$list];
        }
        $catalog['units'] = self::units($raw['units'] ?? null);
        return $catalog;
    }

    /** Katalog der Bausteinvorlage (aktueller Bibliotheksstand vor dem Instanzwert). */
    public static function catalogFromBlock(array $block): array
    {
        foreach (['library_default_data_json', 'default_data_json'] as $field) {
            $decoded = json_decode((string)($block[$field] ?? ''), true);
            if (!is_array($decoded)) { continue; }
            $section = is_array($decoded[self::KEY] ?? null) ? $decoded[self::KEY] : [];
            if (array_key_exists('catalog', $section)) { return self::catalog($section['catalog']); }
        }
        return self::defaultCatalog();
    }

    /** Katalog einer Angebotsinstanz: beim Einfügen übernommener Stand, sonst aktueller Bibliotheksstand. */
    public static function catalogForInstance(array $block): array
    {
        $raw = json_decode((string)($block['data_json'] ?? ''), true);
        $section = is_array($raw) && is_array($raw[self::KEY] ?? null) ? $raw[self::KEY] : [];
        return array_key_exists('catalog', $section) ? self::catalog($section['catalog']) : self::catalogFromBlock($block);
    }

    /** Effektive Daten eines Angebotsbausteins aus seinen (Instanz-)Daten. */
    public static function forBlock(array $block, array $data): array
    {
        $raw = is_array($data[self::KEY] ?? null) ? $data[self::KEY] : [];
        $catalog = array_key_exists('catalog', $raw) ? self::catalog($raw['catalog']) : self::catalogFromBlock($block);
        return self::effectiveData($raw, $catalog);
    }

    /**
     * Formularstand nach einem Eingabefehler: gepostete Werte unverändert (nur gekürzt) wieder anzeigen,
     * damit nichts verloren geht und das fehlerhafte Feld sichtbar bleibt.
     */
    public static function formDataFromPost(array $post): array
    {
        $transports = [];
        foreach (array_slice(is_array($post['special_transport_transports'] ?? null) ? array_values($post['special_transport_transports']) : [], 0, self::MAX_TRANSPORTS) as $row) {
            if (!is_array($row)) { continue; }
            $transport = self::emptyTransport();
            foreach (array_keys($transport) as $field) {
                $transport[$field] = is_scalar($row[$field] ?? null) ? mb_substr((string)$row[$field], 0, isset(self::RICH_FIELDS[$field]) ? self::MAX_RICH_TEXT : 250) : '';
            }
            $transport['price_label'] = isset(self::PRICE_LABELS[$transport['price_label']]) ? $transport['price_label'] : 'freight';
            $transports[] = $transport;
        }
        $data = ['transports' => $transports, 'lists_saved' => true];
        foreach (array_keys(self::LISTS) as $list) { $data[$list] = self::rawItems($post['special_transport_'.$list] ?? [], true); }
        return $data;
    }

    /** Katalog-Formularstand nach einem Eingabefehler (Einstellungsseite). */
    public static function catalogFormFromPost(array $post): array
    {
        $raw = is_array($post['special_transport_catalog'] ?? null) ? $post['special_transport_catalog'] : [];
        $catalog = [];
        foreach (array_keys(self::LISTS) as $list) { $catalog[$list] = self::rawItems($raw[$list] ?? [], false); }
        $catalog['units'] = [];
        foreach (is_array($raw['units'] ?? null) ? array_values($raw['units']) : [] as $row) {
            if (!is_array($row)) { continue; }
            $catalog['units'][] = ['code' => is_scalar($row['code'] ?? null) ? (string)$row['code'] : '', 'label' => is_scalar($row['label'] ?? null) ? mb_substr((string)$row['label'], 0, 120) : '', 'text' => is_scalar($row['text'] ?? null) ? mb_substr((string)$row['text'], 0, 200) : ''];
        }
        return $catalog;
    }

    /** Normalisierte Instanzdaten. Ohne gespeicherte Listen gelten die Punkte des Katalogs. */
    public static function effectiveData(mixed $raw, ?array $catalog = null): array
    {
        $raw = is_array($raw) ? $raw : [];
        if (isset($raw[self::KEY]) && is_array($raw[self::KEY])) { $raw = $raw[self::KEY]; }
        $catalog ??= self::catalog($raw['catalog'] ?? null);
        $transports = [];
        foreach (array_slice(is_array($raw['transports'] ?? null) ? array_values($raw['transports']) : [], 0, self::MAX_TRANSPORTS) as $transport) {
            if (is_array($transport)) { $transports[] = self::normalizeTransport($transport); }
        }
        $saved = !empty($raw['lists_saved']);
        // Katalog mitführen, damit ein erneuter Aufruf (z. B. im Renderer) denselben Stand ergibt.
        $data = ['transports' => $transports, 'lists_saved' => $saved, 'catalog' => $catalog];
        foreach (array_keys(self::LISTS) as $list) {
            $items = $saved ? self::items($raw[$list] ?? [], true) : array_map(static fn(array $item): array => $item + ['custom' => false], $catalog[$list]);
            // Ausgabetext der Einheit auflösen: aktuelle Liste, sonst gespeicherte Kopie, sonst bisherige feste Einheit.
            $data[$list] = array_map(static fn(array $item): array => ['surcharge_template' => self::unitTemplate($item, $catalog['units'] ?? self::defaultUnits())] + $item, $items);
        }
        return $data;
    }

    /**
     * Formularwerte übernehmen und prüfen.
     * @throws SpecialTransportValidationException bei ungültigen Zahlen- oder Editorwerten (Feldname im Formular)
     */
    public static function dataFromPost(array $post, array $existing, array $catalog): array
    {
        $current = self::effectiveData($existing, $catalog);
        $transports = [];
        $posted = is_array($post['special_transport_transports'] ?? null) ? array_values($post['special_transport_transports']) : [];
        if (count($posted) > self::MAX_TRANSPORTS) {
            throw new SpecialTransportValidationException('Es sind höchstens '.self::MAX_TRANSPORTS.' Transporte je Baustein möglich.', '');
        }
        foreach ($posted as $index => $row) {
            if (!is_array($row)) { continue; }
            $name = 'special_transport_transports['.$index.']';
            $prefix = 'Transport '.($index + 1).': ';
            foreach (self::NUMBER_FIELDS as $field => $label) {
                $value = is_scalar($row[$field] ?? null) ? trim((string)$row[$field]) : '';
                if ($value !== '' && self::number($value) === null) {
                    throw new SpecialTransportValidationException($prefix.'Bitte bei „'.$label.'“ eine gültige Zahl angeben.', $name.'['.$field.']');
                }
            }
            foreach (self::RICH_FIELDS as $field => $label) { self::assertEditor($row[$field] ?? '', $prefix.'„'.$label.'“ enthält ungültige Editor-Daten.', $name.'['.$field.']'); }
            $transport = self::normalizeTransport($row);
            if (self::hasData($transport)) { $transports[] = $transport; }
        }
        $data = ['transports' => $transports, 'lists_saved' => true];
        foreach (array_keys(self::LISTS) as $list) {
            $field = 'special_transport_'.$list;
            $items = array_key_exists($field, $post) || isset($post['special_transport_present'])
                ? self::validatedItems($post[$field] ?? [], true, $field)
                : $current[$list];
            // Ausgabetext als Kopie im Angebot speichern; spätere Änderungen der Liste ändern gespeicherte Angebote nicht.
            $data[$list] = array_map(static fn(array $item): array => ['surcharge_template' => self::unitTemplate($item, $catalog['units'] ?? self::defaultUnits())] + $item, $items);
        }
        return $data;
    }

    /**
     * Katalog von der Einstellungsseite übernehmen und prüfen.
     * @throws SpecialTransportValidationException bei ungültigem Aufpreis oder Editorwert
     */
    public static function catalogFromPost(array $post): array
    {
        $raw = is_array($post['special_transport_catalog'] ?? null) ? $post['special_transport_catalog'] : [];
        $unitRows = is_array($raw['units'] ?? null) ? $raw['units'] : [];
        if (count($unitRows) > self::MAX_UNITS) { throw new SpecialTransportValidationException('Es sind höchstens '.self::MAX_UNITS.' Einheiten möglich.', ''); }
        $position = 0;
        foreach ($unitRows as $key => $row) {
            $position++;
            if (!is_array($row)) { continue; }
            $label = is_scalar($row['label'] ?? null) ? trim((string)$row['label']) : '';
            $text = is_scalar($row['text'] ?? null) ? trim((string)$row['text']) : '';
            if ($label !== '' && $text === '') {
                throw new SpecialTransportValidationException('Einheit '.$position.': Bitte einen Ausgabetext angeben, z. B. „€ {betrag} je Tag und Fahrzeug“.', 'special_transport_catalog[units]['.$key.'][text]');
            }
        }
        // Ohne Formularmarker (z. B. vor dem Upload geöffnetes Formular) gelten die Grundwerte.
        $catalog = ['units' => isset($post['special_transport_units_present']) ? self::units($unitRows) : self::defaultUnits()];
        if ($catalog['units'] === []) { throw new SpecialTransportValidationException('Bitte mindestens eine Einheit anlegen.', ''); }
        $codes = array_column($catalog['units'], 'code');
        foreach (array_keys(self::LISTS) as $list) {
            $name = 'special_transport_catalog['.$list.']';
            $rows = is_array($raw[$list] ?? null) ? $raw[$list] : [];
            $position = 0;
            foreach ($rows as $key => $row) {
                $position++;
                $unit = is_array($row) && is_scalar($row['surcharge_unit'] ?? null) ? (string)$row['surcharge_unit'] : 'eur';
                if (!in_array($unit, $codes, true)) {
                    throw new SpecialTransportValidationException('Punkt '.$position.': Die gewählte Einheit ist in der Liste nicht mehr vorhanden.', $name.'['.$key.'][surcharge_unit]');
                }
            }
            $catalog[$list] = self::validatedItems($rows, false, $name);
        }
        return ['included' => $catalog['included'], 'excluded' => $catalog['excluded'], 'units' => $catalog['units']];
    }

    public static function hasData(array $transport): bool
    {
        foreach ($transport as $key => $value) {
            if (in_array($key, ['price_label', 'loading_country', 'unloading_country'], true)) { continue; }
            if (isset(self::RICH_FIELDS[$key]) ? editorjs_has_visible_content((string)$value) : trim((string)$value) !== '') { return true; }
        }
        return false;
    }

    /** „Standortname, Straße, PLZ Ort, Land“ (Land ausgeschrieben, globale Länderanzeige). */
    public static function placeLine(array $transport, string $stop): string
    {
        $value = static fn(string $field): string => trim((string)($transport[$stop.'_'.$field] ?? ''));
        $country = $value('country');
        return implode(', ', array_values(array_filter([
            $value('name'), $value('street'), trim($value('zip').' '.$value('city')),
            $country !== '' ? CountryDisplayService::name($country) : '',
        ], static fn(string $part): bool => $part !== '')));
    }

    /**
     * Zusatz zum Transportgut ohne Bezeichnung: Anzahl als Präfix, Gewicht und Maße als Suffix
     * („4 × … je 17 t, L×B×H 20 × 3 × 1,6 m“; leere Teile entfallen).
     * @return array{prefix:string,suffix:string}
     */
    public static function goodsParts(array $transport): array
    {
        $quantity = self::display((string)($transport['quantity'] ?? ''));
        $weight = self::display((string)($transport['weight'] ?? ''));
        $dimensions = array_map(static fn(string $field): string => self::display((string)($transport[$field] ?? '')), ['length', 'width', 'height']);
        $present = array_filter($dimensions, static fn(string $value): bool => $value !== '');
        $dimensionText = $present ? implode('×', array_intersect_key(['L', 'B', 'H'], $present)).' '.implode(' × ', $present).' m' : '';
        return [
            'prefix' => $quantity !== '' ? $quantity.' ×' : '',
            'suffix' => implode(', ', array_filter([$weight !== '' ? 'je '.$weight.' t' : '', $dimensionText], static fn(string $part): bool => $part !== '')),
        ];
    }

    public static function priceLabel(array $transport): string
    {
        return self::PRICE_LABELS[$transport['price_label'] ?? 'freight'] ?? self::PRICE_LABELS['freight'];
    }

    /** Preis als „€ 5.450,00“ (pdf.price). */
    public static function money(string $value): string
    {
        $number = self::number($value);
        return $number === null ? '' : '€ '.number_format((float)$number, 2, ',', '.');
    }

    /** Aufpreis eines Listenpunkts als ganzer Text („€ 115,00 je Tag und Fahrzeug“); leer ohne Aufpreis. */
    public static function surchargeText(array $item): string
    {
        $parts = self::surchargeParts($item);
        return trim($parts['amount'].' '.$parts['unit']);
    }

    /**
     * Aufpreis getrennt in Betrag („€ 115,00“ / „5 %“) und Einheit („je Tag und Fahrzeug“) für das PDF.
     * Ausgabetext mit {betrag}; ohne Platzhalter (z. B. „auf Anfrage“) gilt der Text auch ohne Betrag.
     * @return array{amount:string,unit:string}
     */
    public static function surchargeParts(array $item): array
    {
        $template = trim((string)($item['surcharge_template'] ?? '')) ?: (self::SURCHARGE_UNITS[$item['surcharge_unit'] ?? 'eur'] ?? self::SURCHARGE_UNITS['eur']);
        if (!str_contains($template, '{betrag}')) { return ['amount' => $template, 'unit' => '']; }
        $value = (string)($item['surcharge'] ?? '');
        if ($value === '' || self::number($value) === null) { return ['amount' => '', 'unit' => '']; }
        $percent = (bool)preg_match('/\{betrag\}\s*%/u', $template);
        $formatted = $percent ? self::display($value) : number_format((float)self::number($value), 2, ',', '.');
        preg_match('/^(.*?\{betrag\}\s*%?)(.*)$/su', $template, $match);
        return ['amount' => trim(str_replace('{betrag}', $formatted, $match[1] ?? $template)), 'unit' => trim($match[2] ?? '')];
    }

    /** @return list<array> angehakte Punkte mit Bezeichnung oder Text */
    public static function enabledItems(array $items): array
    {
        return array_values(array_filter($items, static fn(array $item): bool => !empty($item['enabled'])
            && (trim((string)$item['title']) !== '' || editorjs_has_visible_content((string)$item['text']) || self::surchargeText($item) !== '')));
    }

    /**
     * Kanonische Dezimalzahl („1234.5“) oder null bei ungültiger Eingabe. Komma ist immer Dezimaltrennzeichen;
     * Punkt mit Dreiergruppen gilt als Tausendertrennung („5.450“), sonst als Dezimalpunkt („1.6“).
     */
    public static function number(string $value): ?string
    {
        $value = trim(str_replace(["\xc2\xa0", ' ', '€', 'EUR', '%'], '', $value));
        if ($value === '') { return null; }
        if (!preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d+)?$|^\d+(?:[.,]\d+)?$/D', $value)) { return null; }
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d+)?$/D', $value)) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        } else {
            $value = str_replace(',', '.', $value);
        }
        $value = ltrim($value, '0');
        if ($value === '' || str_starts_with($value, '.')) { $value = '0'.$value; }
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    /** Zahl für Anzeige und PDF in deutscher Schreibweise ohne überflüssige Nullen („1,6“). */
    public static function display(string $value): string
    {
        $number = self::number($value);
        if ($number === null) { return trim($value); }
        [$int, $fraction] = array_pad(explode('.', $number, 2), 2, '');
        return number_format((float)$int, 0, ',', '.').($fraction !== '' ? ','.$fraction : '');
    }

    private static function normalizeTransport(array $raw): array
    {
        $transport = self::emptyTransport();
        foreach (array_keys(self::STOPS) as $stop) {
            // Stand 26.11.2026: Lade-/Entladestelle als ein Text → Standortname.
            $legacy = !array_key_exists($stop.'_name', $raw) && is_scalar($raw[$stop.'_place'] ?? null);
            foreach (self::ADDRESS_FIELDS as $field => $max) {
                $value = $legacy && $field === 'name' ? $raw[$stop.'_place'] : ($raw[$stop.'_'.$field] ?? '');
                $transport[$stop.'_'.$field] = is_scalar($value) ? mb_substr(trim((string)$value), 0, $max) : '';
            }
            $country = strtoupper($transport[$stop.'_country']);
            $transport[$stop.'_country'] = preg_match('/^[A-Z]{2}$/D', $country) ? $country : '';
        }
        foreach (self::TEXT_FIELDS as $field => $max) {
            $transport[$field] = is_scalar($raw[$field] ?? null) ? mb_substr(trim((string)$raw[$field]), 0, $max) : '';
        }
        foreach (array_keys(self::NUMBER_FIELDS) as $field) {
            $value = is_scalar($raw[$field] ?? null) ? trim((string)$raw[$field]) : '';
            $transport[$field] = $value === '' ? '' : (self::number($value) ?? '');
        }
        $label = (string)($raw['price_label'] ?? 'freight');
        $transport['price_label'] = isset(self::PRICE_LABELS[$label]) ? $label : 'freight';
        foreach (array_keys(self::RICH_FIELDS) as $field) {
            $transport[$field] = is_scalar($raw[$field] ?? null) ? mb_substr(trim((string)$raw[$field]), 0, self::MAX_RICH_TEXT) : '';
        }
        return $transport;
    }

    /** Listenpunkte prüfen (Aufpreis als Zahl, Editor-Daten) und normalisieren. */
    private static function validatedItems(mixed $raw, bool $instance, string $name): array
    {
        $rows = is_array($raw) ? $raw : [];
        if (count($rows) > self::MAX_ITEMS) {
            throw new SpecialTransportValidationException('Es sind höchstens '.self::MAX_ITEMS.' Punkte je Liste möglich.', '');
        }
        $position = 0;
        foreach ($rows as $key => $row) {
            $position++;
            if (!is_array($row)) { continue; }
            $field = $name.'['.$key.']';
            $surcharge = is_scalar($row['surcharge'] ?? null) ? trim((string)$row['surcharge']) : '';
            if ($surcharge !== '' && self::number($surcharge) === null) {
                throw new SpecialTransportValidationException('Punkt '.$position.': Bitte beim Aufpreis eine gültige Zahl angeben.', $field.'[surcharge]');
            }
            self::assertEditor($row['text'] ?? '', 'Punkt '.$position.': Der Text enthält ungültige Editor-Daten.', $field.'[text]');
        }
        return self::items($rows, $instance);
    }

    private static function assertEditor(mixed $value, string $message, string $field): void
    {
        $value = is_scalar($value) ? trim((string)$value) : '';
        if ($value === '' || !str_starts_with($value, '{')) { return; }
        $decoded = json_decode($value, true);
        if (is_array($decoded) && array_key_exists('blocks', $decoded) && !is_array($decoded['blocks'])) {
            throw new SpecialTransportValidationException($message, $field);
        }
    }

    /** Listenpunkte normalisieren; leere Punkte entfallen. Im Angebot zusätzlich „custom“ (eigener Punkt). */
    private static function items(mixed $raw, bool $instance): array
    {
        $items = [];
        $codes = [];
        foreach (self::rawItems($raw, $instance) as $item) {
            if (count($items) >= self::MAX_ITEMS) { break; }
            $item['title'] = mb_substr(trim($item['title']), 0, self::MAX_TITLE);
            $item['text'] = mb_substr(trim($item['text']), 0, self::MAX_RICH_TEXT);
            $surcharge = trim($item['surcharge']);
            $item['surcharge'] = $surcharge === '' ? '' : (self::number($surcharge) ?? '');
            if ($item['title'] === '' && !editorjs_has_visible_content($item['text']) && $item['surcharge'] === '') { continue; }
            $code = substr(trim((string)preg_replace('/[^a-z0-9_]+/', '_', strtolower($item['code'])), '_'), 0, 60);
            if ($code === '' || isset($codes[$code])) { $code = 'item_'.(count($items) + 1).'_'.substr(md5($item['title'].$item['text']), 0, 6); }
            $codes[$code] = true;
            $item['code'] = $code;
            if (!$instance) { unset($item['custom'], $item['surcharge_template']); }
            $items[] = $item;
        }
        return $items;
    }

    /** Rohwerte ohne Prüfung; übernimmt den Stand vom 26.11.2026 (text → Bezeichnung, value → Text). */
    private static function rawItems(mixed $raw, bool $instance): array
    {
        $items = [];
        foreach (is_array($raw) ? array_values($raw) : [] as $row) {
            if (!is_array($row)) { continue; }
            $scalar = static fn(string $key): string => is_scalar($row[$key] ?? null) ? (string)$row[$key] : '';
            $legacy = !array_key_exists('title', $row) && array_key_exists('has_value', $row);
            $unit = self::slug($scalar('surcharge_unit'));
            $items[] = [
                'code' => $scalar('code'),
                'title' => $legacy ? $scalar('text') : $scalar('title'),
                'text' => $legacy ? (self::truthy($row['has_value'] ?? false) ? $scalar('value') : '') : $scalar('text'),
                'surcharge' => $legacy ? '' : $scalar('surcharge'),
                'surcharge_unit' => $unit !== '' ? $unit : 'eur',
                'surcharge_template' => mb_substr(trim($scalar('surcharge_template')), 0, 200),
                'enabled' => self::truthy($row['enabled'] ?? false),
                'custom' => $instance && self::truthy($row['custom'] ?? false),
            ];
        }
        return $items;
    }

    private static function slug(string $value): string
    {
        return substr(trim((string)preg_replace('/[^a-z0-9_]+/', '_', strtolower(trim($value))), '_'), 0, 60);
    }

    private static function truthy(mixed $value): bool
    {
        if (is_bool($value)) { return $value; }
        return is_scalar($value) && in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }
}
