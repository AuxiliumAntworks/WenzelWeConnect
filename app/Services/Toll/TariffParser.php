<?php
declare(strict_types=1);
namespace App\Services\Toll;

use DateTimeImmutable;
use RuntimeException;

/** Deterministic source adapters. Monetary values never come from AI or fallback constants. */
final class TariffParser
{
    public const VERSION = 2;

    public function parse(string $adapter, string $body): array
    {
        $document = in_array($adapter, ['pl-as', 'pl-g', 'tr-1', 'tr-2', 'tr-3', 'tr-4'], true) ? null : new HtmlDocument($body);
        $result = match ($adapter) {
            'de' => $this->germany($document),
            'at' => $this->austria($document),
            'be' => $this->belgium($document),
            'gb' => $this->britain($document),
            'nl' => $this->netherlands($document),
            'nl-rdw-2026-base', 'nl-rdw-2026-reduced', 'nl-rdw-2027' => $this->netherlandsRdw($document, $adapter),
            'pl-as', 'pl-g' => $this->poland($adapter, $body),
            'tr-1', 'tr-2', 'tr-3', 'tr-4' => $this->turkeyBridge($adapter, $body),
            default => throw new RuntimeException('Kein geprüfter Tarifparser: '.$adapter),
        };
        $seen = [];
        foreach ($result['rates'] as &$rate) {
            $rate['id'] = hash('sha256', json_encode([$adapter, $rate['dimensions'], $rate['unit']], JSON_THROW_ON_ERROR));
            if (isset($seen[$rate['id']])) { throw new RuntimeException('Doppelter Tarifschlüssel.'); }
            $seen[$rate['id']] = true;
        }
        return $result;
    }

    public static function amount(string $value, int $divisor = 1): string
    {
        $value = str_replace(['€', '£', '₺', ' '], '', HtmlDocument::clean($value));
        if (!preg_match('/^\d+(?:[.,]\d{1,4})?$/D', $value)) {
            throw new RuntimeException('Ungültiger Tarifbetrag: '.substr($value, 0, 40));
        }
        $parts = explode('.', str_replace(',', '.', $value));
        $scaled = (int)$parts[0] * 10000 + (int)str_pad($parts[1] ?? '', 4, '0');
        if ($scaled > 1000000000 || $scaled % $divisor !== 0) { throw new RuntimeException('Tarifbetrag außerhalb des unterstützten Bereichs.'); }
        $scaled = intdiv($scaled, $divisor);
        return intdiv($scaled, 10000).'.'.str_pad((string)($scaled % 10000), 4, '0', STR_PAD_LEFT);
    }

    private static function date(string $text, string $pattern, string $format): string
    {
        if (!preg_match($pattern, $text, $m)) { throw new RuntimeException('Gültigkeitsbeginn nicht eindeutig gefunden.'); }
        $date = DateTimeImmutable::createFromFormat('!'.$format, str_replace('Juli', 'July', $m[1]));
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count']))) { throw new RuntimeException('Ungültiges Tarifdatum.'); }
        return $date->format('Y-m-d');
    }

    private static function rate(array $dimensions, string $value, string $currency, string $unit, string $tax, array $evidence, int $divisor = 1): array
    {
        return ['dimensions'=>$dimensions, 'amount'=>self::amount($value, $divisor), 'currency'=>$currency,
            'unit'=>$unit, 'tax_treatment'=>$tax, 'source_cells'=>$evidence];
    }

    private static function finish(array $rates, int $expected, string $from, ?string $to = null): array
    {
        if (count($rates) !== $expected) {
            throw new RuntimeException('Tarifstruktur geändert: '.count($rates).' statt '.$expected.' Datensätze. Keine Übernahme.');
        }
        return ['valid_from'=>$from, 'valid_to'=>$to, 'rates'=>$rates];
    }

