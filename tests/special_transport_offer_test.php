<?php
declare(strict_types=1);
// Baustein „Projekt- u. Sondertransporte“ (Nutzerauftrag 26.11.2026, Nachbesserung): Adressfelder, Transportgut als
// Editor, Katalogpunkte mit Bezeichnung/Text/Aufpreis, Übernahme des Stands vom 26.11.2026, PDF/Text,
// Mandanten-Adapter, Einstellungsseite (Route/Navigation) und Verdrahtung. Ohne Datenbank.
require __DIR__.'/../app/bootstrap.php';

use App\Services\SpecialTransportOfferService as Service;
use App\Services\SpecialTransportValidationException;
use App\Views\SpecialTransportPdfRenderer as Renderer;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'OK   ' : 'FAIL ').$label.PHP_EOL;
    if (!$ok) { $failures++; }
};
$doc = static fn(string $html): string => json_encode(['blocks' => [['type' => 'paragraph', 'data' => ['text' => $html]]]], JSON_UNESCAPED_UNICODE);

// Grundwerte: 6/14 Punkte, alle Standard, Bezeichnung + Text, kein Aufpreis.
$catalog = Service::defaultCatalog();
$check(count($catalog['included']) === 6 && count($catalog['excluded']) === 14, 'Grundwerte 6/14 Punkte');
$check(array_sum(array_map(static fn(array $i): int => (int)$i['enabled'], array_merge($catalog['included'], $catalog['excluded']))) === 20, 'alle Grundwerte Standard');
$demurrage = $catalog['excluded'][3];
$check($demurrage['title'] === 'Standgeld' && str_starts_with($demurrage['text'], 'je angefangene Stunde') && $demurrage['surcharge'] === '', 'Standgeld: Bezeichnung + Text');

// Übernahme des Stands vom 26.11.2026 (Migration 560 / gespeichertes Angebot).
$legacyCatalog = ['included' => [['code' => 'permits', 'text' => 'Genehmigungen', 'has_value' => false, 'value' => '', 'enabled' => true]],
    'excluded' => [['code' => 'demurrage', 'text' => 'Standgeld', 'has_value' => true, 'value' => 'je LKW € 115,00', 'enabled' => false]]];
$converted = Service::catalog($legacyCatalog);
$check($converted['included'][0]['title'] === 'Genehmigungen' && $converted['included'][0]['text'] === '', 'Alt: Text → Bezeichnung');
$check($converted['excluded'][0]['title'] === 'Standgeld' && $converted['excluded'][0]['text'] === 'je LKW € 115,00' && $converted['excluded'][0]['enabled'] === false, 'Alt: Wert → Text, Standard erhalten');
$migration560 = (string)file_get_contents(__DIR__.'/../_database/migrations/560_offer_special_transport_block.sql');
preg_match("/'(\\{\"editor\":\"special_transport\".*?\\}\\}\\})'/s", $migration560, $m);
$check(Service::catalog(json_decode($m[1] ?? '{}', true)['special_transport']['catalog'] ?? null) === $catalog, 'Katalog aus Migration 560 = Grundwerte im neuen Format');
$legacyOffer = ['lists_saved' => true, 'transports' => [['loading_place' => 'A-1220 Wien, Donau 289', 'unloading_place' => 'Hamburg', 'goods' => 'Ponton', 'price' => '5450']],
    'included' => $legacyCatalog['included'], 'excluded' => []];
$legacy = Service::effectiveData($legacyOffer);
$check($legacy['transports'][0]['loading_name'] === 'A-1220 Wien, Donau 289' && $legacy['transports'][0]['unloading_name'] === 'Hamburg', 'Alt: Lade-/Entladestelle → Standortname');
$check($legacy['transports'][0]['goods'] === 'Ponton' && $legacy['included'][0]['title'] === 'Genehmigungen', 'Alt: Transportgut und Punkte lesbar');
$check(str_contains(Renderer::html($legacyOffer, null, 10.0), '4 ×') === false && str_contains(Renderer::html($legacyOffer, null, 10.0), 'A-1220 Wien, Donau 289'), 'Alt: PDF unverändert lesbar');

