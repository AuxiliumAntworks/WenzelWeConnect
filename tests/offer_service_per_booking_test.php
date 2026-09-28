<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferServiceCatalogService as Catalog;
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$assert(Options::priceModeAllowed('per_booking'), 'Booking parameter rejected.');
$assert(str_contains(Renderer::priceModeOptionsHtml('per_booking'), '<option value="per_booking" selected>je Buchung</option>'), 'Settings parameter missing or not selected.');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Zeitfenster-Buchung', price_mode='per_booking', price_value='12.50' WHERE id=3");
$assert(Catalog::byId(3)['price_mode'] === 'per_booking', 'Catalog discarded booking parameter.');
$block = ['id'=>10, 'offer_id'=>1, 'block_code'=>'surcharge.additional_services'];
$snapshot = Options::additionalServicesSnapshotForBlock($block);
$assert(count($snapshot) === 1 && $snapshot[0]['price_mode'] === 'per_booking', 'Takeover lost booking parameter.');
$saved = Options::optionsFromPost([
    'service_title'=>['Zeitfenster-Buchung'],
    'service_price_mode'=>['per_booking'],
    'service_price_value'=>['8,5'],
    'service_category_codes_text'=>['ltl'],
    'service_countries_text'=>['AT'],
]);
$data = json_decode(json_encode(['service_options_source'=>'offer_snapshot', 'service_options'=>$saved]), true);
$items = Options::outputItems($block, $data);
$assert($items[0]['price_mode'] === 'per_booking' && $items[0]['price_value'] === '8.50', 'Offer save/reload lost booking conditions.');
$form = Renderer::optionsFormHtml(Options::formData($items, 'service', $block, $data));
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.$form, LIBXML_NOERROR|LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$assert($xpath->query('//select[@name="service_price_mode[0]"]/option[@value="per_booking" and @selected]')->length === 1, 'Offer editor lost selected parameter.');
foreach ([Renderer::pdfHtml($block, $items), Renderer::plain($block, $items)] as $output) {
    $assert(str_contains($output, 'Zeitfenster-Buchung') && str_contains($output, '€ 8,50 je Buchung'), 'Booking price missing from offer output.');
}
$assert(Renderer::priceLabel(['price_mode'=>'per_booking','price_value'=>'0']) === '€ 0,00 je Buchung', 'Zero booking price changed.');
$assert(Renderer::priceLabel(['price_mode'=>'absolute','price_value'=>'8.5']) === '€ 8,50 je Lieferung', 'Existing delivery price changed.');
logisticsTestData(10, $data);
$extract = new ReflectionMethod(App\Services\CustomerPriceListService::class, 'offerItems');
$prices = $extract->invoke(null, $serviceOptionsPdo, 1, 'EUR');
$bookingPrices = array_values(array_filter($prices, static fn(array $row): bool => $row['title'] === 'Zeitfenster-Buchung'));
$assert(count($bookingPrices) === 1 && $bookingPrices[0]['unit_label'] === 'je Buchung' && $bookingPrices[0]['unit_price'] === 8.5, 'Customer price list discarded booking price or unit.');

echo "offer service per booking test passed\n";