    private function germany(HtmlDocument $doc): array
    {
        $from = self::date($doc->text, '/Mautsätze pro Kilometer seit (\d{1,2}\. Juli \d{4})/u', 'j. F Y');
        $rates = [];
        $weights = ['> 3,5 - 7,49 t','7,5 - 11,99 t','12 - 18 t','> 18 t bis 3 Achsen*','> 18 t mit 4 Achsen*','> 18 t ab 5 Achsen*'];
        foreach ($doc->tables() as $table) {
            if (count($table[0] ?? []) !== 8 || !str_contains($table[0][7], 'Cent/km')) { continue; }
            $weight = '';
            foreach (array_slice($table, 1) as $cells) {
                if (count($cells) !== 8 || !preg_match('/^[1-4]$/D', $cells[0])) { throw new RuntimeException('Deutsche Tarifzeile nicht erkannt.'); }
                if ($cells[1] !== '') { $weight = $cells[1]; }
                if (!in_array($weight, $weights, true) || !preg_match('/^Euro (?:[0-6]|0\/-|5\/EEV-Klasse 1)$/D', $cells[2])) {
                    throw new RuntimeException('Unbekannte deutsche Fahrzeugklasse.');
                }
                $sum = 0;
                foreach (array_slice($cells, 3, 4) as $part) { $sum += (int)str_replace('.', '', self::amount($part, 100)); }
                $total = self::amount($cells[7], 100);
                if ($sum !== (int)str_replace('.', '', $total)) { throw new RuntimeException('Deutsche Tarifanteile ergeben nicht den Gesamtbetrag.'); }
                $rates[] = self::rate(['co2_class'=>(int)$cells[0], 'weight_axle_band'=>$weight, 'euro_class'=>$cells[2]], $cells[7], 'EUR', 'km', 'not_stated_in_table', $cells, 100);
            }
        }
        return self::finish($rates, 60, $from);
    }

    private function austria(HtmlDocument $doc): array
    {
        $from = self::date($doc->text, '/gültig ab (\d{1,2}\.\d{1,2}\.\d{4})/u', 'j.n.Y');
        $rates = [];
        $euros = ['emissionsfrei','EURO VI','EURO V / EEV','EURO IV','EURO 0 - III'];
        foreach ($doc->xpath->query('//table') as $table) {
            if (!str_contains(HtmlDocument::clean($table->textContent), 'Tarife in Euro pro Kilometer, exkl. 20% Umsatzsteuer')) { continue; }
            foreach ($doc->xpath->query('./tbody/tr|./tr', $table) as $row) {
                $cells = [];
                foreach ($doc->xpath->query('./td|./th', $row) as $c) { $cells[] = HtmlDocument::clean($c->textContent); }
                // Original source uses a separate following row for buses: never mix the two.
                if (!preg_match('/^CO₂-Emissionsklasse ([1-5])$/u', $cells[0] ?? '', $m)) { continue; }
                if (count($cells) !== 5 || !in_array($cells[1], $euros, true)) { throw new RuntimeException('Österreichische Tarifstruktur geändert.'); }
                foreach ([2,3,'4+'] as $i=>$axles) {
                    $rates[] = self::rate(['vehicle'=>'truck', 'co2_class'=>(int)$m[1], 'euro_class'=>$cells[1], 'axles'=>(string)$axles], $cells[$i+2], 'EUR', 'km', 'excludes_20_percent_vat', $cells);
                }
            }
        }
        return self::finish($rates, 24, $from);
    }

    private function belgium(HtmlDocument $doc): array
    {
        $from = self::date($doc->text, '/Viapass ed\. (\d{2}\/\d{2}\/\d{4})/u', 'd/m/Y');
        $rates = [];
        $regions = ['Wallonië (excl. btw)','Vlaanderen','Brussel - autosnelweg','Brussel - binnenstedelijk gebied*'];
        foreach ($doc->tables() as $table) {
            if (count($table[0] ?? []) !== 13 || ($table[0][1] ?? '') !== $regions[0]) { continue; }
            if (($table[1][0] ?? '') !== '[€ / km ]') { throw new RuntimeException('Belgische Tarifeinheit verändert.'); }
            foreach ($regions as $i=>$region) {
                for ($j=1; $j<=3; $j++) { if ($table[0][3*$i+$j] !== $region) { throw new RuntimeException('Belgische Regionen verändert.'); } }
            }
            $euro = '';
            foreach (array_slice($table, 2) as $cells) {
                if (preg_match('/^(euro-[0-6]|ZEV)$/D', $cells[0])) { $euro = $cells[0]; continue; }
                if (count($cells) !== 13 || !preg_match('/^C[O0]2-emissieklasse - ([1-5])$/u', $cells[0], $m) || $euro === '') {
                    throw new RuntimeException('Belgische Tarifzeile nicht erkannt.');
                }
                foreach ($regions as $i=>$region) {
                    foreach (['>3.5 to <12 t','12 to 32 t','>32 t'] as $j=>$weight) {
                        $rates[] = self::rate(['region'=>$region, 'weight_band'=>$weight, 'euro_class'=>$euro, 'co2_class'=>(int)$m[1]], $cells[1+3*$i+$j], 'EUR', 'km', $i===0 ? 'excludes_vat' : 'not_subject_to_vat', $cells);
                    }
                }
            }
        }
        return self::finish($rates, 132, $from);
    }