// Zahlen.
foreach (['5.450' => '5450', '5.450,50' => '5450.5', '1,6' => '1.6', '1.6' => '1.6', '17' => '17', '€ 1.250,00' => '1250', '5 %' => '5', '0,5' => '0.5'] as $in => $out) {
    $check(Service::number((string)$in) === $out, 'Zahl '.$in.' → '.$out);
}
foreach (['abc', '1,2,3', '-5', ''] as $bad) { $check(Service::number($bad) === null, 'ungültige Zahl „'.$bad.'“'); }
$check(Service::surchargeText(['surcharge' => '115', 'surcharge_unit' => 'eur']) === '€ 115,00' && Service::surchargeText(['surcharge' => '5.5', 'surcharge_unit' => 'percent']) === '5,5 %' && Service::surchargeText(['surcharge' => '']) === '', 'Aufpreis € / %');

// Adresse: „Standortname, Straße, PLZ Ort, Land“ mit ausgeschriebenem Land.
$t = ['loading_name' => 'Polizeisteg', 'loading_street' => 'An der unteren alten Donau 289', 'loading_zip' => '1220', 'loading_city' => 'Wien', 'loading_country' => 'AT'] + Service::emptyTransport();
$check(Service::placeLine($t, 'loading') === 'Polizeisteg, An der unteren alten Donau 289, 1220 Wien, Österreich', 'Adresszeile mit Land');
$check(Service::placeLine(['loading_city' => 'Graz'] + Service::emptyTransport(), 'loading') === 'Graz', 'Adresszeile nur Ort');

// Speichern.
$post = [
    'special_transport_present' => '1',
    'special_transport_transports' => [
        ['loading_name' => 'Polizeisteg', 'loading_street' => 'An der unteren alten Donau 289', 'loading_zip' => '1220', 'loading_city' => 'Wien', 'loading_country' => 'at',
         'unloading_name' => 'Kamerunkai', 'unloading_zip' => '20457', 'unloading_city' => 'Hamburg', 'unloading_country' => 'DE', 'loading_date' => 'KW 05 / KW06 2027',
         'goods' => $doc('Ponton <b>+ Zubehör</b> {offer.number}'), 'quantity' => '4', 'weight' => '17', 'length' => '20', 'width' => '3', 'height' => '1,6',
         'price_label' => 'indication', 'price' => '5.450,00', 'price_note' => 'auf direkter Strecke je Transport', 'notes' => $doc('Standfläche frei')],
        ['loading_country' => 'AT', 'price_label' => 'freight', 'goods' => '{"blocks":[]}', 'notes' => ''],
    ],
    'special_transport_included' => [
        ['code' => 'special_trailer', 'title' => 'Transporte auf Spezialaufliegern', 'text' => '', 'surcharge' => '', 'surcharge_unit' => 'eur', 'custom' => '0', 'enabled' => '1'],
        ['code' => 'permits', 'title' => 'Genehmigungen', 'text' => '', 'surcharge' => '', 'surcharge_unit' => 'eur', 'custom' => '0', 'enabled' => '0'],
        ['code' => '', 'title' => 'Eigener Punkt', 'text' => $doc('mit <i>Text</i>'), 'surcharge' => '', 'surcharge_unit' => 'eur', 'custom' => '1', 'enabled' => '1'],
        ['code' => '', 'title' => '', 'text' => '', 'surcharge' => '', 'surcharge_unit' => 'eur', 'custom' => '1', 'enabled' => '1'],
    ],
    'special_transport_excluded' => [
        ['code' => 'demurrage', 'title' => 'Standgeld', 'text' => $doc('je LKW pro angefangene halbe Stunde'), 'surcharge' => '115', 'surcharge_unit' => 'eur', 'custom' => '0', 'enabled' => '1'],
        ['code' => 'police', 'title' => 'Polizeibegleitung', 'text' => '', 'surcharge' => '5', 'surcharge_unit' => 'percent', 'custom' => '0', 'enabled' => '1'],
    ],
];
$saved = Service::dataFromPost($post, [], $catalog);
$check(count($saved['transports']) === 1, 'leerer Transport (nur Land/Preisart) entfällt');
$t = $saved['transports'][0];
$check($t['loading_country'] === 'AT' && $t['price'] === '5450' && $t['height'] === '1.6', 'Land/Zahlen kanonisch');
$check(count($saved['included']) === 3 && $saved['included'][1]['enabled'] === false && $saved['included'][2]['custom'] === true, 'Punkte gespeichert, leerer entfällt');
$check($saved['excluded'][1]['surcharge'] === '5' && $saved['excluded'][1]['surcharge_unit'] === 'percent', 'Aufpreis % gespeichert');

