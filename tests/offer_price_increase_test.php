<?php
declare(strict_types=1);
// Nutzerauftrag 11.11.2026: Rechenregeln der Preiserhöhung (ohne Datenbank).
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\OfferPriceIncreasePlan as Plan;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); } };

$check(Plan::basisPoints('3') === 300 && Plan::basisPoints('2,5') === 250 && Plan::basisPoints('2.75') === 275 && Plan::basisPoints(' 4 % ') === 400, 'Prozent einlesen');
$check(Plan::basisPoints('') === null, 'leer = keine Erhöhung');
foreach (['0', '-1', '100,01', '1,234', 'abc', '1000'] as $bad) {
    try { Plan::basisPoints($bad); $check(false, 'ungültig angenommen: '.$bad); } catch (InvalidArgumentException) {}
}
try { Plan::percentsFromInput(['unbekannt' => '3']); $check(false, 'unbekannte Art'); } catch (InvalidArgumentException) {}
$check(Plan::percentsFromInput(['freight' => '3', 'swap_fees' => '']) === ['freight' => 300], 'nur Arten mit Wert');

// Kaufmännisch auf 2 Stellen, ganzzahlig gerechnet
$check(Plan::increase('100.00', 300) === '103.00', '100 + 3 %');
$check(Plan::increase('2.06', 300) === '2.12', '2,06 + 3 % = 2,1218');
$check(Plan::increase('1.114', 300) === '1.15', '€ 1,114 + 3 % = 1,14742 → 1,15');
$check(Plan::increase('2.675', 0 + 100) === '2.70', '2,675 + 1 % = 2,70175');
$check(Plan::increase('0.50', 100) === '0.51', 'halbe Cent aufrunden (0,505)');
$check(Plan::increase('23.9200', 250) === '24.52', 'Katalogwert mit 4 Stellen');
$check(Plan::increase('1.022,78', 300) === '1053.46', 'deutsche Schreibweise');
$check(Plan::increase('0.00', 300) === null && Plan::increase('', 300) === null && Plan::increase('auf Anfrage', 300) === null, 'nicht erhöhbar');
$check(Plan::money('1053.46') === '€ 1.053,46' && Plan::money('1.114') === '€ 1,114' && Plan::money('3') === '€ 3,00', 'Anzeige');
$check(Plan::percentLabel(250) === '2,5 %' && Plan::percentLabel(300) === '3 %', 'Prozentanzeige');