    private function britain(HtmlDocument $doc): array
    {
        $from = self::date($doc->text, '/Levy rates from (\d{1,2} [A-Za-z]+ \d{4})\./', 'j F Y');
        $rates = [];
        foreach ($doc->xpath->query('//table') as $node) {
            $table = $doc->table($node);
            if (($table[0] ?? []) !== ['HGV levy band','Weight (kg)','Daily rate','Weekly rate','Monthly rate','Yearly rate']) { continue; }
            $heading = HtmlDocument::clean($doc->xpath->evaluate('string(preceding::h3[1])', $node));
            $euro = match ($heading) { 'Euro 6 vehicles'=>'Euro 6 or later', 'Euro 5 or older vehicles'=>'Euro 5 or older', default=>throw new RuntimeException('Britische Euroklasse unbekannt.') };
            foreach (array_slice($table, 1) as $cells) {
                if (count($cells)!==6 || !in_array($cells[0], ['A','B','C'], true)) { throw new RuntimeException('Britische Tarifzeile verändert.'); }
                foreach (['day','week','month','year'] as $i=>$unit) {
                    if (!str_starts_with($cells[$i+2], '£')) { throw new RuntimeException('Britische Tarifwährung verändert.'); }
                    $rates[] = self::rate(['levy_band'=>$cells[0], 'weight_kg_band'=>$cells[1], 'euro_class'=>$euro], $cells[$i+2], 'GBP', $unit, 'not_stated_in_table', $cells);
                }
            }
        }
        return self::finish($rates, 24, $from);
    }

    private function netherlands(HtmlDocument $doc): array
    {
        // This publication contains components AND totals: only the two summary tables apply.
        if (!str_contains($doc->text, 'van 1 september 2026 tot en met 31 december 2026')
            || !str_contains($doc->text, 'som van de drie verlaagde tariefcomponenten')
            || !str_contains($doc->text, 'per gereden kilometer in euro')) {
            throw new RuntimeException('Niederländischer Gültigkeitszeitraum nicht bestätigt.');
        }
        $rates = [];
        $nodes = $doc->xpath->query('//table');
        foreach ($nodes as $node) {
            $preceding = $doc->xpath->evaluate('string(preceding::p[contains(., "som van de drie verlaagde tariefcomponenten")][1])', $node);
            if ($preceding === '') { continue; }
            $table = $doc->table($node);
            $header = implode(' ', array_merge(...array_slice($table, 0, 3)));
            $co2one = str_contains($header, 'EURO 6+');
            foreach ($table as $cells) {
                if (!preg_match('/^(?:meer dan 3\.500|12\.000|18\.000|meer dan 32\.000)/', $cells[0] ?? '')) { continue; }
                $expected = $co2one ? 9 : 5;
                if (count($cells) !== $expected) { throw new RuntimeException('Niederländische Spalten verändert.'); }
                foreach (array_slice($cells, 1) as $i=>$value) {
                    $rates[] = self::rate(['weight_band'=>$cells[0], 'co2_class'=>$co2one ? 1 : $i+2, 'euro_class'=>$co2one ? ['0','1','2','3','4','5','6','6+'][$i] : 'all'], $value, 'EUR', 'km', 'not_stated_in_table', $cells);
                }
            }
        }
        return self::finish($rates, 48, '2026-09-01', '2026-12-31');
    }

