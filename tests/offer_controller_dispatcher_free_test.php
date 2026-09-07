<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$cooperation=file_get_contents($root.'/app/Services/OfferCooperationPageService.php');$portal=file_get_contents($root.'/app/Services/OfferPublicPortalService.php');
foreach([$controller,$legacy,$cooperation,$portal] as $source){if(!is_string($source)){throw new RuntimeException('offer dispatcher-free structure source unavailable');}}
if(str_contains($controller,'_dispatch(')){throw new RuntimeException('OfferController must no longer invoke legacy dispatchers');}
foreach(['wenzel_offer_cooperation_create_page_dispatch','wenzel_offer_public_portal_dispatch'] as $dispatcher){if(str_contains($legacy,'function '.$dispatcher)){throw new RuntimeException('legacy offer dispatcher remains: '.$dispatcher);}}
foreach(['/admin/offers/block-templates','/admin/settings/block-templates'] as $path){
    if(str_contains($legacy,"if (\$path === '{$path}'")){throw new RuntimeException('active legacy block-template route remains: '.$path);}
}
foreach(['Legacy reference; both paths are handled by OfferBlockTemplateController','w-template-child-row','SELECT t.*, (SELECT COUNT(*) FROM offer_block_template_items'] as $needle){
    if(str_contains($legacy,$needle)){throw new RuntimeException('legacy block-template implementation remains: '.$needle);}
}
if(!str_contains($controller,'OfferCooperationPageService::draft(')||!str_contains($controller,'new OfferPublicPortalService()')||!str_contains($controller,'if ($isPost) { csrf_check(); }')||!str_contains($portal,'offer_customer_actions')||!str_contains($portal,"OfferPdfArchiveService::snapshot(\$pdo, (int)\$offer['id'], 'accepted', \\current_user_id())")){throw new RuntimeException('cooperation or public portal service integration incomplete');}
echo "offer controller dispatcher-free test passed\n";
