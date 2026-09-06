<?php
declare(strict_types=1);
require __DIR__.'/support/offer_logistics_context_bootstrap.php';

use App\Services\OfferLogisticsContextService as Context;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
logisticsTestBlock(100, 'logistics.services', ['freight_type'=>'piece_goods'], 0, 1, 1);
logisticsTestBlock(110, 'route.destinations', ['destinations'=>['delivery'=>['country'=>'AT']]], 100, 1, 2);
logisticsTestBlock(120, 'freight.table', ['freight_type'=>'ltl'], 100, 1, 3);
logisticsTestBlock(130, 'surcharge.transit_time', ['selected_service_id'=>7], 100, 1, 4);
logisticsTestBlock(140, 'surcharge.additional_services', [], 100, 1, 5);
logisticsTestBlock(200, 'logistics.services', [], 0, 1, 6);
logisticsTestBlock(210, 'route.destinations', ['destinations'=>['delivery'=>['country'=>'DE']]], 200, 1, 7);
logisticsTestBlock(220, 'freight.ftl', ['freight_type'=>'ltl'], 200, 1, 8);
// Historical specialized codes require their real freight title for classification.
$serviceOptionsPdo->exec("UPDATE offer_block_instances SET title='Frachtkosten FTL' WHERE id=220");
logisticsTestBlock(230, 'surcharge.transit_time', ['selected_service_id'=>9], 200, 1, 9);
logisticsTestBlock(240, 'surcharge.additional_services', [], 200, 1, 10);
logisticsTestBlock(250, 'route.destinations', ['destinations'=>['delivery'=>['country'=>'CH']]], 200, 1, 0, 0);
logisticsTestBlock(300, 'route.destinations', ['destinations'=>['delivery'=>['country'=>'IT']]], 0, 2, 0);

$blocks = Context::blocksForOffer(1);
$assert(array_column($blocks, 'id') === [100,110,120,130,140,200,210,220,230,240], 'Context mixed offers, enabled states or document order.');
$assert(Context::blocksForOffer(0) === [] && Context::blocksForOffer(99) === [], 'Missing offer must have no context.');
$assert(Context::parentForChild($blocks, 140)['id'] === 100 && Context::parentForChild($blocks, 240)['id'] === 200, 'Explicit parent assignment changed.');
$assert(Context::parentForChild($blocks, 0) === null && Context::parentForChild($blocks, 999) === null, 'Unknown child acquired a parent.');
$assert(array_column(Context::groupSections($blocks, $blocks[0])['freight'], 'id') === [120], 'First group collected the second group matrix.');
$assert(Context::recipientCountryForLogisticsChild(1, 140) === 'AT' && Context::recipientCountryForLogisticsChild(1, 240) === 'DE', 'Recipient countries leaked across logistics groups.');
$assert(Context::freightTypeForChild(1, 140) === 'ltl' && Context::freightTypeForChild(1, 240) === 'ftl', 'Local matrix or specialized block type lost precedence.');
$assert(Context::selectedTransitServiceIdForLogisticsChild(1, 140) === 7 && Context::selectedTransitServiceIdForLogisticsChild(1, 240) === 9, 'Transit selections leaked across logistics groups.');
$assert(Context::recipientCountryForFreightBlock(1, 220) === 'DE', 'Historical positional freight-country lookup changed.');
$assert(Context::recipientCountryForOffer(1) === 'AT' && Context::recipientCountryForOffer(2) === 'IT', 'Offer-wide country fallback mixed offers or disabled destinations.');

