<?php
declare(strict_types=1);

require __DIR__.'/../app/bootstrap.php';

use App\Services\SeaFreightOfferService;
use App\Services\SeaFreightRenderer;

$definitions = SeaFreightOfferService::definitionsFromPost([
    [
        'code'=>'fuel_percent',
        'title'=>'Treibstoffzuschlag',
        'note'=>'gemäß Vereinbarung',
        'mode'=>'percent',
        'value'=>'2.5',
        'unit'=>'%',
        'basis'=>'freight_costs',
        'preset'=>'export',
        'sort_order'=>'20',
    ],
    [
        'code'=>'insurance',
        'title'=>'Transportversicherung',
        'mode'=>'permille',
        'value'=>'3',
        'unit'=>'‰',
        'basis'=>'goods_and_freight',
        'preset'=>'both',
        'sort_order'=>'10',
    ],
    [
        'code'=>'bol',
        'title'=>'Bill of Lading',
        'mode'=>'flat',
        'value'=>'75',
        'unit'=>'EUR',
        'basis'=>'none',
        'preset'=>'export',
        'sort_order'=>'30',
    ],
]);

if (array_keys($definitions) !== ['insurance', 'fuel_percent', 'bol']) {
    throw new RuntimeException('Separate Kosten werden nicht anhand ihrer Sortierung normalisiert.');
}
if (SeaFreightOfferService::basisLabel('goods_and_freight') !== 'von Warenwert und Frachtkosten') {
    throw new RuntimeException('Bezugsbasis für Warenwert und Frachtkosten fehlt.');
}

$carrierOptions = SeaFreightOfferService::carrierOptionsFromPost([
    ['name'=>'MAERSK LINE'], ['name'=>'MSC'], ['name'=>'maersk line'],
]);
if ($carrierOptions !== ['MAERSK LINE', 'MSC']) {
    throw new RuntimeException('Carrier-Katalog wird nicht eindeutig normalisiert.');
}
$incotermDefinitions = SeaFreightOfferService::incotermDefinitionsFromPost([
    ['code'=>'FCA', 'description'=>'Frei Frachtführer kundenspezifisch', 'origin_enabled'=>'1', 'sort_order'=>10],
    ['code'=>'CFR', 'description'=>'Kosten und Fracht bis Hafen', 'origin_enabled'=>'1', 'destination_enabled'=>'1', 'sort_order'=>20],
    ['code'=>'DAP', 'description'=>'Geliefert benannter Zielort', 'destination_enabled'=>'1', 'sort_order'=>30],
]);
if (($incotermDefinitions['FCA']['destination_enabled'] ?? true) !== false
    || ($incotermDefinitions['DAP']['origin_enabled'] ?? true) !== false
    || ($incotermDefinitions['CFR']['description'] ?? '') !== 'Kosten und Fracht bis Hafen') {
    throw new RuntimeException('Abgangs-/Zielarten werden nicht mit Beschreibung und Gültigkeitsbereich normalisiert.');
}

$changedLibraryDefinitions = [[
    'code'=>'new_library_cost', 'title'=>'Neue Stammdatenkosten', 'mode'=>'flat', 'value'=>'99',
    'unit'=>'EUR', 'basis'=>'none', 'preset'=>'none', 'sort_order'=>10,
]];
$block = ['library_default_data_json'=>json_encode(['sea_freight'=>['extra_definitions'=>$changedLibraryDefinitions]], JSON_UNESCAPED_UNICODE)];
$snapshotDefinitions = SeaFreightOfferService::definitionsForOfferData(['extra_definitions'=>$definitions], $block);
if (isset($snapshotDefinitions['new_library_cost']) || !isset($snapshotDefinitions['insurance'])) {
    throw new RuntimeException('Bestehende Angebote müssen ihren Kostenkatalog als Snapshot behalten.');
}
$libraryDefinitions = SeaFreightOfferService::definitionsForOfferData([], $block);
if (!isset($libraryDefinitions['new_library_cost'])) {
    throw new RuntimeException('Alte Angebotsdaten ohne Snapshot verwenden nicht den aktuellen Kostenkatalog.');
}
$legacyInstanceDefinitions = SeaFreightOfferService::definitionsForBlockInstance($block + ['data_json'=>json_encode(['sea_freight'=>['relations'=>[]]])]);
if (!isset($legacyInstanceDefinitions['new_library_cost'])) {
    throw new RuntimeException('Bestehende Instanzen ohne Kostensnapshot verwenden nicht den aktuellen Stammdatenkatalog.');
}
$snapshotBlock = $block + ['data_json'=>json_encode(['sea_freight'=>['extra_definitions'=>$definitions]])];
$storedInstanceDefinitions = SeaFreightOfferService::definitionsForBlockInstance($snapshotBlock);
if (!isset($storedInstanceDefinitions['insurance']) || isset($storedInstanceDefinitions['new_library_cost'])) {
    throw new RuntimeException('Gespeicherter Kostensnapshot wird durch spätere Stammdaten ersetzt.');
}

