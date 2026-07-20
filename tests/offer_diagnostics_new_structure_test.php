<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$service=file_get_contents($root.'/app/Services/OfferDiagnosticService.php');
foreach([$controller,$legacy,$service] as $source){if(!is_string($source)){throw new RuntimeException('offer diagnostic structure source unavailable');}}
foreach(['wenzel_offer_freight_pdf_check_dispatch','wenzel_offer_load_block_check_dispatch'] as $dispatcher){if(str_contains($legacy,'function '.$dispatcher)){throw new RuntimeException('legacy diagnostic dispatcher remains: '.$dispatcher);}}
foreach(['freightPdfCheck()','loadBlockCheck()'] as $call){if(!str_contains($controller,'->'.$call)){throw new RuntimeException('diagnostic controller call missing: '.$call);}}
if(!str_contains($service,'csrf_check();')||!str_contains($service,'offer.block.enabled_from_freight_pdf_check')||!is_file($root.'/app/Views/offers/freight-pdf-check.php')||!is_file($root.'/app/Views/offers/load-block-check.php')){throw new RuntimeException('diagnostic service/view integration incomplete');}
echo "offer diagnostics new structure test passed\n";
