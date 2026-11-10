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
        ['type' => 'storage', 'title' => 'Vertrag <A>', 'unit' => 'per_month_per_sqm', 'price_value' => '0', 'quantity' => '40', 'storage_type' => 'Regallager', 'loading_unit' => 'Palette <A>', 'storage_location' => 'Halle & Hof', 'description' => "Trocken\nStapeln"],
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
$assert($xpath->query('//tbody/tr/td[1]/span')->length === 0, 'Supplementary module type must be omitted in every PDF row.');
$assert(!str_contains($pdf, 'Lagerkosten') && !str_contains($pdf, 'Auslagern') && !str_contains($pdf, 'Beauftragte Sonderleistungen'), 'PDF still displays supplementary catalog labels.');
$assert($xpath->query('//thead/tr/th')->length === 2, 'Warehouse PDF must have exactly two column headers.');
$assert($xpath->query('//thead/tr/td[@colspan="2"]/hr[@class="pdf-row-divider"]')->length === 1, 'PDF header needs a thin divider across both columns.');
foreach ($xpath->query('//thead/tr/th') as $header) {
    $assert(!str_contains($header->getAttribute('style'), 'background:') && !str_contains($header->getAttribute('style'), 'color:#fff'), 'PDF header must have no dark fill or white text.');
}
$prices = $xpath->query('//tbody/tr/td[2]');
$assert($prices->length === 3 && $prices->item(0)->firstChild->textContent === 'EUR 0' && $prices->item(1)->firstChild->textContent === 'EUR 12,50' && $prices->item(2)->firstChild->textContent === 'auf Anfrage', 'Rendered PDF prices changed.');
$assert($xpath->query('//tbody/tr/td[3]')->length === 0, 'Old detail/unit columns remain.');
$assert($xpath->query('//tbody/tr/td[2]/br/following-sibling::span[@class="pdf-text-small"]')->length === 3, 'Every price needs its smaller unit below.');
$assert($xpath->query('//tbody/tr/td[2]/span[@class="pdf-text-small"]')->item(0)->textContent === 'je Monat je m²', 'Unit no longer belongs to its price.');
$detail = $xpath->query('//tbody/tr/td[1]/div[contains(concat(" ",normalize-space(@class)," ")," pdf-text-small ")]');
$assert($detail->length === 1, 'Missing details or unnecessary empty detail placeholder.');
foreach (['Trocken', 'Stapeln', 'Lagerung:Regallager', 'Lademittel:Palette <A>', 'Lagerbereich:Halle & Hof', 'Basis:40'] as $text) {
    $assert(str_contains($detail->item(0)->textContent, $text), 'Details lost from service cell: '.$text);
}
$assert($xpath->query('//tbody/tr/td[@colspan="2"]/hr[@class="pdf-row-divider"]')->length === 2, 'Row dividers must span both columns.');
$emptyPdf = Renderer::pdfHtml(['warehouse_location' => 'Testlager', 'warehouse_modules' => [['type' => 'storage', 'is_active' => false]]]);
$assert(str_contains($emptyPdf, 'colspan="2"') && str_contains($emptyPdf, 'Keine Lagerlogistik-Module erfasst.'), 'Empty state must span both columns.');
$assert(Renderer::priceHtml(['type' => 'inbound', 'unit' => 'per_operation', 'price_value' => '']) === '', 'Empty price helper changed.');
$assert(str_contains(Renderer::priceHtml(['type' => 'inbound', 'unit' => 'per_operation', 'price_value' => '12,50']), 'je Vorgang'), 'Price helper lost unit label.');

$form = Renderer::formHtml($data);
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.$form, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$assert($xpath->query('//*[@data-warehouse-module]')->length === 4, 'Editor lost stored modules.');
$assert($xpath->query('//input[@name="warehouse_module_price_value[]"]')->item(0)->getAttribute('value') === '0', 'Zero price disappeared from editor.');
$assert($xpath->query('//input[@name="warehouse_form_present"]')->length === 1, 'Warehouse save marker missing.');
$assert($xpath->query('//*[@data-warehouse-module]//button[@data-duplicate-warehouse-module]/following-sibling::button[@data-remove-warehouse-module]')->length === 4, 'Every module needs Duplizieren left of Entfernen.');
$assert($xpath->query('//input[@name="warehouse_module_title[]"]')->item(0)->getAttribute('data-warehouse-title-auto') === '0', 'Custom title may be overwritten on type change.');
$assert($xpath->query('//details[@data-warehouse-module and not(@open)]/summary')->length === 4, 'Modules must start independently collapsed.');
$assert($xpath->query('//*[@data-warehouse-summary-title]')->item(0)->textContent === 'Vertrag <A>', 'Summary lost the escaped custom title.');
$assert($xpath->query('//*[@data-warehouse-summary-price]')->item(0)->textContent === 'EUR 0 je Monat je m²', 'Summary lost zero price or unit.');
$assert($xpath->query('//*[@data-warehouse-summary-price]')->item(2)->textContent === 'auf Anfrage', 'Empty price summary differs from existing price semantics.');
$assert($xpath->query('//details[@data-warehouse-module]//*[@name]')->length === 40, 'Collapsing modules must preserve all submitted fields.');
$assert($xpath->query('//summary/button[@data-accordion-sort-handle and @type="button" and @disabled and @aria-label]')->length === 4, 'Saved modules need safe accessible reorder handles.');
$sortAsset = '/assets/admin/accordion-sort.js?v='.substr(hash_file('sha256', __DIR__.'/../public/assets/admin/accordion-sort.js'), 0, 16);
$assert($xpath->query('//script[@src="'.$sortAsset.'"]')->length === 1, 'Shared sorting asset must be content-versioned.');

$scripts = $xpath->query('//script[@data-warehouse-definitions]');
$assert($scripts->length === 1 && $scripts->item(0)->getAttribute('src') === '/assets/admin/offer-warehouse.js?v='.substr(hash_file('sha256', __DIR__.'/../public/assets/admin/offer-warehouse.js'), 0, 16), 'Editor does not load its local asset.');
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
$assert($xpath->query('//script')->length === 2 && $xpath->query('//b')->length === 0, 'Catalog value escaped into executable/HTML markup.');
$decoded = json_decode($xpath->query('//script[@data-warehouse-definitions]')->item(0)->getAttribute('data-warehouse-definitions'), true, flags: JSON_THROW_ON_ERROR);
$assert($decoded['custom']['label'] === '</script><b>Label & "Test"</b>', 'Catalog attribute encoding changed data.');

echo "offer warehouse renderer test passed\n";
