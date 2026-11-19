<?php
declare(strict_types=1);
// Nutzerauftrag 11.11.2026: Leistungskatalog (Laufzeiten, Zusatzleistungen, Zuschläge) im Angebot speichern.
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferAdditionalTransitService as Transit;
use App\Services\OfferBlockDataService as Data;
use App\Services\OfferServiceCatalogSnapshot as Snapshot;
use App\Services\OfferServiceOptionsService as Options;

$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$insert->execute([7, 'Express AT', 'transit_time', 'ltl', '["AT"]', '25', 1]);
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$additional = ['id' => 10, 'offer_id' => 1, 'block_code' => 'surcharge.additional_services'];
$transit = ['id' => 11, 'offer_id' => 1, 'block_code' => 'surcharge.transit_time'];

$assert(Snapshot::applies($transit) && Snapshot::applies($additional) && Snapshot::applies(['block_code' => 'surcharge.catalog'])
    && !Snapshot::applies(['block_code' => 'surcharge.swap_fees']), 'Bausteinzuordnung');
$transitSnap = Snapshot::capture($transit);
$additionalSnap = Snapshot::capture($additional);
$ids = static function (array $s): array { $ids = array_map('intval', array_column($s['services'], 'id')); sort($ids); return $ids; };
$assert($ids($transitSnap) === [1, 2, 3, 4, 5, 6, 7], 'Vollständiger Katalog inkl. inaktiv, alle Länder');
$assert($ids($additionalSnap) === [1, 2, 3, 4, 5, 6, 7], 'Zusatzleistungen: vollständiger Katalog (weitere Laufzeiten)');

// Gleiche Ausgabe wie live, unmittelbar nach der Übernahme
$liveTransit = Options::baseOutputItems($transit, ['selected_service_id' => 7]);
$snapTransitData = ['selected_service_id' => 7, Snapshot::KEY => $transitSnap];
$assert(Options::baseOutputItems($transit, $snapTransitData) == $liveTransit, 'Laufzeit-Ausgabe mit Kopie weicht ab');
$liveAdditional = Options::outputItems($additional, []);
$snapAdditionalData = [Snapshot::KEY => $additionalSnap];
$assert(Options::outputItems($additional, $snapAdditionalData) == $liveAdditional, 'Zusatzleistungs-Ausgabe mit Kopie weicht ab');
$assert(in_array('Ladehilfe', array_column($liveAdditional, 'title'), true), 'Fixture-Ausgabe ohne Ladehilfe');

// Katalogänderung wirkt nicht mehr auf Bausteine mit Kopie, weiter auf Bestand ohne Kopie
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Zentral geändert', price_value='999' WHERE id IN (3,7)");
$assert(Options::baseOutputItems($transit, $snapTransitData)[0]['title'] === 'Express AT', 'Laufzeit-Kopie folgt dem Katalog');
$assert(Options::baseOutputItems($transit, ['selected_service_id' => 7])[0]['title'] === 'Zentral geändert', 'Bestand ohne Kopie liest nicht mehr live');
$snapTitles = array_column(Options::outputItems($additional, $snapAdditionalData), 'title');
$assert(in_array('Ladehilfe', $snapTitles, true) && !in_array('Zentral geändert', $snapTitles, true), 'Zusatzleistungs-Kopie folgt dem Katalog');
$assert(array_column(Transit::catalog($additional, $snapAdditionalData + [Snapshot::KEY => $transitSnap]), 'title') !== [], 'Weitere Laufzeiten');
$transitAlternatives = Transit::forEditing($additional, [Snapshot::KEY => $transitSnap]);
$assert(!in_array('Zentral geändert', array_column($transitAlternatives, 'title'), true), 'Weitere Laufzeiten folgen dem Katalog');

// Filter bleiben wirksam: Empfängerland und Frachtart
logisticsTestData(101, ['destinations' => ['delivery' => ['country' => 'DE']]]);
$deTitles = array_column(Options::outputItems($additional, $snapAdditionalData), 'title');
$assert(in_array('DE Extra', $deTitles, true) && !in_array('Ladehilfe', $deTitles, true), 'Länderfilter mit Kopie');
logisticsTestData(101, ['destinations' => ['delivery' => ['country' => 'AT']]]);
logisticsTestData(102, ['freight_type' => 'ftl']);
$ftlTitles = array_column(Options::outputItems($additional, $snapAdditionalData), 'title');
$assert(in_array('FTL Extra', $ftlTitles, true) && !in_array('Ladehilfe', $ftlTitles, true), 'Frachtartfilter mit Kopie');
logisticsTestData(102, ['freight_type' => 'ltl']);
$assert(!in_array('Archiviert', array_column(Options::outputItems($additional, $snapAdditionalData), 'title'), true), 'Inaktive Leistung ausgegeben');

// Übernahme (\"Übernehmen\") aus der Kopie, Katalogauswahl im Editor weiter heute
$fromCopy = array_column(Options::additionalServicesSnapshotForBlock($additional + ['data_json' => json_encode($snapAdditionalData)]), 'title');
$fromLive = array_column(Options::additionalServicesSnapshotForBlock($additional + ['data_json' => json_encode($snapAdditionalData)], true), 'title');
$assert(in_array('Ladehilfe', $fromCopy, true) && in_array('Zentral geändert', $fromLive, true), 'Übernahme/Katalogauswahl Quelle');

// Lesewege und Ergänzung
$stored = $transit + ['data_json' => json_encode($snapTransitData, JSON_UNESCAPED_UNICODE)];
$assert(Data::instanceData($stored)[Snapshot::KEY] == $transitSnap && Data::effectiveInstanceData($stored)[Snapshot::KEY] == $transitSnap, 'instanceData verliert Kopie');
$assert(Snapshot::withSnapshot($transit, $snapTransitData) === $snapTransitData, 'Bestehende Kopie überschrieben');
$assert(!array_key_exists(Snapshot::KEY, Snapshot::withSnapshot(['block_code' => 'freight.table'], [])), 'Kopie an fremdem Baustein');
$assert(Snapshot::has(Snapshot::withSnapshot($transit, [])), 'Kopie fehlt beim Ergänzen');
$assert(Snapshot::byId($snapTransitData, 7)['title'] === 'Express AT' && Snapshot::byId($snapTransitData, 99) === null, 'byId');

// Erfassungsstellen
$root = dirname(__DIR__);
$assert(str_contains((string)file_get_contents($root.'/app/Services/OfferBlockInstanceService.php'), 'OfferServiceCatalogSnapshot::withSnapshot('), 'Anlegen ohne Kopie');
$assert(str_contains((string)file_get_contents($root.'/app/Services/OfferBlockEditSaveService.php'), 'OfferServiceCatalogSnapshot::capture($block)'), 'Speichern ohne Kopie');
$assert(str_contains((string)file_get_contents($root.'/app/Services/OfferBlockTemplateService.php'), 'OfferServiceCatalogSnapshot::withSnapshot('), 'Bausteinstandard laden ohne Kopie');
echo "offer_service_catalog_snapshot_test: OK\n";
