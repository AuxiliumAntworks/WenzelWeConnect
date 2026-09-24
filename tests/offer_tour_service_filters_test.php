<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferLogisticsContextService as Context;
use App\Services\OfferServiceOptionsService as Options;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
// Reproduce a tour-only offer with the historical Stückgut parent default and no destination block.
$serviceOptionsPdo->exec("DELETE FROM offer_block_instances WHERE id=101");
$serviceOptionsPdo->exec("UPDATE offer_block_instances SET block_code='freight.spot',title='Frachtkosten LTL/FTL' WHERE id=102");
logisticsTestData(100, ['freight_type'=>'piece_goods']);
$tour = ['title'=>'Tour Österreich','rate'=>'62.00','unit'=>'hour','loading'=>[['kind'=>'area','country'=>'DE','area'=>'Ladebereich']], 'unloading'=>[['kind'=>'area','country'=>'AT','area'=>'Entladebereich']]];
logisticsTestData(102, ['spot_tours'=>[$tour]]);
$assert(Context::freightTypeForChild(1, 11) === 'ftl', 'Tour-only freight fell back to Stückgut or empty default LTL row.');
$assert(Context::recipientCountryForLogisticsChild(1, 11) === 'AT', 'Tour unloading country was not used.');
$serviceOptionsPdo->exec("INSERT INTO offer_service_options (id,title,service_type,category_code,category_codes_json,countries_json,is_active,price_mode,price_value,description) VALUES (7,'FTL Laufzeit AT','transit_time','ftl','[\"ftl\"]','[\"AT\"]',1,'absolute','0',''),(8,'FTL Laufzeit DE','transit_time','ftl','[\"ftl\"]','[\"DE\"]',1,'absolute','0','')");
$block = ['id'=>11,'offer_id'=>1,'block_code'=>'surcharge.transit_time'];
$model = Options::formData([], 'service', $block, ['selected_service_id'=>1]);
$assert(array_column($model['services'], 'id') === [7], 'Tour service list omitted FTL AT or included another country/type.');
$assert($model['serviceFilters'] === ['country'=>'AT','freight_type'=>'ftl','service_type'=>'transit_time'], 'Visible filters differ from effective tour context.');
$assert(array_column(Options::outputItems($block, ['selected_service_id'=>7]), 'id') === [7], 'PDF/output does not use the same tour filter.');
$additional = ['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$assert(array_column(Options::additionalServicesSnapshotForBlock($additional), 'title') === ['FTL Extra'], 'Additional-service takeover differs from tour filters.');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Im Zuge der Tour',service_type='transit_time' WHERE id=4");
$changedTypeModel = Options::formData([], 'service', $block, ['selected_service_id'=>4]);
$assert(in_array(4, array_column($changedTypeModel['services'], 'id'), true) && $changedTypeModel['selectedId'] === 4, 'Service changed from additional to transit remains missing despite AT/FTL context.');

// Another logistics group must never supply this tour's country or freight type.
logisticsTestBlock(200, 'logistics.services', ['freight_type'=>'ltl']);
logisticsTestBlock(201, 'route.destinations', ['destinations'=>['delivery'=>['country'=>'CH']]], 200);
logisticsTestBlock(202, 'surcharge.transit_time', [], 200);
$assert(Context::recipientCountryForLogisticsChild(1, 11) === 'AT' && Context::recipientCountryForLogisticsChild(1, 202) === 'CH', 'Tour country leaked across groups.');
$assert(Context::freightTypeForChild(1, 202) === 'ltl', 'Tour type leaked across groups.');

// Mixed real rows must not be arbitrarily assigned the tour's FTL category.
logisticsTestData(102, ['spot_tours'=>[$tour], 'spot_rows'=>[['spot_type'=>'ltl','recipient_country'=>'DE','description'=>'LTL freight']]]);
$assert(Context::freightTypeForChild(1, 11) === 'general', 'Mixed LTL/tour context arbitrarily selected FTL.');
$assert(Context::recipientCountryForLogisticsChild(1, 11) === '', 'Mixed countries arbitrarily selected the first destination.');
logisticsTestData(102, ['spot_rows'=>[['spot_type'=>'ftl','recipient_country'=>'AT','description'=>'FTL freight']]]);
$assert(Context::freightTypeForChild(1, 11) === 'ftl' && Context::recipientCountryForLogisticsChild(1, 11) === 'AT', 'FTL relation without tours lost its context.');
echo "offer tour service filters test passed\n";
