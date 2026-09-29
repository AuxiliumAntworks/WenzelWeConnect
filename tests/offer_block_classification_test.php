<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferBlockEditorRegistry as Registry;

$assert = static function(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
foreach (['freight.tariff_matrix','freight.table','freight.costs','freight_costs','freight_matrix','tariff_matrix','frachtkosten','frachtmatrix','fracht matrix','transportkosten','freight custom tariff','fracht tarif'] as $legacy) {
    foreach (['block_code','code','block_type','group_code','library_group_code','library_name','title'] as $field) {
        $block = [$field=>'  '.strtoupper($legacy).'  '];
        $assert(Registry::isFreightMatrix($block), 'Historical matrix lost: '.$field.' / '.$legacy);
    }
}
foreach ([[], ['block_code'=>'freight.ftl'], ['library_code'=>'freight.table'], ['resolved_group_code'=>'freight_costs'], ['title'=>'Transport'], ['block_code'=>'', 'code'=>'freight.table']] as $block) {
    $assert(!Registry::isFreightMatrix($block), 'Matrix fallback was broadened: '.json_encode($block));
}
foreach (['freight.spot','freight_costs.spot','custom.freight.spot'] as $code) {
    $block = ['block_code'=>$code,'title'=>'Frachtkosten-Tabelle'];
    $assert(Registry::isFreightSpot($block) && !Registry::isFreightMatrix($block), 'Spot incorrectly became a matrix: '.$code);
}
$configuredLtlFtl = ['block_code'=>'freight.tl','title'=>'Frachtkosten LTL/FTL','config_json'=>'{"editor":"freight_spot"}'];
$assert(Registry::kind($configuredLtlFtl) === 'freight_spot' && !Registry::isFreightMatrix($configuredLtlFtl), 'Configured LTL/FTL editor incorrectly requires a tariff matrix.');
foreach ([['library_code'=>'route.destinations'], ['config_json'=>'{"editor":"destinationen"}']] as $block) {
    $block['title'] = 'Frachtkosten';
    $assert(Registry::isDestination($block) && !Registry::isFreightMatrix($block), 'Destination exclusion changed.');
}
$overlap = ['block_code'=>'freight.table','group_code'=>'custom_freight_spot'];
$assert(Registry::isFreightSpot($overlap) && Registry::isFreightMatrix($overlap), 'Historical group hint must not change canonical matrix exclusion.');
$assert(Registry::isFreightSpot(['config_json'=>['editor'=>'spot']]), 'Configured spot alias lost.');

foreach (['services_additioal','services_additional'] as $group) {
    foreach (['group_code','resolved_group_code'] as $field) {
        $block = ['block_code'=>'surcharge.transit_time',$field=>' '.strtoupper($group).' '];
        $assert(Registry::isAdditionalServices($block) && !Registry::isTransitTime($block), 'Additional services must exclude transit, including old group typo.');
    }
}
foreach (['surcharge.additional_services','additional_services','custom.zusatzleistung','custom.additional_services'] as $code) {
    foreach (['block_code','library_code','code'] as $field) {
        $assert(Registry::isAdditionalServices([$field=>$code]), 'Additional-services code fallback lost: '.$field);
    }
}
foreach (['surcharge.transit_time','transit_time','custom.laufzeit'] as $code) {
    foreach (['block_code','library_code','code'] as $field) {
        $assert(Registry::isTransitTime([$field=>$code]), 'Transit code fallback lost: '.$field);
    }
}
$assert(!Registry::isTransitTime(['group_code'=>'timetable']), 'Transit still requires the service-options editor.');
$assert(Registry::isTransitTime(['config_json'=>['editor'=>'services'],'group_code'=>'timetable']), 'Configured timetable lost.');
$assert(Registry::isTransitTime(['config_json'=>['editor'=>'services'],'title'=>'Laufzeiten Österreich']), 'Transit title fallback lost.');
$assert(!Registry::isTransitTime(['block_code'=>'transit_time','title'=>'Zusatzleistungen']), 'Additional title must exclude transit.');
$assert(Registry::isAdditionalServices(['config_json'=>['editor'=>'free_text'],'title'=>'Zusatzleistungen']), 'Additional services must keep its independent title fallback.');
$assert(!Registry::isAdditionalServices(['group_code'=>'costs_additional']), 'Additional costs became additional services.');
$assert(!Registry::isAdditionalServices(['group_code'=>'','resolved_group_code'=>'services_additional']), 'An empty primary group unexpectedly fell back.');
$assert(!Registry::isTransitTime(['block_code'=>'','library_code'=>'transit_time']), 'An empty primary code unexpectedly fell back.');

foreach (['logistics.services','logistics.bundle','logistik.leistungen'] as $code) {
    $assert(Registry::isLogisticsGroup(['code'=>$code,'config_json'=>'{"editor":"free_text"}']), 'Canonical logistics group lost precedence.');
}
$assert(Registry::isLogisticsGroup(['config_json'=>['editor'=>'ueberbaustein_logistik']]), 'Historical logistics editor alias lost.');
$assert(!Registry::isLogisticsGroup(['code'=>'wenzel.contact_group']), 'Contact group became logistics.');
$assert(Registry::codeValue(['block_code'=>'  TRANSIT_TIME ','code'=>'other']) === 'transit_time', 'Instance code precedence changed.');
$assert(Registry::codeValue(['block_code'=>null,'code'=>' ADDITIONAL_SERVICES ']) === 'additional_services', 'Null instance code no longer falls back.');
$assert(Registry::codeValue(['block_code'=>'','code'=>'transit_time']) === '', 'Empty instance code no longer wins.');
$assert(Registry::codeValue(['library_code'=>'transit_time']) === '', 'Service-options code extraction must not gain a library-code fallback.');
echo "offer block classification test passed\n";