$catalogBlock = ['library_default_data_json'=>json_encode(['sea_freight'=>[
    'carrier_options'=>$carrierOptions,
    'incoterm_definitions'=>$incotermDefinitions,
]], JSON_UNESCAPED_UNICODE)];
$libraryCatalogs = SeaFreightOfferService::catalogsForOfferData([], $catalogBlock);
if ($libraryCatalogs['carrier_options'] !== ['MAERSK LINE', 'MSC'] || !isset($libraryCatalogs['incoterm_definitions']['CFR'])) {
    throw new RuntimeException('Alte Angebotsdaten ohne Katalogsnapshot verwenden nicht die aktuellen Seefracht-Stammdaten.');
}
$snapshotCatalogs = SeaFreightOfferService::catalogsForOfferData([
    'carrier_options'=>['ONE'],
    'incoterm_definitions'=>[['code'=>'FOB', 'description'=>'Frei an Bord', 'origin_enabled'=>1, 'destination_enabled'=>1]],
], $catalogBlock);
if ($snapshotCatalogs['carrier_options'] !== ['ONE'] || isset($snapshotCatalogs['incoterm_definitions']['CFR'])) {
    throw new RuntimeException('Gespeicherte Seefracht-Kataloge werden durch spätere Stammdaten ersetzt.');
}

$raw = [
    'extra_definitions'=>$definitions,
    'carrier_options'=>$carrierOptions,
    'incoterm_definitions'=>$incotermDefinitions,
    'valid_until'=>'2026-12-31',
    'relations'=>[[
        'origin_incoterm'=>'FCA',
        'origin_place'=>'Graz',
        'destination_incoterm'=>'DAP',
        'destination_place'=>'Hamburg',
        'price'=>'1200',
        'extras'=>[
            'insurance'=>['enabled'=>'1','value'=>'3'],
            'fuel_percent'=>['enabled'=>'1','value'=>'2.5'],
            'bol'=>['enabled'=>'1','value'=>'75'],
        ],
    ]],
];

$pdf = SeaFreightRenderer::pdfHtml($raw);
foreach (['3 ‰ von Warenwert und Frachtkosten', '2,5 % von den Frachtkosten · gemäß Vereinbarung', 'EUR 75,00'] as $needle) {
    if (!str_contains($pdf, $needle)) {
        throw new RuntimeException('Konfigurierter Preistext fehlt im Seefracht-PDF: '.$needle);
    }
}