// Prüfung: Feldnamen für Transport- und Punktfehler.
$cases = [
    ['special_transport_transports', 0, 'price', '12,3,4', 'special_transport_transports[0][price]', 'Transport 1:'],
    ['special_transport_transports', 0, 'goods', '{"blocks":"x"}', 'special_transport_transports[0][goods]', 'Transport 1:'],
    ['special_transport_excluded', 1, 'surcharge', 'fünf', 'special_transport_excluded[1][surcharge]', 'Punkt 2:'],
];
foreach ($cases as [$list, $row, $field, $value, $expected, $prefix]) {
    $bad = $post; $bad[$list][$row][$field] = $value;
    try { Service::dataFromPost($bad, [], $catalog); $check(false, 'Prüfung '.$field); }
    catch (SpecialTransportValidationException $e) { $check($e->field() === $expected && str_starts_with($e->getMessage(), $prefix), 'Prüfung '.$field.' → '.$e->field()); }
}
$bad = $post; $bad['special_transport_excluded'][1]['surcharge'] = 'fünf';
$form = Service::formDataFromPost($bad);
$check($form['excluded'][1]['surcharge'] === 'fünf' && $form['transports'][0]['loading_name'] === 'Polizeisteg', 'Eingaben nach Fehler erhalten');

// Katalog von der Einstellungsseite.
$catalogPost = ['special_transport_catalog_present' => '1', 'special_transport_catalog' => [
    'included' => [['code' => 'x', 'title' => 'Neu', 'text' => $doc('Text'), 'surcharge' => '10,5', 'surcharge_unit' => 'percent', 'enabled' => '0']],
]];
$posted = Service::catalogFromPost($catalogPost);
$check($posted['excluded'] === [] && $posted['included'][0]['surcharge'] === '10.5' && $posted['included'][0]['enabled'] === false && !isset($posted['included'][0]['custom']), 'Katalog gespeichert (leere Liste bleibt leer)');
$catalogPost['special_transport_catalog']['included'][0]['surcharge'] = 'x';
try { Service::catalogFromPost($catalogPost); $check(false, 'Katalog-Prüfung'); }
catch (SpecialTransportValidationException $e) { $check($e->field() === 'special_transport_catalog[included][0][surcharge]', 'Katalog-Prüfung Aufpreis'); }

// Katalog → Instanz.
$own = ['included' => [['code' => 'x', 'title' => 'Nur Test', 'text' => '', 'surcharge' => '', 'surcharge_unit' => 'eur', 'enabled' => '1']], 'excluded' => []];
$effective = Service::effectiveData(['catalog' => $own]);
$check(count($effective['included']) === 1 && $effective['excluded'] === [] && $effective['included'][0]['custom'] === false, 'Instanzkatalog verwendet');
$check(Service::effectiveData($effective) === $effective, 'effectiveData wiederholbar');
$block = ['library_default_data_json' => json_encode(['special_transport' => ['catalog' => $own]])];
$check(count(Service::forBlock($block, [])['included']) === 1 && count(Service::forBlock($block, ['special_transport' => $saved])['included']) === 3, 'Vorlage vs. Angebotsstand');

