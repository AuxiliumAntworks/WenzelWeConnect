<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$migration=file_get_contents($root.'/_database/migrations/306_customer_form_price_lists_and_load_items.sql');
$priceLists=file_get_contents($root.'/app/Services/CustomerPriceListService.php');
$requestService=file_get_contents($root.'/app/Services/PublicRequestService.php');
$repository=file_get_contents($root.'/app/Services/PublicRequestRepository.php');
$view=file_get_contents($root.'/app/Views/public-request.php');
$customerView=file_get_contents($root.'/app/Views/customers/form.php');
$routes=file_get_contents($root.'/app/Http/routes.php');
foreach([$migration,$priceLists,$requestService,$repository,$view,$customerView,$routes] as $source){if(!is_string($source)){throw new RuntimeException('price list/load item source unavailable');}}

foreach(['customer_price_lists','customer_price_list_items','delivery_input_mode','public_lead_request_services','public_lead_request_load_items','weight_per_colli_kg'] as $needle){if(!str_contains($migration,$needle)){throw new RuntimeException('migration element missing: '.$needle);}}
foreach(['generateFromOffer','status="active"','status="archived"','selectedSnapshots','offer_freight_tariff_lines','service_options'] as $needle){if(!str_contains($priceLists,$needle)){throw new RuntimeException('versioned price list behavior missing: '.$needle);}}
foreach(['PublicRequestLoadItemService::normalize','selected_services','selected_service_total','delivery_input_mode'] as $needle){if(!str_contains($requestService,$needle)){throw new RuntimeException('public request integration missing: '.$needle);}}
foreach(['storeLoadItems','storeSelectedServices','public_lead_request_load_items','public_lead_request_services'] as $needle){if(!str_contains($repository,$needle)){throw new RuntimeException('request snapshot persistence missing: '.$needle);}}
foreach(['price_list_item_ids[]','Weitere Ladungspositionen','load_items[','Gewicht je Colli','WENZEL_DELIVERY_INPUT_MODE'] as $needle){if(!str_contains($view,$needle)){throw new RuntimeException('public form UI missing: '.$needle);}}
foreach(['Kundenspezifische Preislisten','Neue Version erzeugen','Aktivieren','Empfänger-Erfassung'] as $needle){if(!str_contains($customerView,$needle)){throw new RuntimeException('customer settings UI missing: '.$needle);}}
foreach(['/system/customers/price-lists/generate','/system/customers/price-lists/activate','/system/customers/price-lists/configure-access'] as $needle){if(!str_contains($routes,$needle)){throw new RuntimeException('declarative price list route missing: '.$needle);}}

require_once $root.'/app/Services/PublicRequestLoadItemService.php';
$result=App\Services\PublicRequestLoadItemService::normalize([
    'load_items'=>[
        ['quantity'=>'1','package_type'=>'euro_pallet','weight_per_colli_kg'=>'450,5','length_cm'=>'120','width_cm'=>'80','height_cm'=>'160','stackable'=>'no'],
        ['quantity'=>'2','package_type'=>'crate','weight_per_colli_kg'=>'25','length_cm'=>'60','width_cm'=>'40','height_cm'=>'50','stackable'=>'yes'],
        ['quantity'=>'1','package_type'=>'bundle','weight_per_colli_kg'=>'90','length_cm'=>'200','width_cm'=>'30','height_cm'=>'30','stackable'=>'no'],
        ['quantity'=>'1','package_type'=>'custom','custom_label'=>'Maschinenteil','weight_per_colli_kg'=>'720','length_cm'=>'180','width_cm'=>'140','height_cm'=>'110','stackable'=>'no'],
    ],
],['euro_pallet','crate','bundle','custom'],true,null);
if($result['errors']!==[]){throw new RuntimeException('valid mixed load items rejected: '.json_encode($result['errors']));}
$data=[];
App\Services\PublicRequestLoadItemService::applyLegacyTotals($data,$result['items']);
if($data['package_count']!==5 || $data['package_type']!=='mixed' || abs((float)$data['weight_kg']-1310.5)>0.001){throw new RuntimeException('load item totals incorrect: '.json_encode($data));}

$invalid=App\Services\PublicRequestLoadItemService::normalize(['load_items'=>[['quantity'=>1,'package_type'=>'custom','weight_per_colli_kg'=>10,'stackable'=>'no']]],['custom'],true,null);
if(count($invalid['errors'])<2){throw new RuntimeException('special format must require label and dimensions');}

echo "customer form price list/load items test passed\n";
