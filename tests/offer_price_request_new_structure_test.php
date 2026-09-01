<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$service=file_get_contents($root.'/app/Services/OfferPriceRequestService.php');$spotService=file_get_contents($root.'/app/Services/SpotPriceRequestService.php');$renderer=file_get_contents($root.'/app/Services/SpotPriceRequestRenderer.php');$schema=file_get_contents($root.'/app/Services/SpotPriceRequestSchemaService.php');
foreach([$controller,$legacy,$service,$spotService,$renderer,$schema] as $source){if(!is_string($source)){throw new RuntimeException('offer price request structure source unavailable');}}
$dispatchers=['wenzel_offer_price_request_customer_master_address_dispatch','wenzel_spot_price_request_create_page_dispatch','wenzel_offer_price_request_create_save_dispatch','wenzel_offer_price_request_edit_dispatch','wenzel_offer_price_request_update_dispatch','wenzel_offer_price_request_delete_dispatch','wenzel_offer_price_request_reject_dispatch','wenzel_offer_price_request_show_dispatch','wenzel_offer_price_request_respond_dispatch','wenzel_offer_price_request_search_for_spot_dispatch','wenzel_offer_price_request_apply_to_spot_block_dispatch'];foreach($dispatchers as $dispatcher){if(str_contains($legacy,'function '.$dispatcher)){throw new RuntimeException('legacy price request dispatcher remains: '.$dispatcher);}}
$calls=['customerMasterAddress()','createPage()','create()','edit()','update()','delete()','reject()','show()','respond()','searchForSpot()','applyToSpotBlock()'];foreach($calls as $call){if(!str_contains($controller,'->'.$call)){throw new RuntimeException('price request controller call missing: '.$call);}}
if(!str_contains($service,'final class OfferPriceRequestService')||substr_count($service,'csrf_check();')<6||!str_contains($service,'current_user_is_superadmin()')||!str_contains($service,'\App\Services\SpotPriceRequestService::applyToBlock(')){throw new RuntimeException('price request service safeguards incomplete');}
if(str_contains($legacy,'function wenzel_spot_')){throw new RuntimeException('global spot price request functions remain in the monolith');}
foreach([
    [$spotService,'final class SpotPriceRequestService'],
    [$renderer,'final class SpotPriceRequestRenderer'],
    [$schema,'final class SpotPriceRequestSchemaService'],
] as [$source,$needle]){if(!str_contains($source,$needle)){throw new RuntimeException('extracted spot component missing: '.$needle);}}
if(preg_match('/\\\\?wenzel_spot_[a-z0-9_]+\s*\(/i',$controller.$service.$spotService.$renderer.$schema)){throw new RuntimeException('extracted spot components still call global spot functions');}
echo "offer price request new structure test passed\n";
