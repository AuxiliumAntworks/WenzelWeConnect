<?php
declare(strict_types=1);

require __DIR__.'/support/offer_warehouse_bootstrap.php';

use App\Services\OfferWarehouseCatalogService as Catalog;
use App\Views\OfferWarehouseRenderer as Renderer;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
Catalog::saveSettings(['locations' => 'Graz | orders@example.test | Lagerteam']);
$data = [
    'warehouse_location' => 'Graz', 'warehouse_order_email' => 'saved@example.test',
    'warehouse_available_from' => '2026-10-01', 'warehouse_notes' => 'Hinweis <Kunde>',
    'warehouse_modules' => [
        ['type' => 'storage', 'title' => 'Vertrag <A>', 'unit' => 'per_month_per_sqm', 'price_value' => '0', 'quantity' => '40', 'storage_type' => 'Regallager', 'description' => "Trocken\nStapeln"],
        ['type' => 'outbound', 'title' => 'Auslieferung', 'unit' => 'per_operation', 'price_value' => '12,50'],
        ['type' => 'special_services', 'title' => 'Zusatz', 'price_value' => ''],
        ['type' => 'inbound', 'title' => 'Inaktiver Vertrag', 'price_value' => '999', 'is_active' => false],
    ],
];
$pdf = Renderer::pdfHtml($data);
$assert(str_contains($pdf, 'saved@example.test') && !str_contains($pdf, 'orders@example.test'), 'PDF overwrote the saved booking mailbox.');
$assert(str_contains($pdf, 'Vertrag &lt;A&gt;') && str_contains($pdf, 'Hinweis &lt;Kunde&gt;'), 'PDF failed to escape customer content.');
$assert(!str_contains($pdf, 'Inaktiver Vertrag') && !str_contains($pdf, '999'), 'Inactive modules appeared in PDF.');
$assert(str_contains($pdf, '01.10.2026') && str_contains($pdf, 'je Monat je m²'), 'Date or unit presentation changed.');
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.$pdf, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$prices = $xpath->query('//tbody/tr/td[4]');
$assert($prices->length === 3 && $prices->item(0)->textContent === 'EUR 0' && $prices->item(1)->textContent === 'EUR 12,50' && $prices->item(2)->textContent === 'auf Anfrage', 'Rendered PDF price cells changed.');
$assert(Renderer::priceHtml(['type' => 'inbound', 'unit' => 'per_operation', 'price_value' => '']) === '', 'Empty price helper changed.');
$assert(str_contains(Renderer::priceHtml(['type' => 'inbound', 'unit' => 'per_operation', 'price_value' => '12,50']), 'je Vorgang'), 'Price helper lost unit label.');

$form = Renderer::formHtml($data);
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.$form, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$assert($xpath->query('//*[@data-warehouse-module]')->length === 4, 'Editor lost stored modules.');
$assert($xpath->query('//input[@name="warehouse_module_price_value[]"]')->item(0)->getAttribute('value') === '0', 'Zero price disappeared from editor.');
$assert($xpath->query('//input[@name="warehouse_form_present"]')->length === 1, 'Warehouse save marker missing.');
$assert($xpath->query('//input[@name="warehouse_module_title[]"]')->item(0)->getAttribute('data-warehouse-title-auto') === '0', 'Custom title may be overwritten on type change.');
$scripts = $xpath->query('//script');
$assert($scripts->length === 1 && $scripts->item(0)->getAttribute('src') === '/assets/admin/offer-warehouse.js?v=1', 'Editor does not load its local asset.');
$assert(trim($scripts->item(0)->textContent) === '', 'Executable editor code remains inline.');
$definitions = json_decode($scripts->item(0)->getAttribute('data-warehouse-definitions'), true, flags: JSON_THROW_ON_ERROR);
$assert($definitions['storage']['units']['per_month_per_sqm'] === 'je Monat je m²', 'Browser received an incomplete catalog.');

// Catalog text must remain data even when it contains an HTML/script delimiter.
$GLOBALS['warehouseTestSettings']['warehouse_logistics_module_types_text'] = 'custom | </script><b>Label & "Test"</b> | Hinweis';
$GLOBALS['warehouseTestSettings']['warehouse_logistics_unit_options_text'] = 'custom | box | je Kiste';
$hostileForm = Renderer::formHtml([]);
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.$hostileForm, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$assert($xpath->query('//script')->length === 1 && $xpath->query('//b')->length === 0, 'Catalog value escaped into executable/HTML markup.');
$decoded = json_decode($xpath->query('//script')->item(0)->getAttribute('data-warehouse-definitions'), true, flags: JSON_THROW_ON_ERROR);
$assert($decoded['custom']['label'] === '</script><b>Label & "Test"</b>', 'Catalog attribute encoding changed data.');

echo "offer warehouse renderer test passed\n";
