<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Views\OfferDestinationRenderer as Renderer;

require __DIR__.'/support/country_catalog_bootstrap.php';
$countryOptions = App\Services\CountryCatalogService::options($countryTestPdo);
function branding_asset_path(string $key): ?string { return $GLOBALS['destinationTestAssets'][$key] ?? null; }

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$data = ['destinations'=>[
    'pickup'=>['label'=>'Werk <Nord>', 'name'=>'Firma & Partner', 'street'=>'A-Straße 1', 'zip'=>'01234', 'city'=>'Graz', 'country'=>'AT'],
    'delivery'=>['label'=>'Ziel', 'name'=>'Empfänger', 'street'=>'B-Straße 2', 'zip'=>'10115', 'city'=>'Berlin', 'country'=>'DE'],
]];
$pdf = Renderer::pdfHtml($data);
$assert(str_contains($pdf, 'destination-route-output') && str_contains($pdf, 'Werk &lt;Nord&gt;') && str_contains($pdf, 'Firma &amp; Partner'), 'Destination PDF layout or escaping changed.');
$assert(str_contains($pdf, '01234 Graz, Österreich') && str_contains($pdf, '10115 Berlin, Deutschland') && !str_contains($pdf, 'Österreich (AT)'), 'PDF dropped postal code or duplicated country code.');
$assert(str_contains($pdf, 'Abholung / ausgehend') && str_contains($pdf, 'Lieferung / eintreffend') && str_contains($pdf, '&#8594;'), 'Direction labels or route arrow missing.');
$expected = "Abholung\nBezeichnung: Werk <Nord>\nName/Firma: Firma & Partner\nAdresse: A-Straße 1, 01234 Graz, Österreich\n\nLieferung\nBezeichnung: Ziel\nName/Firma: Empfänger\nAdresse: B-Straße 2, 10115 Berlin, Deutschland";
$assert(Renderer::plain($data) === $expected, 'Plain-text content, direction or spacing changed.');
$assert(Renderer::countryLabel(' ch ') === 'Schweiz' && Renderer::countryLabel('ZZ') === 'ZZ' && Renderer::countryLabel('') === '', 'Country fallback labels changed.');
$assert(Renderer::addressLine([]) === '' && Renderer::yesNo(false) === 'Nein' && Renderer::yesNo(true) === 'Ja', 'Empty address or yes/no labels changed.');
$assert(count(Renderer::rowsForOutput([])) === 2 && str_contains(Renderer::pdfHtml([]), 'Lieferadresse'), 'Empty legacy data lost its default addresses.');

$form = Renderer::editorHtml($data, 42, $countryOptions);
$dom = new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">'.$form, LIBXML_NOERROR|LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$assert($xpath->query('//*[@data-offer-customer-id="42"]')->length === 2, 'Address search lost customer scope.');
$assert($xpath->query('//input[@name="pickup_zip"]')->item(0)->getAttribute('value') === '01234', 'Editor lost leading postal zero.');
$assert($xpath->query('//input[@name="pickup_name"]')->item(0)->getAttribute('value') === 'Firma & Partner', 'Saved form value was not escaped correctly.');
$assert($xpath->query('//select[@name="delivery_country"]/option[@selected]')->item(0)->getAttribute('value') === 'DE', 'Editor lost selected country.');
$assert($xpath->query('//*[contains(@class,"js-destination-address-search")]')->length === 2, 'One of the separate address pickers is missing.');
$assert($xpath->query('//input[@type="hidden" and contains(@class,"js-destination-address-value") and not(@name)]')->length === 2, 'Picker IDs must stay transient; saved addresses remain editable snapshots.');
$assert($xpath->query('//label[@for="pickup-address-search"]')->length === 1 && $xpath->query('//input[@id="pickup-address-search"]')->length === 1, 'Address search needs an accessible label.');
$default = Renderer::formHtml('default_delivery', $data['destinations']['delivery'], 'Standard <Ziel>', 0, $countryOptions);
$assert(str_contains($default, 'name="default_delivery_city"') && str_contains($default, 'Standard &lt;Ziel&gt;') && str_contains($default, 'data-offer-customer-id="0"'), 'Default-block form prefix/escaping changed.');
$assert(Renderer::iconAssetKey('pickup') === 'pdf_destination_pickup_icon_asset' && Renderer::iconFallbackGlyph('delivery') === '↘', 'Configured destination icon keys changed.');
$assert(str_contains(Renderer::pdfIconHtml('delivery', 100), 'font-size:28pt') && str_contains(Renderer::pdfIconHtml('pickup', 1), 'font-size:8pt'), 'Icon fallback or size bounds changed.');

$root = dirname(__DIR__);
$blockView = file_get_contents($root.'/app/Views/offers/block-edit.php');
$assert(substr_count($blockView, '/assets/admin/offer-destination.js?v=2') === 1 && !str_contains($blockView, 'function initCard(card)'), 'Address picker was not externalized.');
$assert(str_contains($blockView, 'OfferDestinationRenderer::editorHtml($blockData, (int)$offerCustomerIdForBlock, $countryOptions)'), 'Editor does not use the customer ID already loaded by the controller.');
echo "offer destination renderer test passed\n";
