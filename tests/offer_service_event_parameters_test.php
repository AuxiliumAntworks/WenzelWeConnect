<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferServiceCatalogService as Catalog;
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
foreach (['per_aviso'=>'je Aviso','per_time_slot_booking'=>'je Zeitfensterbuchung'] as $mode=>$unit) {
    $title = $mode === 'per_aviso' ? 'Telefonisches Aviso' : 'Zeitfensterbuchung';
    $assert(Options::priceModeAllowed($mode), 'Event parameter rejected.');
    $assert(str_contains(Renderer::priceModeOptionsHtml($mode), '<option value="'.$mode.'" selected>'.$unit.'</option>'), 'Settings parameter missing or not selected.');
    $serviceOptionsPdo->exec("UPDATE offer_service_options SET title='$title', price_mode='$mode', price_value='12.50' WHERE id=3");
    $assert(Catalog::byId(3)['price_mode'] === $mode, 'Catalog discarded event parameter.');
    $block = ['id'=>10, 'offer_id'=>1, 'block_code'=>'surcharge.additional_services'];
    $snapshot = Options::additionalServicesSnapshotForBlock($block);
    $assert(count($snapshot) === 1 && $snapshot[0]['price_mode'] === $mode, 'Takeover lost event parameter.');
    $saved = Options::optionsFromPost([
        'service_title'=>[$title],
        'service_price_mode'=>[$mode],
        'service_price_value'=>['8,5'],
        'service_category_codes_text'=>['ltl'],
        'service_countries_text'=>['AT'],
    ]);
    $data = json_decode(json_encode(['service_options_source'=>'offer_snapshot', 'service_options'=>$saved]), true);
    $items = Options::outputItems($block, $data);
    $assert($items[0]['price_mode'] === $mode && $items[0]['price_value'] === '8.50', 'Offer save/reload lost event conditions.');
    $form = Renderer::optionsFormHtml(Options::formData($items, 'service', $block, $data));
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">'.$form, LIBXML_NOERROR|LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $assert($xpath->query('//select[@name="service_price_mode[0]"]/option[@value="'.$mode.'" and @selected]')->length === 1, 'Offer editor lost selected parameter.');
    foreach ([Renderer::pdfHtml($block, $items), Renderer::plain($block, $items)] as $output) {
        $assert(str_contains($output, $title) && str_contains($output, '€ 8,50 '.$unit), 'Event price missing from offer output.');
    }
    $assert(Renderer::priceLabel(['price_mode'=>$mode,'price_value'=>'0']) === '€ 0,00 '.$unit, 'Zero event price changed.');
    $assert(Renderer::priceLabel(['price_mode'=>'absolute','price_value'=>'8.5']) === '€ 8,50 je Lieferung', 'Existing delivery price changed.');
    logisticsTestData(10, $data);
    $extract = new ReflectionMethod(App\Services\CustomerPriceListService::class, 'offerItems');
    $prices = $extract->invoke(null, $serviceOptionsPdo, 1, 'EUR');
    $eventPrices = array_values(array_filter($prices, static fn(array $row): bool => $row['title'] === $title));
    $assert(count($eventPrices) === 1 && $eventPrices[0]['unit_label'] === $unit && $eventPrices[0]['unit_price'] === 8.5, 'Customer price list discarded event price or unit.');
}
echo "offer service event parameters test passed\n";
