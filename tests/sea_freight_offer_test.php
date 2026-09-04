<?php

declare(strict_types=1);

require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferBlockEditorRegistry;
use App\Services\SeaFreightOfferService;
use App\Services\SeaFreightRenderer;

$raw = [
    'valid_until' => '2026-06-30',
    'validity_basis' => 'shipment',
    'relations' => [[
        'origin_incoterm' => 'FCA',
        'origin_place' => '8600 Bruck/Mur',
        'destination_incoterm' => 'DAP',
        'destination_place' => 'Maseru, Lesotho',
        'quantity' => '1',
        'container_size' => '20',
        'container_type' => 'DC',
        'price' => '4.950',
        'currency' => 'EUR',
        'handling' => 'loading_site',
        'free_time_hours' => '2',
        'routing' => 'Bruck/Mur – Bremerhaven – Durban – Maseru',
        'transit_days' => '40',
        'carrier' => 'MAERSK LINE',
        'extras' => [
            'bill_of_lading' => ['enabled' => '1', 'value' => '75'],
            'export_declaration' => ['enabled' => '1', 'value' => '65'],
            'insurance' => ['enabled' => '1', 'value' => '3'],
        ],
    ]],
];

$data = SeaFreightOfferService::effectiveData($raw);
$relation = $data['relations'][0] ?? [];
if (($relation['origin_incoterm'] ?? '') !== 'FCA' || ($relation['destination_incoterm'] ?? '') !== 'DAP') {
    throw new RuntimeException('Seefracht-Incoterms werden nicht korrekt normalisiert.');
}
if (empty($relation['extras']['insurance']['enabled'])) {
    throw new RuntimeException('Ausgewählte Seefracht-Zusatzkosten gehen bei der Normalisierung verloren.');
}

$pdf = SeaFreightRenderer::pdfHtml($data);
foreach (['FCA 8600 Bruck/Mur', 'DAP Maseru, Lesotho', 'data-sea-origin="1"', 'data-sea-destination="1"', 'EUR 4.950,00', '20 ft DC', 'MAERSK LINE', 'ca. 40 Tage', 'Bill of Lading', '3 ‰', '30.06.2026 (Verschiffungsdatum)', 'Incoterms® 2020:', 'FCA – Frei Frachtführer', 'DAP – Geliefert benannter Ort', 'font-size:6.5pt', 'data-sea-transport-details="1"', 'data-sea-separate-costs="1"', 'font-size:10.00pt', '<strong>Anzahl Lademittel:</strong>', '<strong>Lademittel:</strong>', '<strong>Container-Verladung:</strong>', 'durch die Ladestelle, innerhalb von 2 Stunden.', '<strong>Routing:</strong>', '<strong>Laufzeit:</strong>', '<strong>Carrier:</strong>', '<strong>Bill of Lading:</strong>', '<strong>Ausfuhranmeldung:</strong>', '<strong>Transportversicherung', 'text-align:right'] as $expected) {
    if (!str_contains($pdf, $expected)) {
        throw new RuntimeException('Seefracht-PDF-Ausgabe fehlt: '.$expected);
    }
}
if (str_contains($pdf, 'FCA 8600 Bruck/Mur – DAP Maseru, Lesotho')) {
    throw new RuntimeException('Abgang und Ziel der Seefracht stehen weiterhin in derselben PDF-Zeile.');
}
if (str_contains($pdf, 'Separat:') || str_contains($pdf, 'Seperat:')) {
    throw new RuntimeException('Die entfernte Zwischenüberschrift für separate Kosten wird weiterhin ausgegeben.');
}

$plain = SeaFreightRenderer::plain($data);
if (!str_contains($plain, 'Bruck/Mur – Bremerhaven – Durban – Maseru') || !str_contains($plain, 'inkl. 3 Zolltarifnummern')) {
    throw new RuntimeException('Seefracht-Klartextausgabe ist unvollständig.');
}
if (!str_contains($plain, 'Container-Verladung: durch die Ladestelle, innerhalb von 2 Stunden.')) {
    throw new RuntimeException('Seefracht-Verladehinweis verwendet nicht die abgestimmte Beschriftung.');
}

$form = SeaFreightRenderer::formHtml($data, '2026-07-31');
foreach (['data-sea-duplicate', 'data-sea-add', 'data-sea-preset="export"', 'Transportdetails', 'Separate Kosten', '2026-07-31', 'sea_show_incoterm_legend_pdf'] as $expected) {
    if (!str_contains($form, $expected)) {
        throw new RuntimeException('Schneller Seefracht-Editor fehlt: '.$expected);
    }
}
$withoutLegend = $data;
$withoutLegend['show_incoterm_legend_pdf'] = false;
if (str_contains(SeaFreightRenderer::pdfHtml($withoutLegend), 'Incoterms® 2020:')) {
    throw new RuntimeException('Deaktivierte Incoterm-Legende wird weiterhin im PDF ausgegeben.');
}
$cfrLegendData = $data;
$cfrLegendData['relations'][0]['origin_incoterm'] = 'CFR';
$cfrLegendPdf = SeaFreightRenderer::pdfHtml($cfrLegendData);
if (!str_contains($cfrLegendPdf, 'CFR – Kosten und Fracht') || str_contains($cfrLegendPdf, 'FCA – Frei Frachtführer')) {
    throw new RuntimeException('Incoterm-Legende enthält nicht ausschließlich die verwendeten Kürzel.');
}
if (OfferBlockEditorRegistry::label('sea_freight') !== 'Seefracht') {
    throw new RuntimeException('Seefracht-Editor fehlt im zentralen Editor-Katalog.');
}

$root = dirname(__DIR__);
$legacy = (string)file_get_contents($root.'/public/index.php');
if (str_contains($legacy, 'function offer_sea_freight_')) {
    throw new RuntimeException('Seefracht-Fachlogik darf nicht als globale Monolith-Funktion angelegt werden.');
}
$migration = (string)file_get_contents($root.'/_database/migrations/304_offer_sea_freight_block.sql');
if (!str_contains($migration, "'sea.freight'")
    || !str_contains($migration, "('sea_freight', 'Seefracht'")
    || !str_contains($migration, "WHERE c.code='sea_freight'")) {
    throw new RuntimeException('Seefracht-Bausteinmigration ist unvollständig.');
}
$categoryMigration = (string)file_get_contents($root.'/_database/migrations/305_offer_sea_freight_category.sql');
if (!str_contains($categoryMigration, "WHERE code='sea.freight'") || !str_contains($categoryMigration, "WHERE code='sea_freight'")) {
    throw new RuntimeException('Seefracht-Kategorie wird auf bestehenden Installationen nicht nachgezogen.');
}

echo "sea freight offer test passed\n";