// PDF: ein Renderer-Aufruf für alle Editor-Texte; Icon aus der zentralen Liste; Aufpreis rechtsbündig.
$calls = [];
$richText = static function (string $text) use (&$calls): string { $calls[] = $text; return editorjs_html($text); };
$html = Renderer::html($saved, $richText, 10.0);
$check(count($calls) === 1, 'ein Aufruf des Textrenderers je Baustein');
$check(str_contains($calls[0], '{offer.number}'), 'Variablen gehen an den Textrenderer');
$check(str_contains($html, 'Polizeisteg, An der unteren alten Donau 289, 1220 Wien, Österreich') && str_contains($html, 'Kamerunkai, 20457 Hamburg, Deutschland'), 'PDF Adressen');
$check(str_contains($html, '4 × Ponton <b>+ Zubehör</b> {offer.number} je 17 t, L×B×H 20 × 3 × 1,6 m'), 'PDF Transportgut mit Inline-Formatierung');
$check(str_contains($html, 'Preisindikation lt. heutigem Kostenniveau:') && str_contains($html, '€ 5.450,00') && str_contains($html, 'class="pdf-table-numeric"'), 'PDF Preis rechtsbündig');
$check(str_contains($html, 'Standfläche frei'), 'PDF Hinweis');
$check(substr_count($html, '<img ') === 4 && substr_count($html, 'class="data service-options-compact"') === 2, 'Listen als Aufzählung mit zentralem Listen-Icon je angehaktem Punkt (4)');
$check(str_contains($html, '<th colspan="2"') && str_contains($html, '<td colspan="3"') && !str_contains($html, 'table-layout:fixed;font-size:9.70pt'), 'Icon-Spalte schmal, Bezeichnung und Text in derselben Spalte');
$check(str_contains($html, '>In der Frachtpauschale inkludiert</th>') && str_contains($html, '>Aufpreis</th>') && str_contains($html, '<hr '), 'Tabellenkopf Listentitel | Aufpreis mit Linie');
$check(preg_match('/data-special-transport-list="included".*?<th class="pdf-table-numeric"[^>]*><\/th>/s', $html) === 1, 'ohne Aufpreise leere Aufpreis-Überschrift');
$check(str_contains($html, 'font-weight:bold;color:#111429;margin:0 0 2px 0;') && str_contains($html, 'color:#4b5563'), 'Bezeichnung fett, Text grau wie Zusatzleistungen');
$check(str_contains($html, '€ 115,00') && str_contains($html, '5 %') && str_contains($html, 'je LKW pro angefangene halbe Stunde') && str_contains($html, 'mit <i>Text</i>'), 'PDF Punkte mit Text und Aufpreis');
$check(!str_contains($html, '>Genehmigungen<'), 'abgewählter Punkt nicht im PDF');
$check(!str_contains($html, '@@STP'), 'keine Trennmarken im PDF');
$fallbackCalls = 0;
$odd = static function (string $text) use (&$fallbackCalls): string { $fallbackCalls++; return '<div>'.strip_tags(editorjs_html($text)).'</div>'; };
$fallbackHtml = Renderer::html($saved, $odd, 10.0);
$check($fallbackCalls > 1 && str_contains($fallbackHtml, 'Standfläche frei') && str_contains($fallbackHtml, 'je LKW pro angefangene halbe Stunde') && str_contains($fallbackHtml, '•'), 'Rückfall: Einzelaufrufe und Aufzählungszeichen, wenn Trennung nicht gelingt');
$small = Renderer::html($saved, null, 10.0, 7.0);
$check(str_contains($small, 'font-size:9.70pt') && str_contains($small, 'font-size:7.00pt'), 'Schriftgrößen wie Zusatzleistungen (Basis −0,3, Beschreibung −0,2, Minimum 7,0)');
$check(!str_contains(Renderer::html(Service::dataFromPost(array_replace_recursive($post, ['special_transport_transports' => [0 => ['notes' => '<script>x</script>']]]), [], $catalog), null, 10.0), '<script>'), 'Hinweis als Text maskiert');
$two = $saved; $two['transports'][] = ['goods' => 'Trafo'] + Service::emptyTransport();
$check(str_contains(Renderer::html($two, null, 10.0), 'Transport 02'), 'mehrere Transporte nummeriert');
$check(Renderer::html(['lists_saved' => true, 'included' => [], 'excluded' => []], null, 10.0) === '', 'leerer Baustein ohne Ausgabe');
$plain = Renderer::plain($saved);
$check(str_contains($plain, 'Ladestelle: Polizeisteg, An der unteren alten Donau 289, 1220 Wien, Österreich') && str_contains($plain, '- Standgeld: je LKW pro angefangene halbe Stunde (€ 115,00)') && str_contains($plain, '- Polizeibegleitung (5 %)'), 'Textfassung');