// Plan: Tauschgebühren, Zusatzleistungen mit Prozentpreis, Fracht
$swapContent = App\Services\OfferSwapFeeService::compose([['loading_unit' => 'Europalette', 'price' => '2.06', 'note' => ''], ['loading_unit' => 'Aufsatzrahmen', 'price' => '4.12', 'note' => 'nur AT']], '');
$swapData = ['swap_fees' => ['rows' => [['loading_unit_code' => 'EUR_120X80', 'loading_unit' => 'Europalette', 'price' => '2.06', 'note' => ''], ['loading_unit_code' => '', 'loading_unit' => 'Aufsatzrahmen', 'price' => '4.12', 'note' => 'nur AT']], 'text' => '', 'content_sha256' => hash('sha256', $swapContent)]];
$serviceData = ['service_options_source' => 'offer_snapshot', 'additional_services_offer_specific' => true, 'service_options' => [
    ['title' => 'Aviso', 'price_mode' => 'per_aviso', 'price_value' => '9.88'],
    ['title' => 'Nachnahme', 'price_mode' => 'percent_collection', 'price_value' => '3.00', 'minimum_value' => '15.00'],
    ['title' => 'Sonderfahrt', 'price_mode' => 'on_request', 'price_value' => ''],
]];
$state = ['offer_id' => 1, 'titles' => [5 => '4.6 Tauschgebühren', 6 => '4.5 Zuschläge', 7 => '2.1 Frachtmatrix'], 'blocks' => [
    5 => ['id' => 5, 'offer_id' => 1, 'block_code' => 'surcharge.swap_fees', 'content' => $swapContent, 'data_json' => json_encode($swapData)],
    6 => ['id' => 6, 'offer_id' => 1, 'block_code' => 'surcharge.catalog', 'content' => '', 'data_json' => json_encode($serviceData)],
], 'freight' => [
    ['id' => 100, 'block_instance_id' => 7, 'tariff_set_id' => 9, 'quantity' => '1.000', 'net_price' => '1022.78', 'net_total' => '1022.78', 'from_text' => 'bis 34 EUP', 'to_text' => 'Tirol'],
    ['id' => 101, 'block_instance_id' => 7, 'tariff_set_id' => 9, 'quantity' => '2.000', 'net_price' => '10.00', 'net_total' => '20.00', 'from_text' => '1 EUP', 'to_text' => 'Wien'],
]];
$plan = Plan::build($state, ['freight' => 300, 'swap_fees' => 300, 'additional_services' => 300]);
$check($plan['counts'] === ['freight' => 2, 'swap_fees' => 2, 'additional_services' => 2, 'transit' => 0, 'svs' => 0, 'lvs' => 0, 'additional_costs' => 0, 'oversize' => 0, 'spot' => 0, 'spot_toll' => 0, 'warehouse' => 0], 'Anzahl je Art (inkl. Mindestwert)');
$freight = array_values(array_filter($plan['targets'], static fn($t) => $t['type'] === 'freight'))[0];
$check($freight['lines'] === [['id' => 100, 'net_price' => '1053.46', 'net_total' => '1053.46'], ['id' => 101, 'net_price' => '10.30', 'net_total' => '20.60']], 'Fracht mit Menge');
$swap = array_values(array_filter($plan['targets'], static fn($t) => $t['type'] === 'block' && $t['block_id'] === 5))[0];
$swapAfter = json_decode($swap['after']['data_json'], true)['swap_fees'];
$check(array_column($swapAfter['rows'], 'price') === ['2.12', '4.24'] && $swapAfter['rows'][0]['loading_unit_code'] === 'EUR_120X80', 'Tauschgebühren-Zeilen');
$check(str_contains(editorjs_html($swap['after']['content']), '€ 4,24 pro Aufsatzrahmen (nur AT)') && $swapAfter['content_sha256'] === hash('sha256', $swap['after']['content']), 'Tauschgebühren-Inhalt und Hash');
$check(App\Services\OfferSwapFeeService::editorStateForBlock(['content' => $swap['after']['content'], 'data_json' => $swap['after']['data_json']])['suggested'] === false, 'Tauschgebühren danach gespeicherter Stand');
$services = array_values(array_filter($plan['targets'], static fn($t) => $t['type'] === 'block' && $t['block_id'] === 6))[0];
$items = json_decode($services['after']['data_json'], true)['service_options'];
$check($items[0]['price_value'] === '10.18' && $items[1]['price_value'] === '3.00' && $items[1]['minimum_value'] === '15.45' && $items[2]['price_value'] === '', '%-Angabe unverändert, Mindestwert erhöht, auf Anfrage unverändert');
$check(in_array('Nachnahme – % des einzuhebenden Betrags – Mindestwert', array_column($plan['changes']['additional_services'], 'position'), true), 'Mindestwert in der Vorschau');
$notes = array_column($plan['changes']['additional_services'], 'note');
$check(in_array('unverändert (Prozentangabe)', $notes, true) && in_array('unverändert (auf Anfrage)', $notes, true), 'Vorschau nennt unveränderte');
$check(Plan::build($state, ['transit' => 300])['targets'] === [], 'Arten ohne Prozent bleiben unberührt');
$legacy = $state; $legacy['blocks'] = [5 => ['id' => 5, 'offer_id' => 1, 'block_code' => 'surcharge.swap_fees', 'content' => json_encode(['blocks' => [['type' => 'paragraph', 'data' => ['text' => '€ 3,64 pro Europalette&nbsp;']], ['type' => 'paragraph', 'data' => ['text' => 'kein Tausch von Weißpaletten']]]]), 'data_json' => '{}']]; $legacy['freight'] = [];
$legacyPlan = Plan::build($legacy, ['swap_fees' => 300]);
$check($legacyPlan['changes']['swap_fees'][0]['note'] === 'aus dem bisherigen Text erkannt' && str_contains(editorjs_html($legacyPlan['targets'][0]['after']['content']), '€ 3,75 pro Europalette')
    && str_contains(editorjs_html($legacyPlan['targets'][0]['after']['content']), 'kein Tausch von Weißpaletten'), 'Altbestand Tauschgebühren');

