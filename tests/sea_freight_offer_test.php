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
        'notes' => 'Tanzania nur bis CFR DAR ES SALAM (Eingangshafen Tansania)',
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
if (($relation['price_basis'] ?? '') !== 'container') {
    throw new RuntimeException('Bestehende Seefracht-Relationen verwenden nicht standardmäßig den Preis je Container.');
}
if (($relation['load_equipment_code'] ?? '') !== 'SEA_20_DC' || ($relation['load_equipment_label'] ?? '') !== '20 ft DC') {
    throw new RuntimeException('Bestehende 20-ft-DC-Relationen werden nicht auf das zentrale Lademittel abgebildet.');
}

$pdf = SeaFreightRenderer::pdfHtml($data);
foreach (['FCA 8600 Bruck/Mur', 'DAP Maseru, Lesotho', 'data-sea-origin="1"', 'data-sea-destination="1"', 'data-sea-relation-divider="1"', 'border-top:1px solid #dfe5ec', 'Preis je Container', 'EUR 4.950,00', '20 ft DC', 'MAERSK LINE', 'ca. 40 Tage', 'Bill of Lading', '3 ‰', '30.06.2026 (Verschiffungsdatum)', 'Incoterms® 2020:', 'FCA – Frei Frachtführer', 'DAP – Geliefert benannter Ort', 'font-size:6.5pt', 'data-sea-transport-details="1"', 'data-sea-separate-costs="1"', 'font-size:10.00pt', '<strong>Anzahl Lademittel:</strong>', '<strong>Lademittel:</strong>', '<strong>Container-Verladung:</strong>', 'durch die Ladestelle, innerhalb von 2 Stunden.', '<strong>Routing:</strong>', '<strong>Laufzeit:</strong>', '<strong>Carrier:</strong>', '<strong>Hinweis:</strong>', 'Tanzania nur bis CFR DAR ES SALAM (Eingangshafen Tansania)', '<strong>Bill of Lading:</strong>', '<strong>Ausfuhranmeldung:</strong>', '<strong>Transportversicherung', 'text-align:right'] as $expected) {
    if (!str_contains($pdf, $expected)) {
        throw new RuntimeException('Seefracht-PDF-Ausgabe fehlt: '.$expected);
    }
}
if (str_contains($pdf, 'Pauschal je Container')) {
    throw new RuntimeException('Die veraltete Preisüberschrift wird weiterhin im Seefracht-PDF ausgegeben.');
}
if (str_contains($pdf, 'FCA 8600 Bruck/Mur – DAP Maseru, Lesotho')) {
    throw new RuntimeException('Abgang und Ziel der Seefracht stehen weiterhin in derselben PDF-Zeile.');
}
if (str_contains($pdf, 'Separat:') || str_contains($pdf, 'Seperat:')) {
    throw new RuntimeException('Die entfernte Zwischenüberschrift für separate Kosten wird weiterhin ausgegeben.');
}

$plain = SeaFreightRenderer::plain($data);
if (!str_contains($plain, 'Bruck/Mur – Bremerhaven – Durban – Maseru') || !str_contains($plain, 'inkl. 3 Zolltarifnummern') || !str_contains($plain, 'Hinweis: Tanzania nur bis CFR DAR ES SALAM (Eingangshafen Tansania)')) {
    throw new RuntimeException('Seefracht-Klartextausgabe ist unvollständig.');
}
if (!str_contains($plain, 'Container-Verladung: durch die Ladestelle, innerhalb von 2 Stunden.')) {
    throw new RuntimeException('Seefracht-Verladehinweis verwendet nicht die abgestimmte Beschriftung.');
}