// Verdrahtung.
$library = ['code' => 'special.transport', 'config_json' => '{"editor":"special_transport"}'];
$check(\App\Services\OfferBlockEditorRegistry::kind($library) === 'special_transport', 'Registry');
$check(\App\Services\OfferStructureService::superblockAreaForChild('special_transport') === 'logistics_container', 'Struktur unter Logistik');
$check((\App\Services\OfferServiceGroupPolicy::KINDS['special_transport'] ?? '') === 'Projekt- u. Sondertransporte', 'Leistungsart');
$routes = (string)file_get_contents(__DIR__.'/../app/Http/routes.php');
$check(substr_count($routes, "'/system/settings/special-transport', [\\App\\Http\\Controller\\SpecialTransportSettingsController::class, 'index'], 'offers.blocks', tenantReady: true") === 2, 'Route GET/POST mit Recht offers.blocks wie Bausteinpflege');
$catalogSource = (string)file_get_contents(__DIR__.'/../app/Admin/SettingsNavigationCatalog.php');
$check(str_contains($catalogSource, "['/system/settings/special-transport','Projekt- u. Sondertransporte'"), 'Einstellungsnavigation: Eintrag');
$check(\App\Admin\SettingsNavigationCatalog::scopeCode('/system/settings/special-transport') === 'G', 'Einstellungsnavigation: global');
$check(strpos($catalogSource, "settings/special-transport','Projekt") > strpos($catalogSource, "settings/intermodal-terminals','Intermodal-Umschlagplätze"), 'Position nach Intermodal-Umschlagplätze');
$blocksView = (string)file_get_contents(__DIR__.'/../app/Views/settings/blocks.php');
$check(!str_contains($blocksView, 'catalog-settings.php') && str_contains($blocksView, '/system/settings/special-transport'), 'Bausteinpflege verweist auf die Einstellungsseite');
$action = (string)file_get_contents(__DIR__.'/../app/Services/OfferBlockCatalogActionService.php');
$check(!str_contains($action, 'SpecialTransportOfferService::catalogFromPost'), 'Bausteinpflege überschreibt den Katalog nicht');