// Paket 2: Beträge in Textzellen (Produktivschreibweisen 11.11.2026)
use App\Services\OfferPriceIncreaseText as Text;
$cell = static fn(string $c, bool $t = false): string => Text::text(Text::increaseCell($c, 300, $t));
$check($cell('jede weitere Stunde € 65,-') === 'jede weitere Stunde € 66,95', '€ 65,- immer mit Cent');
$check($cell('31,20 Pauschal € / Sendung') === '32,14 Pauschal € / Sendung' && $cell('€ 47,84 Pauschal € / Sendung') === '€ 49,28 Pauschal € / Sendung', 'Pauschal €');
$check($cell('EUR 122,22 und 122,22 EUR') === 'EUR 125,89 und 125,89 EUR' && $cell('2,84 €') === '2,93 €', 'Schreibweisen €/EUR vor und nach');
$check($cell('€ 0,-- bis € 2.500,--', true) === '€ 0,-- bis € 2.500,--' && $cell('über € 3.001,--', true) === 'über € 3.001,--', 'Grenzwerte');
$check($cell('Bei einen Warenwert bis € 1.000,-- pro Sendung € 4,16', true) === 'Bei einen Warenwert bis € 1.000,-- pro Sendung € 4,28', 'gemischte Zelle: nur Preis');
$check($cell('2.500,00 €', true) === '2.500,00 €' && $cell('2.500,00 €', false) === '2.575,00 €', 'Grenzwertspalte');
$check($cell('Ab 2,00 m') === 'Ab 2,00 m' && $cell('auf Anfrage, Tagespreis') === 'auf Anfrage, Tagespreis' && $cell('+ 25% auf die Frachtkosten') === '+ 25% auf die Frachtkosten', 'ohne Währung/Prozent unverändert');
$check(Text::thresholdHeader('Warenwert') && Text::thresholdHeader('Versicherungssumme bis EUR') && !Text::thresholdHeader('Tarif') && !Text::thresholdHeader('Prämie SP in EUR'), 'Grenzwertspalten');
$scale = static fn(int $id, string $code, array $data, string $default = '{}'): array => ['id' => $id, 'offer_id' => 1, 'block_code' => $code, 'content' => '', 'config_json' => '{"editor":"scale"}', 'data_json' => json_encode($data, JSON_UNESCAPED_UNICODE), 'library_default_data_json' => $default];
$textState = ['offer_id' => 1, 'titles' => [], 'freight' => [], 'blocks' => [
    20 => $scale(20, 'surcharge.svs', ['scale_headers' => ['Warenwert', 'Tarif'], 'scale_rows' => [['€ 0,-- bis € 2.500,--', '€ 2,30 pro Sendung'], ['Bei einen Warenwert bis € 1.000,-- pro Sendung € 4,16', '']], 'scale_rows_touched' => true]),
    21 => $scale(21, 'surcharge.additional_costs', ['scale_headers' => ['Art', 'Ladezeit', 'Tarif'], 'scale_rows' => [['Teilladungen', '1 Stunde frei', 'jede weitere Stunde € 65,-']], 'scale_rows_touched' => true]),
    22 => $scale(22, 'surcharge.length', [], json_encode(['scale_headers' => ['von', 'bis', 'Tarif'], 'scale_rows' => [['Ab 2,00 m', 'bis 4,00 m', '€ 33,28 je Lademittel']]], JSON_UNESCAPED_UNICODE)),
    23 => $scale(23, 'custom.text.lvs_versicherung', ['lvs_prohibited_customer' => true, 'scale_rows' => [['bis € 1.000,--', '€ 4,00']], 'scale_rows_touched' => true]),
]];
$textPlan = Plan::build($textState, ['svs' => 300, 'additional_costs' => 300, 'oversize' => 300, 'lvs' => 300]);
$after = [];
foreach ($textPlan['targets'] as $t) { $after[$t['block_id']] = json_decode($t['after']['data_json'], true); }
$check($after[20]['scale_rows'] === [['€ 0,-- bis € 2.500,--', '€ 2,37 pro Sendung'], ['Bei einen Warenwert bis € 1.000,-- pro Sendung € 4,28', '']], 'SVS Preise erhöht, Warenwerte nicht');
$check($after[21]['scale_rows'][0][2] === 'jede weitere Stunde € 66,95', 'Mehrkosten');
$check($after[22]['scale_rows'] === [['Ab 2,00 m', 'bis 4,00 m', '€ 34,28 je Lademittel']] && $after[22]['scale_rows_touched'] === true && !isset($after[22]['scale_headers']), 'Übermaße aus Bausteinstandard im Angebot gespeichert');
$check(!isset($after[23]), 'LVS-Verbotskunde unberührt');
$check($textPlan['counts']['svs'] === 2 && in_array('unverändert (Grenzwert)', array_column($textPlan['changes']['svs'], 'note'), true), 'Vorschau SVS mit Grenzwert');
$check(array_column(array_filter($textPlan['changes']['svs'][1]['segments'] ?? [], static fn($s) => $s['changed']), 'text') === ['2,37'], 'Rot nur der geänderte Betrag');