// Legacy child lists are authoritative after an explicit structure_parent_id.
logisticsTestData(100, ['logistics_child_ids'=>[210,220,230,240]]);
logisticsTestData(200, ['logistics_child_ids'=>[110,120,130,140]]);
$assert(Context::parentForChild(Context::blocksForOffer(1), 240)['id'] === 200, 'Legacy list overrode explicit parent.');
$serviceOptionsPdo->exec('UPDATE offer_block_instances SET structure_parent_id=0 WHERE offer_id=1');
$blocks = Context::blocksForOffer(1);
$assert(Context::parentForChild($blocks, 240)['id'] === 100 && Context::parentForChild($blocks, 140)['id'] === 200, 'Legacy child list was discarded in favor of row position.');
$assert(Context::recipientCountryForLogisticsChild(1, 240) === 'DE' && Context::selectedTransitServiceIdForLogisticsChild(1, 240) === 9, 'Legacy group siblings lost country/transit context.');
$assert(Context::recipientCountryForFreightBlock(1, 120) === 'AT', 'Explicit legacy freight selection lost country context.');
logisticsTestData(100, []); logisticsTestData(200, []);
$assert(Context::parentForChild(Context::blocksForOffer(1), 240)['id'] === 200, 'Position fallback no longer uses the preceding group.');

// A single historic matrix is conclusive; conflicting matrices are not.
$serviceOptionsPdo->exec('DELETE FROM offer_block_instances');
logisticsTestBlock(10, 'surcharge.additional_services');
logisticsTestBlock(20, 'freight.table', ['freight_type'=>'ltl']);
$assert(Context::freightTypeForChild(1, 10) === 'ltl', 'Sole unparented matrix no longer supplies freight type.');
logisticsTestBlock(30, 'freight.ftl');
$serviceOptionsPdo->exec("UPDATE offer_block_instances SET title='Frachtkosten FTL' WHERE id=30");
$assert(Context::freightTypeForChild(1, 10) === 'general', 'Conflicting unparented matrices chose an arbitrary type.');
$assert(Context::freightTypeForChild(1, 30) === 'ftl', 'Specialized child no longer resolves its own type.');
logisticsTestBlock(40, 'route.destinations', ['destinations'=>['delivery'=>['country'=>'CH']]]);
logisticsTestBlock(50, 'surcharge.transit_time', ['selected_service_id'=>13]);
$assert(Context::recipientCountryForLogisticsChild(1, 10) === 'CH' && Context::selectedTransitServiceIdForLogisticsChild(1, 10) === 13, 'Unparented country/transit fallback changed.');
$assert(Context::recipientCountryForFreightBlock(1, 0) === 'CH', 'Missing freight ID no longer falls back to offer country.');
$assert(Context::freightTypeForChild(0, 10) === 'general' && Context::recipientCountryForLogisticsChild(0, 10) === '' && Context::selectedTransitServiceIdForLogisticsChild(0, 10) === 0, 'Invalid ID defaults changed.');

$serviceOptionsPdo->exec('DELETE FROM offer_block_instances');
logisticsTestBlock(100, 'logistics.services');
logisticsTestBlock(110, 'warehouse.logistics', [], 100);
logisticsTestBlock(120, 'surcharge.additional_services', [], 100);
$assert(Context::freightTypeForChild(1, 120) === 'warehouse', 'Warehouse group is not recognized.');
foreach (['stückgut'=>'piece_goods','piecegoods'=>'piece_goods','lt'=>'ltl','lager'=>'warehouse','unknown'=>'general'] as $input=>$expected) {
    $assert(Context::normalizeFreightType($input) === $expected, 'Freight alias changed: '.$input);
}
$assert(Context::freightTypeFromBlock(['title'=>'LTL / FTL']) === null, 'Ambiguous title selected one freight type.');
$assert(!isset(Context::freightTypeOptions(false)['general']) && Context::freightTypeLabel('stueckgut') === 'Stückgut', 'Freight choice labels changed.');
$sets = [['id'=>1,'country_code'=>'at'],['id'=>2,'country_code'=>'DE'],['id'=>3,'country_code'=>'']];
$assert(array_column(Context::filterFreightSetsByDestinationCountry($sets, ' AT '), 'id') === [1,3], 'Freight country matching or legacy AT default changed.');
$assert(Context::filterFreightSetsByDestinationCountry($sets, '') === $sets, 'Empty country unexpectedly filtered freight sets.');
echo "offer logistics context service test passed\n";
