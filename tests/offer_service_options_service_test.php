<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferServiceCatalogService as Catalog;
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$block = ['id'=>10, 'offer_id'=>1, 'block_code'=>'surcharge.additional_services'];
$assert(count(Catalog::centralServices()) === 5 && Catalog::byId(6)['title'] === 'Archiviert', 'Active catalog or legacy lookup changed.');
$assert(Catalog::categoryCodesFromDb('ltl,ftl,ltl,unknown') === ['ltl','ftl'], 'Category validation/deduplication changed.');
$assert(Catalog::countriesFromDb('["at","DE","AT"]') === ['AT','DE'], 'Country normalization changed.');
$assert(Catalog::typeFromRow(['transit_time'=>'24h', 'price_value'=>'0']) === 'transit_time', 'Legacy transit inference changed.');
$assert(array_column(Options::outputItems($block, []), 'id') === [3], 'Central additional services bypass country/type/freight filters.');
$snapshot = Options::additionalServicesSnapshotForBlock($block);
$assert(count($snapshot) === 1 && $snapshot[0]['price_value'] === '8.50', 'Snapshot creation lost original price.');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Neuer Katalogtitel', price_value='999' WHERE id=3");
foreach ([['service_options_source'=>'offer_snapshot'], ['service_options_source'=>'offer_specific'], ['additional_services_offer_specific'=>1], ['service_options_offer_specific'=>1]] as $flag) {
    $data = $flag + ['service_options'=>$snapshot];
    $readsBefore = $serviceOptionsPdo->catalogReads;
    $items = Options::outputItems($block, $data);
    $assert($items[0]['title'] === 'Ladehilfe' && $items[0]['price_value'] === '8.50', 'Catalog update replaced saved offer conditions.');
    $assert($serviceOptionsPdo->catalogReads === $readsBefore, 'Offer snapshot unnecessarily loaded the live service catalog.');
    $assert(Options::formData($snapshot, 'service', $block, $data)['view'] === 'edit-form', 'Snapshot editor reverted to central catalog.');
}
$assert(Options::outputItems($block, ['service_options_source'=>'offer_snapshot', 'service_options'=>[]]) === [], 'Empty snapshot fell back to central prices.');
$assert(Options::outputItems($block, [])[0]['price_value'] === '999', 'Non-snapshot offers lost central catalog behavior.');
logisticsTestData(101, ['destinations'=>['delivery'=>['country'=>'DE']]]);
$assert(Options::outputItems($block, ['service_options_source'=>'offer_snapshot','service_options'=>$snapshot]) === [], 'Snapshot bypassed recipient country filter.');
logisticsTestData(101, ['destinations'=>['delivery'=>['country'=>'AT']]]);
logisticsTestData(102, ['freight_type'=>'ftl']);
$assert(Options::outputItems($block, ['service_options_source'=>'offer_snapshot','service_options'=>$snapshot]) === [], 'Snapshot bypassed freight type filter.');
logisticsTestData(102, ['freight_type'=>'ltl']);
$transit = ['id'=>11, 'offer_id'=>1, 'block_code'=>'surcharge.transit_time'];
foreach ([2, 4, 999] as $invalidSelection) {
    $items = Options::outputItems($transit, ['selected_service_id'=>$invalidSelection]);
    $assert(count($items) === 1 && $items[0]['id'] === 1 && $items[0]['included'] && $items[0]['price_value'] === '', 'Invalid transit selection bypassed filters or acquired a surcharge.');
    $assert(Options::formData([], 'service', $transit, ['selected_service_id'=>$invalidSelection])['selectedId'] === 1, 'Editor did not correct invalid transit selection.');
}
$serviceOptionsPdo->exec("INSERT INTO offer_block_instances (offer_id,is_enabled,block_code,document_sort_order,sort_order,id,data_json) VALUES (1,1,'surcharge.transit_time',1,1,20,'{\"selected_service_id\":1}')");
$assert(Catalog::selectedTransitServiceIdForOffer(1) === 1 && Catalog::selectedTransitServiceIdForOffer(0) === 0, 'Stored transit selection lookup changed.');

$_POST = ['service_title'=>['Must not be read']];
$ambient = $_POST;
$post = [
    'custom_title'=>['Ladehilfe', 'Auf Anfrage', 'Nullpreis'],
    'custom_price_mode'=>['percent_freight', 'on_request', 'absolute'],
    'custom_price_value'=>['8,5', '999', '0'],
    'custom_minimum_value'=>['25,0', '999', ''],
    'custom_countries_text'=>['at, DE, AT', '', 'AT'],
    'custom_category_codes_text'=>['ltl,ftl', 'ltl', 'ltl'],
    'custom_scale_rows'=>["Standard | 24h | € 8,50 | bis 2 Paletten\nExpress | 12h | € 20", '', ''],
];
$posted = Options::optionsFromPost($post, 'custom');
$assert($_POST === $ambient && count($posted) === 3, 'Form parsing used or mutated request globals.');
$assert($posted[0]['price_value'] === '8.50' && $posted[0]['minimum_value'] === '25.00', 'Percentage/minimum normalization changed.');
$assert($posted[0]['countries'] === ['AT','DE'] && $posted[0]['category_codes'] === ['ltl','ftl'], 'Posted filters were lost.');
$assert($posted[1]['price_value'] === '' && $posted[1]['minimum_value'] === '' && $posted[2]['price_value'] === '0.00', 'On-request and zero-price semantics changed.');
$assert(count($posted[0]['scale_rows']) === 2 && $posted[0]['scale_rows'][0]['note'] === 'bis 2 Paletten', 'Scale rows were lost on save.');
$assert(Options::normalizeOptions(json_decode(json_encode(['service_options'=>$posted]), true)) === $posted, 'Offer JSON round-trip changed conditions.');
$assert(Options::optionsFromPost([]) === [] && Options::normalizeItem(null) === Options::emptyItem(), 'Empty/malformed input changed.');
$assert(Options::scaleRowsNormalize('{"blocks":[],"version":"2.31.6"}') === [], 'Editor version was mistaken for scale data.');
$assert(Options::scaleRowsNormalize(['blocks'=>[], 'version'=>'2.31.6']) === [], 'Editor document was mistaken for scale rows.');
$assert(Options::scaleRowsFromText(Options::scaleRowsToText($posted[0]['scale_rows'])) === $posted[0]['scale_rows'], 'Scale text round-trip changed rows.');
$assert(Renderer::priceLabel($posted[0]) === '8,50 % der Frachtkostentabelle, mind. € 25,00', 'Freight percentage/minimum display changed.');
foreach (['percent'=>'8,50 % je Lieferung', 'absolute'=>'€ 8,50 je Lieferung', 'man_15'=>'€ 8,50 pro Mann und angefangenen 15 Minuten', 'man_30'=>'€ 8,50 pro Mann und angefangenen 30 Minuten', 'man_hour'=>'€ 8,50 pro Mann und angefangener Stunde', 'on_request'=>'auf Anfrage möglich'] as $mode=>$label) {
    $assert(Renderer::priceLabel(['price_mode'=>$mode,'price_value'=>'8.5']) === $label, 'Price mode label changed: '.$mode);
}
echo "offer service options service test passed\n";