// PDF-Staffel unverändert bis auf die Beträge (auch beim Übernehmen aus dem Bausteinstandard)
$html = static function (array $block): string { return App\Views\OfferBlockRenderer::structuredHtml($block, App\Services\OfferBlockDataService::effectiveInstanceData($block)); };
foreach ([20 => ['2,30' => '2,37', '4,16' => '4,28'], 21 => ['65,-' => '66,95'], 22 => ['33,28' => '34,28']] as $id => $map) {
    $before = $html($textState['blocks'][$id]);
    $afterBlock = $textState['blocks'][$id]; $afterBlock['data_json'] = json_encode($after[$id], JSON_UNESCAPED_UNICODE);
    $check($before !== '' && strtr($before, $map) === $html($afterBlock), 'PDF-Staffel nur Beträge geändert: '.$id);
}

// Gültigkeit +1 Jahr (Nutzerentscheidung 11.11.2026)
$check(Plan::plusYear('2026-01-01') === '2027-01-01' && Plan::plusYear('2026-12-31') === '2027-12-31' && Plan::plusYear('2028-02-29') === '2029-02-28' && Plan::plusYear(null) === null && Plan::plusYear('') === null, 'plusYear');
$vState = ['offer_id' => 1, 'offer' => ['valid_from' => '2026-01-01', 'valid_until' => '2026-12-31'], 'titles' => [30 => '2.1 Frachtmatrix'], 'freight' => [], 'blocks' => [
    30 => ['id' => 30, 'offer_id' => 1, 'block_code' => 'freight.table', 'content' => '', 'data_json' => json_encode(['freight_tariff_set_id' => 9, 'freight_matrix_basis_valid_from' => '2026-01-01', 'freight_matrix_basis_valid_to' => '2026-12-31'])],
]];
$vPlan = Plan::build($vState, ['swap_fees' => 300], true);
$offerTarget = array_values(array_filter($vPlan['targets'], static fn($t) => $t['type'] === 'offer'))[0] ?? null;
$check($offerTarget !== null && $offerTarget['after'] === ['valid_from' => '2027-01-01', 'valid_until' => '2027-12-31'], 'Angebotsgültigkeit +1 Jahr');
$matrixTarget = array_values(array_filter($vPlan['targets'], static fn($t) => $t['type'] === 'block' && $t['block_id'] === 30))[0] ?? null;
$mData = json_decode($matrixTarget['after']['data_json'] ?? '{}', true);
$check(($mData['freight_matrix_basis_valid_from'] ?? '') === '2027-01-01' && ($mData['freight_matrix_basis_valid_to'] ?? '') === '2027-12-31' && $matrixTarget['sync_tariff_set_id'] === 9, 'Matrixgültigkeit +1 Jahr mit Abgleich');
$check(array_column($vPlan['validity'], 'new') === ['01.01.2027', '31.12.2027', '01.01.2027', '31.12.2027'], 'Vorschau Gültigkeit');
$check(Plan::build($vState, ['swap_fees' => 300], false)['targets'] === [], 'Häkchen aus: keine Datumsänderung');
$noUntil = $vState; $noUntil['offer'] = ['valid_from' => null, 'valid_until' => '2026-06-30']; $noUntil['blocks'] = [];
$check(array_values(array_filter(Plan::build($noUntil, [], true)['targets'], static fn($t) => $t['type'] === 'offer'))[0]['after'] === ['valid_from' => null, 'valid_until' => '2027-06-30'], 'nur gesetzte Daten');
$inherit = ['offer_id' => 1, 'offer' => ['valid_from' => null, 'valid_until' => null], 'titles' => [], 'tariff_sets' => [9 => ['valid_from' => '2026-01-01', 'valid_to' => '2026-12-31']],
    'freight' => [['id' => 1, 'block_instance_id' => 31, 'tariff_set_id' => 9, 'quantity' => '1', 'net_price' => '0', 'net_total' => '0', 'from_text' => '', 'to_text' => '']],
    'blocks' => [31 => ['id' => 31, 'offer_id' => 1, 'block_code' => 'freight.table', 'content' => '', 'data_json' => '{}']]];