$form = SeaFreightRenderer::formHtml($data, '2026-07-31');
foreach (['data-sea-duplicate', 'data-sea-add', 'data-sea-preset="export"', 'Transportdetails', 'Separate Kosten', '2026-07-31', 'sea_show_incoterm_legend_pdf', 'name="sea_relations[0][price_basis]"', 'Preis je Container', 'Preis je Lieferung'] as $expected) {
    if (!str_contains($form, $expected)) {
        throw new RuntimeException('Schneller Seefracht-Editor fehlt: '.$expected);
    }
}
$equipmentData = $data;
$equipmentData['load_equipment_options'] = [
    ['code'=>'SEA_20_DC', 'name'=>'20 ft Dry Container', 'label'=>'20 ft DC', 'category_codes'=>['sea_freight']],
    ['code'=>'SEA_40_HC', 'name'=>'40 ft High Cube', 'label'=>'40 ft HC', 'category_codes'=>['sea_freight']],
];
$equipmentData['relations'][0]['load_equipment_code'] = 'SEA_40_HC';
$equipmentData['relations'][0]['load_equipment_label'] = '40 ft HC';
$equipmentData = SeaFreightOfferService::effectiveData($equipmentData);
$equipmentForm = SeaFreightRenderer::formHtml($equipmentData);
foreach (['name="sea_relations[0][load_equipment_code]"', 'data-sea-load-equipment', 'value="SEA_40_HC"', '40 ft HC'] as $expected) {
    if (!str_contains($equipmentForm, $expected)) { throw new RuntimeException('Zentrales Seefracht-Lademittel fehlt im Editor: '.$expected); }
}
if (!str_contains(SeaFreightRenderer::pdfHtml($equipmentData), '1 × 40 ft HC') || !str_contains(SeaFreightRenderer::plain($equipmentData), '1 × 40 ft HC')) {
    throw new RuntimeException('Das gewählte zentrale Lademittel wird nicht in PDF und Klartext übernommen.');
}
$previousPost = $_POST;
$_POST = ['sea_relations'=>[array_replace($equipmentData['relations'][0], ['load_equipment_code'=>'SEA_40_HC', 'load_equipment_label'=>'Manipulierter Wert'])]];
$savedEquipmentData = SeaFreightOfferService::dataFromPost($equipmentData);
$_POST = $previousPost;
if (($savedEquipmentData['relations'][0]['load_equipment_code'] ?? '') !== 'SEA_40_HC' || ($savedEquipmentData['relations'][0]['load_equipment_label'] ?? '') !== '40 ft HC') {
    throw new RuntimeException('Das gewählte zentrale Lademittel wird beim Speichern nicht gegen den Katalog aufgelöst.');
}
$deliveryData = $data;
$deliveryData['relations'][0]['price_basis'] = 'delivery';
$deliveryData = SeaFreightOfferService::effectiveData($deliveryData);
if (($deliveryData['relations'][0]['price_basis'] ?? '') !== 'delivery') {
    throw new RuntimeException('Die Preisart „Preis je Lieferung“ wird nicht gespeichert.');
}
$deliveryPdf = SeaFreightRenderer::pdfHtml($deliveryData);
if (!str_contains($deliveryPdf, 'Preis je Lieferung') || str_contains($deliveryPdf, 'Preis je Container')) {
    throw new RuntimeException('Die gewählte Preisart wird im Seefracht-PDF nicht korrekt ausgegeben.');
}
if (!str_contains(SeaFreightRenderer::plain($deliveryData), 'EUR 4.950,00 je Lieferung')) {
    throw new RuntimeException('Die gewählte Preisart wird in der Seefracht-Klartextausgabe nicht korrekt ausgegeben.');
}
$invalidPriceBasis = $data;
$invalidPriceBasis['relations'][0]['price_basis'] = 'invalid';
if ((SeaFreightOfferService::effectiveData($invalidPriceBasis)['relations'][0]['price_basis'] ?? '') !== 'container') {
    throw new RuntimeException('Eine ungültige Seefracht-Preisart wird nicht sicher normalisiert.');
}
$customerAddressForm = SeaFreightRenderer::formHtml($data, '2026-07-31', null, [
    ['label'=>'Hauptadresse', 'zip'=>'8600', 'city'=>'Bruck/Mur'],
    ['label'=>'Niederlassung Graz', 'zip'=>'8055', 'city'=>'Graz'],
]);
foreach (['data-sea-copy-customer-place="origin"', 'data-sea-copy-customer-place="destination"', 'data-sea-customer-place-select="origin"', 'data-sea-customer-place-select="destination"', 'Hauptadresse · 8600 Bruck/Mur', 'Niederlassung Graz · 8055 Graz', 'PLZ/Ort übernehmen'] as $expected) {
    if (!str_contains($customerAddressForm, $expected)) {
        throw new RuntimeException('Kundenadressübernahme im Seefracht-Editor fehlt: '.$expected);
    }
}
$singleCustomerAddressForm = SeaFreightRenderer::formHtml($data, '', null, [
    ['label'=>'Hauptadresse', 'zip'=>'8600', 'city'=>'Bruck/Mur'],
]);
if (!str_contains($singleCustomerAddressForm, 'data-sea-place="8600 Bruck/Mur"') || str_contains($singleCustomerAddressForm, '<select class="uk-select uk-form-small" data-sea-customer-place-select=')) {
    throw new RuntimeException('Eine einzelne Kundenadresse wird nicht als direkte Übernahme angeboten.');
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