    private function netherlandsRdw(HtmlDocument $doc, string $adapter): array
    {
        // Separate snapshots per period: never apply a future or expired table as a fallback.
        [$heading, $from, $to] = match ($adapter) {
            'nl-rdw-2026-base' => ['Oude tabellen met bedragen van 1 juli tot 1 september 2026', '2026-07-01', '2026-08-31'],
            'nl-rdw-2026-reduced' => ['Tabellen met bedragen van 1 september 2026 tot 1 januari 2027', '2026-09-01', '2026-12-31'],
            'nl-rdw-2027' => ['Tabellen met bedragen van 2027', '2027-01-01', '2027-12-31'],
        };
        if (!str_contains($doc->text, "bedragen per kilometer in euro's")) {
            throw new RuntimeException('Niederländische RDW-Tarifeinheit nicht bestätigt.');
        }
        $weights = ['Meer dan 3.500 tot 12.000', '12.000 tot 18.000', '18.000 tot en met 32.000', 'Meer dan 32.000'];
        $rates = []; $seen = [];
        foreach ($doc->xpath->query('//table') as $node) {
            $period = HtmlDocument::clean($doc->xpath->evaluate('string(preceding::h2[1])', $node));
            if ($period !== $heading) { continue; }
            $class = HtmlDocument::clean($doc->xpath->evaluate('string(preceding::h3[normalize-space(.) != ""][1])', $node));
            $one = match ($class) {
                'CO2-emissieklasse 1' => true,
                'CO2-emissieklasse 2 tot en met 5' => false,
                default => throw new RuntimeException('Niederländische RDW-CO₂-Klasse unbekannt.'),
            };
            if (isset($seen[$class])) { throw new RuntimeException('Mehrdeutige niederländische RDW-Tariftabelle.'); }
            $seen[$class] = true;
            $table = $doc->table($node);
            $columns = $one ? ['EURO 0','EURO 1','EURO 2','EURO 3','EURO 4','EURO 5','EURO 6']
                : ['CO2-emissieklasse 2','CO2-emissieklasse 3','CO2-emissieklasse 4','CO2-emissieklasse 5'];
            if (count($table)!==5 || $table[0]!==array_merge(['Technische maximummassa (kg)'], $columns)) {
                throw new RuntimeException('Niederländische RDW-Tarifspalten verändert.');
            }
            foreach (array_slice($table, 1) as $row=>$cells) {
                if (count($cells)!==count($columns)+1 || $cells[0]!==$weights[$row]) {
                    throw new RuntimeException('Niederländische RDW-Gewichtsklasse verändert.');
                }
                foreach (array_slice($cells, 1) as $i=>$value) {
                    $rates[] = self::rate(['weight_band'=>$cells[0], 'co2_class'=>$one ? 1 : $i+2,
                        'euro_class'=>$one ? (string)$i : 'all'], $value, 'EUR', 'km', 'not_stated_in_table', $cells);
                }
            }
        }
        return self::finish($rates, 44, $from, $to);
    }

    private function poland(string $adapter, string $text): array
    {
        $flat = HtmlDocument::clean($text);
        $from = self::date($flat, '/collected from (\d{1,2} [A-Za-z]+ \d{4})/', 'j F Y');
        $road = $adapter === 'pl-as' ? 'A*or S**' : 'G*or GP**';
        if (!str_contains($flat, 'class '.$road.'national roads')
            || !str_contains($flat, '1 km of national road (PLN)')
            || !str_contains($flat, 'max. EURO 2 EURO 3 EURO 4 min. EURO 5')) {
            throw new RuntimeException('Polnische Tarifüberschrift verändert.');
        }
        $rates = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if (!str_starts_with(trim($line), 'Motor vehicles with maximum authorized mass')) { continue; }
            if (!preg_match('/^\s*Motor vehicles with maximum authorized mass (.+?)\s{2,}(\d+,\d{2})\s+(\d+,\d{2})\s+(\d+,\d{2})\s+(\d+,\d{2})\s*$/u', $line, $m)
                || !in_array($m[1], ['>3.5 t and <12 t','at least 12 t'], true)) {
                throw new RuntimeException('Polnische Tarifzeile verändert.');
            }
            foreach (['max. EURO 2','EURO 3','EURO 4','min. EURO 5'] as $i=>$euro) {
                $rates[] = self::rate(['vehicle'=>'truck', 'road_class'=>$adapter==='pl-as' ? 'A/S' : 'G/GP', 'weight_band'=>$m[1], 'euro_class'=>$euro], $m[$i+2], 'PLN', 'km', 'not_stated_in_table', [trim($line)]);
            }
        }
        return self::finish($rates, 8, $from);
    }

    private function turkeyBridge(string $adapter, string $text): array
    {
        $text = str_replace(["\u{200b}", "\u{feff}"], '', $text);
        $from = self::date(HtmlDocument::clean($text), '/\((\d{2}\/\d{2}\/\d{4}) [Ss]aat/', 'd/m/Y');
        $names = ['tr-1'=>'15 TEMMUZ', 'tr-2'=>'OSMANGAZİ', 'tr-3'=>'YAVUZ SULTAN SELİM', 'tr-4'=>'1915 ÇANAKKALE'];
        if (!str_contains($text, $names[$adapter]) || !preg_match('/KDV [Dd]ahildir/u', $text)
            || (!str_contains($text, '₺') && !str_contains($text, '(TL)'))) {
            throw new RuntimeException('Türkische Brückentarifquelle nicht erkannt.');
        }
        $rates = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if (!preg_match('/^\s*(\d+)\s{2,}.*?\s{2,}([\d.]+,\d{2})(?:\s|$)/u', $line, $m)) { continue; }
            if (!in_array($m[1], ['1','2','3','4','5','6'], true)) { throw new RuntimeException('Türkische Fahrzeugklasse verändert.'); }
            $rates[] = self::rate(['vehicle_class'=>$m[1], 'bridge'=>$names[$adapter]], str_replace('.', '', $m[2]), 'TRY', 'crossing', 'includes_vat', [trim($line)]);
        }
        return self::finish($rates, 6, $from);
    }
}
