<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$cooperation=file_get_contents($root.'/app/Services/OfferCooperationPageService.php');$portal=file_get_contents($root.'/app/Services/OfferPublicPortalService.php');
foreach([$controller,$legacy,$cooperation,$portal] as $source){if(!is_string($source)){throw new RuntimeException('offer dispatcher-free structure source unavailable');}}
if(str_contains($controller,'_dispatch(')){throw new RuntimeException('OfferController must no longer invoke legacy dispatchers');}
foreach(['wenzel_offer_cooperation_create_page_dispatch','wenzel_offer_public_portal_dispatch'] as $dispatcher){if(str_contains($legacy,'function '.$dispatcher)){throw new RuntimeException('legacy offer dispatcher remains: '.$dispatcher);}}
if(!str_contains($controller,'new OfferCooperationPageService()')||!str_contains($controller,'new OfferPublicPortalService()')||!str_contains($cooperation,'csrf_check();')||!str_contains($portal,'offer_customer_actions')||!str_contains($portal,"wenzel_offer_archive_pdf_snapshot(\$pdo, (int)\$offer['id'], 'accepted')")){throw new RuntimeException('cooperation or public portal service integration incomplete');}
echo "offer controller dispatcher-free test passed\n";