$iPlan = Plan::build($inherit, [], true);
$iData = json_decode($iPlan['targets'][0]['after']['data_json'] ?? '{}', true);
$check(($iData['freight_matrix_basis_valid_from'] ?? '') === '2027-01-01' && ($iData['freight_matrix_basis_valid_to'] ?? '') === '2027-12-31' && $iPlan['targets'][0]['sync_tariff_set_id'] === 9, 'geerbte Tarifsatz-Gültigkeit +1 Jahr übernommen (Satz aus Frachtzeilen)');
$check(($iPlan['validity'][0]['note'] ?? '') === 'bisher vom Tarifsatz, wird im Angebot gespeichert', 'Vorschauhinweis geerbt');
$noSet = $inherit; $noSet['tariff_sets'] = [];
$check(Plan::build($noSet, [], true)['targets'] === [], 'ohne Gültigkeit keine Änderung');

// Paket 3: Tagespreise
$spotData = ['spot_rows' => [
    ['spot_type' => 'piecegut', 'relation_uid' => 'ltl-0', 'sender_country' => 'AT', 'sender_zip' => '1010', 'recipient_country' => 'DE', 'recipient_zip' => '80331', 'quantity' => '2', 'loading_unit_label' => 'EUP', 'price' => '120.50', 'relation_price_mode' => 'positions', 'relation_total_price' => '', 'relation_toll' => '18.40'],
    ['spot_type' => 'ftl', 'relation_uid' => 'ftl-0', 'quantity' => '1', 'price' => '600', 'relation_price_mode' => 'total', 'relation_total_price' => '1200'],
    ['spot_type' => 'ftl', 'relation_uid' => 'ftl-0', 'quantity' => '1', 'price' => '600', 'relation_price_mode' => 'total', 'relation_total_price' => '1200'],
    ['spot_type' => 'other', 'relation_uid' => 'o-0', 'quantity' => '1', 'price' => '1.250,00', 'relation_price_mode' => 'positions'],
]];
$sState = ['offer_id' => 1, 'offer' => ['valid_from' => null, 'valid_until' => null], 'titles' => [], 'freight' => [], 'blocks' => [
    40 => ['id' => 40, 'offer_id' => 1, 'block_code' => 'freight.spot', 'content' => '', 'data_json' => json_encode($spotData)]]];
$sPlan = Plan::build($sState, ['spot' => 300, 'spot_toll' => 1000]);
$sRows = json_decode($sPlan['targets'][0]['after']['data_json'], true)['spot_rows'];
$check($sRows[0]['price'] === '124.12' && $sRows[0]['relation_toll'] === '20.24', 'Position + Maut eigener Satz');
$check($sRows[1]['relation_total_price'] === '1236.00' && $sRows[1]['price'] === '618' && $sRows[2]['price'] === '618', 'Gesamtpreis erhöht, Einzelpreise abgeleitet');
$check($sRows[3]['price'] === '1287.50', 'Sonstige mit erhöht');
$check($sPlan['counts']['spot'] === 3 && $sPlan['counts']['spot_toll'] === 1, 'Gesamtpreis einmal je Relation in der Vorschau');
$onlyToll = json_decode(Plan::build($sState, ['spot_toll' => 1000])['targets'][0]['after']['data_json'], true)['spot_rows'];
$check($onlyToll[0]['price'] === '120.50' && $onlyToll[0]['relation_toll'] === '20.24', 'nur Maut');