$form = SeaFreightRenderer::formHtml($raw);
foreach (['Treibstoffzuschlag', 'data-sea-extra-preset="export"', 'von den Frachtkosten', 'gemäß Vereinbarung', 'name="sea_relations[0][carrier]"', '>MAERSK LINE</option>', '>MSC</option>', 'FCA – Frei Frachtführer kundenspezifisch', 'DAP – Geliefert benannter Zielort'] as $needle) {
    if (!str_contains($form, $needle)) {
        throw new RuntimeException('Konfigurierte separate Kosten fehlen im Angebotseditor: '.$needle);
    }
}
$originSelectStart = strpos($form, 'name="sea_relations[0][origin_incoterm]"');
$destinationSelectStart = strpos($form, 'name="sea_relations[0][destination_incoterm]"');
$originSelect = $originSelectStart !== false ? substr($form, $originSelectStart, (int)(strpos($form, '</select>', $originSelectStart) - $originSelectStart)) : '';
$destinationSelect = $destinationSelectStart !== false ? substr($form, $destinationSelectStart, (int)(strpos($form, '</select>', $destinationSelectStart) - $destinationSelectStart)) : '';
if (!str_contains($originSelect, 'value="FCA"') || !str_contains($originSelect, 'value="CFR"') || str_contains($originSelect, 'value="DAP"')) {
    throw new RuntimeException('Das Auswahlfeld für die Abgangsart beachtet die gepflegten Freigaben nicht.');
}
if (!str_contains($destinationSelect, 'value="DAP"') || !str_contains($destinationSelect, 'value="CFR"') || str_contains($destinationSelect, 'value="FCA"')) {
    throw new RuntimeException('Das Auswahlfeld für die Zielart beachtet die gepflegten Freigaben nicht.');
}
$legacyCarrierRaw = $raw;
$legacyCarrierRaw['relations'][0]['carrier'] = 'HAPAG-LLOYD ALT';
if (!str_contains(SeaFreightRenderer::formHtml($legacyCarrierRaw), 'HAPAG-LLOYD ALT (gespeichert)')) {
    throw new RuntimeException('Ein gespeicherter Carrier außerhalb des aktuellen Katalogs geht im Auswahlfeld verloren.');
}
if (!str_contains($pdf, 'FCA – Frei Frachtführer kundenspezifisch') || !str_contains($pdf, 'DAP – Geliefert benannter Zielort')) {
    throw new RuntimeException('Die PDF-Legende verwendet nicht die gepflegten Beschreibungen der Abgangs-/Zielarten.');
}

$settings = SeaFreightRenderer::costSettingsHtml($definitions, false, $carrierOptions, $incotermDefinitions);
foreach (['sea_extra_definitions[', 'Preisart', 'Pauschalpreis', 'Bezugsbasis', 'Warenwert + Frachtkosten', 'Schnellauswahl', 'Hinweistext', 'data-sea-cost-add', 'sea_default_show_incoterm_legend_pdf', 'sea_carrier_options_present', 'sea_carrier_options[', 'data-sea-carrier-add', 'sea_incoterm_definitions_present', 'sea_incoterm_definitions[', 'data-sea-incoterm-add', 'Abgangs- und Zielarten', 'Frei Frachtführer kundenspezifisch', '> Abgang</label>', '> Ziel</label>'] as $needle) {
    if (!str_contains($settings, $needle)) {
        throw new RuntimeException('Wartung separater Kosten in den Bausteineinstellungen fehlt: '.$needle);
    }
}
if (str_contains($settings, 'name="sea_default_show_incoterm_legend_pdf" value="1" checked')) {
    throw new RuntimeException('Deaktivierte Standard-Legende wird in den Bausteineinstellungen als aktiv angezeigt.');
}

$root = dirname(__DIR__);
$catalogAction = (string)file_get_contents($root.'/app/Services/OfferBlockCatalogActionService.php');
$blockSave = (string)file_get_contents($root.'/app/Services/OfferBlockEditSaveService.php');
$settingsView = (string)file_get_contents($root.'/app/Views/settings/blocks.php');
foreach ([
    'SeaFreightOfferService::definitionsFromPost' => $catalogAction,
    'SeaFreightOfferService::carrierOptionsFromPost' => $catalogAction,
    'SeaFreightOfferService::incotermDefinitionsFromPost' => $catalogAction,
    'SeaFreightOfferService::definitionsForBlockInstance($block)' => $blockSave,
    'SeaFreightOfferService::catalogsForBlockInstance($block)' => $blockSave,
    'SeaFreightRenderer::costSettingsHtml' => $settingsView,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Integration des Seefracht-Kostenkatalogs fehlt: '.$needle);
    }
}

echo "sea_freight_cost_catalog_test: OK\n";