// Einheiten des Aufpreises (Nutzerentscheidung 26.11.2026): eigene globale Liste, Grundwerte, Kopie im Angebot.
$check(array_column(Service::defaultUnits(), 'label') === ['€ pauschal', '%', 'je Std. und Fahrzeug', 'je Tag und Fahrzeug'], 'Grundwerte der Einheiten');
$check(Service::catalog($legacyCatalog)['units'] === Service::defaultUnits(), 'Katalog ohne Einheiten (Mig. 560) → Grundwerte');
$unitPost = ['special_transport_catalog_present' => '1', 'special_transport_units_present' => '1', 'special_transport_catalog' => [
    'units' => [['code' => 'eur', 'label' => '€ pauschal', 'text' => '€ {betrag}'], ['code' => '', 'label' => 'je Kran-Std.', 'text' => '€ {betrag} je Kranstunde'], ['code' => '', 'label' => 'auf Anfrage', 'text' => 'auf Anfrage']],
    'included' => [['title' => 'Kran', 'surcharge' => '220', 'surcharge_unit' => 'je_kran_std', 'enabled' => '1']],
    'excluded' => [['title' => 'Polizei', 'surcharge' => '', 'surcharge_unit' => 'auf_anfrage', 'enabled' => '1']],
]];
$unitCatalog = Service::catalogFromPost($unitPost);
$check(array_column($unitCatalog['units'], 'code') === ['eur', 'je_kran_std', 'auf_anfrage'], 'neue Einheiten mit Code aus der Bezeichnung');
$unitEffective = Service::effectiveData(['catalog' => $unitCatalog]);
$check(Service::surchargeParts($unitEffective['included'][0]) === ['amount' => '€ 220,00', 'unit' => 'je Kranstunde'], 'Betrag und Einheit getrennt');
$check(Service::surchargeText($unitEffective['excluded'][0]) === 'auf Anfrage', 'Ausgabetext ohne {betrag} ohne Betrag');
$unitHtml = Renderer::html($unitEffective, null, 10.0, 9.0);
$check(str_contains($unitHtml, '>€ 220,00</div><div style="font-size:80%;font-weight:normal;text-align:right;">je Kranstunde</div>'), 'PDF: Betrag fett, Einheit klein darunter, rechts');
$bad = $unitPost; $bad['special_transport_catalog']['units'][1]['text'] = '';
try { Service::catalogFromPost($bad); $check(false, 'Einheit ohne Ausgabetext'); }
catch (SpecialTransportValidationException $e) { $check($e->field() === 'special_transport_catalog[units][1][text]', 'Einheit ohne Ausgabetext abgelehnt'); }
$bad = $unitPost; unset($bad['special_transport_catalog']['units'][1]);
try { Service::catalogFromPost($bad); $check(false, 'entfernte Einheit in Verwendung'); }
catch (SpecialTransportValidationException $e) { $check($e->field() === 'special_transport_catalog[included][0][surcharge_unit]', 'entfernte, noch verwendete Einheit abgelehnt'); }
$bad = $unitPost; $bad['special_transport_catalog']['units'] = []; $bad['special_transport_catalog']['included'] = []; $bad['special_transport_catalog']['excluded'] = [];
try { Service::catalogFromPost($bad); $check(false, 'leere Einheitenliste'); } catch (SpecialTransportValidationException) { $check(true, 'leere Einheitenliste abgelehnt'); }
// Angebot: Ausgabetext beim Speichern als Kopie; später entfernte Einheit bleibt im Angebot lesbar.
$offerSaved = Service::dataFromPost(['special_transport_present' => '1', 'special_transport_included' => [['title' => 'Kran', 'surcharge' => '220', 'surcharge_unit' => 'je_kran_std', 'enabled' => '1']]], [], $unitCatalog);
$check($offerSaved['included'][0]['surcharge_template'] === '€ {betrag} je Kranstunde', 'Ausgabetext als Kopie im Angebot');
$check(Service::surchargeText(Service::effectiveData($offerSaved, Service::defaultCatalog())['included'][0]) === '€ 220,00 je Kranstunde', 'Kopie gilt, wenn Einheit aus der Liste entfernt wurde');
$paket4 = Service::effectiveData(['lists_saved' => true, 'included' => [['title' => 'Polizei', 'surcharge' => '5', 'surcharge_unit' => 'percent', 'enabled' => '1']], 'excluded' => []]);
$check(Service::surchargeText($paket4['included'][0]) === '5 %', 'Stand Paket 4 (Einheit %) bleibt lesbar');
$check(str_contains(Renderer::html($saved, null, 10.0), 'font-weight:normal;font-size:'), 'beschreibender Text ausdrücklich nicht fett');

// Mandanten-Adapter.
$adapter = new \App\Tenancy\TenantOfferPdfSpecialTransport();
$prepared = $adapter->prepare(['data_json' => '{}', 'library_default_data_json' => json_encode(['special_transport' => ['catalog' => $legacyCatalog]])], ['page_break_mode' => 'before']);
$check($prepared['included'][0]['title'] === 'Genehmigungen' && $prepared['page_break_mode'] === 'before', 'Mandant: alter Katalog aus Vorlage lesbar');
$prepared = $adapter->prepare(['data_json' => json_encode(['special_transport' => $saved])], ['special_transport' => $saved]);
$check($prepared['transports'][0]['loading_city'] === 'Wien', 'Mandant: Angebotsstand');
foreach ([['special_transport' => ['transports' => 'x']], ['special_transport' => ['a', 'b']], ['special_transport' => ['catalog' => 'x']], ['special_transport' => ['transports' => [['notes' => str_repeat('x', 200001)]]]]] as $i => $invalid) {
    try { $adapter->prepare(['data_json' => '{}'], $invalid); $check(false, 'Mandant: ungültige Daten '.$i); }
    catch (\DomainException) { $check(true, 'Mandant: ungültige Daten '.$i.' abgelehnt'); }
}

echo $failures === 0 ? "Alle Prüfungen bestanden.\n" : $failures." Prüfung(en) fehlgeschlagen.\n";
exit($failures === 0 ? 0 : 1);