// Nutzerauftrag 18.11.2026: Lagerlogistik – eigene Art, alle Positionen mit Preis, Stellen erhalten (mind. 2), „€“ entfernt, deutsches Format.
$check(Plan::increaseDecimalText('1,75', 300) === '1,80' && Plan::increaseDecimalText('5,33', 300) === '5,49', 'Lager 1,75/5,33 + 3 %');
$check(Plan::increaseDecimalText('2,947', 300) === '3,035' && Plan::increaseDecimalText('0,176', 300) === '0,181', '3 Nachkommastellen erhalten');
$check(Plan::increaseDecimalText('75', 300) === '77,25' && Plan::increaseDecimalText('15,00€', 300) === '15,45' && Plan::increaseDecimalText('2.500,00€', 300) === '2.575,00', 'ganzzahlig, € und Tausenderpunkt');
$check(Plan::increaseDecimalText('1.000,00', 300) === '1.030,00' && Plan::increaseDecimalText('9999,99', 300) === '10.299,99', 'Tausender');
$check(Plan::increaseDecimalText('', 300) === null && Plan::increaseDecimalText('nach Aufwand', 300) === null && Plan::increaseDecimalText('0,00', 300) === null, 'Lager nicht erhöhbar');
$modules = [
    ['type' => 'storage', 'title' => 'Lagerkosten', 'unit' => 'per_month_per_sqm', 'price_value' => '1,75', 'storage_type' => 'Freigelände', 'is_active' => true],
    ['type' => 'inbound', 'title' => 'Einlagerung', 'unit' => 'per_ton', 'price_value' => '2,947', 'is_active' => true],
    ['type' => 'special_services', 'title' => 'Sonderleistung', 'unit' => 'pauschal', 'price_value' => '', 'is_active' => true],
    ['type' => 'outbound', 'title' => 'Auslagerung', 'unit' => 'per_operation', 'price_value' => '15,00€', 'is_active' => false],
];
$wData = ['warehouse_location' => 'Lager Premstätten', 'warehouse_modules' => $modules, 'warehouse' => ['warehouse_modules' => $modules, 'warehouse_location' => 'Lager Premstätten']];
$wState = ['offer_id' => 1, 'offer' => ['valid_from' => null, 'valid_until' => null], 'titles' => [50 => '5.1 Lagerlogistik'], 'freight' => [], 'blocks' => [
    50 => ['id' => 50, 'offer_id' => 1, 'block_code' => 'warehouse.logistics', 'content' => '', 'data_json' => json_encode($wData, JSON_UNESCAPED_UNICODE)]]];
$check(Plan::availableArts($wState) === ['warehouse'], 'Lagerlogistik verfügbar: '.json_encode(Plan::availableArts($wState)));
$wPlan = Plan::build($wState, ['warehouse' => 300]);
$wAfter = json_decode($wPlan['targets'][0]['after']['data_json'], true);
$check(array_column($wAfter['warehouse_modules'], 'price_value') === ['1,80', '3,035', '', '15,45'], 'Positionen erhöht: '.json_encode(array_column($wAfter['warehouse_modules'], 'price_value')));
$check($wAfter['warehouse']['warehouse_modules'] === $wAfter['warehouse_modules'] && $wAfter['warehouse_location'] === 'Lager Premstätten', 'Kopie im Container mitgeführt, übrige Felder unverändert');
$check($wPlan['counts']['warehouse'] === 3 && count($wPlan['changes']['warehouse']) === 3, 'Vorschau ohne leere Preise');
$check($wPlan['changes']['warehouse'][0]['old'] === '€ 1,75' && $wPlan['changes']['warehouse'][0]['new'] === '€ 1,80' && str_contains($wPlan['changes']['warehouse'][0]['position'], 'Freigelände'), 'Vorschauzeile: '.json_encode($wPlan['changes']['warehouse'][0], JSON_UNESCAPED_UNICODE));
$check($wPlan['changes']['warehouse'][2]['note'] === 'Position nicht aktiv', 'inaktive Position gekennzeichnet');
$check(\App\Services\OfferWarehouseService::effectiveData($wAfter)['warehouse_modules'][0]['price_value'] === '1,80', 'wirksam für PDF/Editor');
$check(Plan::build($wState, ['freight' => 300])['targets'] === [], 'andere Art lässt Lager unverändert');
$legacy = ['offer_id' => 1, 'offer' => ['valid_from' => null, 'valid_until' => null], 'titles' => [], 'freight' => [], 'blocks' => [
    51 => ['id' => 51, 'offer_id' => 1, 'block_code' => 'warehouse.logistics', 'content' => '', 'data_json' => json_encode(['warehouse_cost_value' => '4,50', 'warehouse_inbound_cost_value' => '3', 'warehouse_outbound_cost_value' => ''])]]];
$lAfter = json_decode(Plan::build($legacy, ['warehouse' => 300])['targets'][0]['after']['data_json'], true);
$check($lAfter['warehouse_cost_value'] === '4,64' && $lAfter['warehouse_inbound_cost_value'] === '3,09' && $lAfter['warehouse_outbound_cost_value'] === '' && !isset($lAfter['warehouse_modules']), 'Altformat: Kostenfelder direkt');

if ($failures) { fwrite(STDERR, "$failures failure(s)\n"); exit(1); }
echo "offer_price_increase_test: OK\n";
