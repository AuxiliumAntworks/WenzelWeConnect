<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$service=file_get_contents($root.'/app/Services/OfferLookupService.php');
foreach([$controller,$legacy,$service] as $source){if(!is_string($source)){throw new RuntimeException('offer lookup structure source unavailable');}}
foreach(['customer','contact','address'] as $type){if(str_contains($legacy,'function wenzel_offer_'.$type.'_search_dispatch')){throw new RuntimeException('legacy offer lookup dispatcher remains: '.$type);}}
foreach(['customers()','contacts()','addresses()'] as $call){if(!str_contains($controller,'->'.$call)){throw new RuntimeException('offer lookup controller call missing: '.$call);}}
if(substr_count($service,"Content-Type: application/json")!==3||substr_count($service,"Auth::requirePermission('offers.edit')")!==3||!str_contains($service,'LIMIT 20')){throw new RuntimeException('offer lookup response or permission behavior incomplete');}
echo "offer lookup new structure test passed\n";
