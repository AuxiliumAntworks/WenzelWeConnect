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

$raw = [
    'extra_definitions'=>$definitions,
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
foreach (['Treibstoffzuschlag', 'data-sea-extra-preset="export"', 'von den Frachtkosten', 'gemäß Vereinbarung'] as $needle) {
    if (!str_contains($form, $needle)) {
        throw new RuntimeException('Konfigurierte separate Kosten fehlen im Angebotseditor: '.$needle);
    }
}

$settings = SeaFreightRenderer::costSettingsHtml($definitions, false);
foreach (['sea_extra_definitions[', 'Preisart', 'Pauschalpreis', 'Bezugsbasis', 'Warenwert + Frachtkosten', 'Schnellauswahl', 'Hinweistext', 'data-sea-cost-add', 'sea_default_show_incoterm_legend_pdf'] as $needle) {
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
    'SeaFreightOfferService::definitionsForBlockInstance($block)' => $blockSave,
    'SeaFreightRenderer::costSettingsHtml' => $settingsView,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Integration des Seefracht-Kostenkatalogs fehlt: '.$needle);
    }
}

echo "sea_freight_cost_catalog_test: OK\n";
