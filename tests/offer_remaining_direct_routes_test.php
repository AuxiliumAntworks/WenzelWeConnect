<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=file_get_contents($root.'/app/Http/routes.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');
if(!is_string($routes)||!is_string($controller)||!is_string($legacy)){throw new RuntimeException('offer route sources unavailable');}
$expected=[
    '/admin/offers/blocks-finish-all'=>['post','blocksFinishAll','offers.edit'],
    '/admin/offers/contact-asset'=>['get','contactAsset','offers.view'],
    '/admin/offers/cooperation-delete'=>['post','cooperationDelete','offers.edit'],
    '/admin/offers/cooperation-pdf'=>['get','cooperationPdf','offers.view'],
    '/admin/offers/customer-contact/create'=>['post','customerContactCreate','offers.edit'],
    '/admin/offers/customer-internal-note'=>['get','customerInternalNote','customers.view'],
    '/admin/offers/price-requests/unlock'=>['post','priceRequestUnlock','offers.edit'],
];
foreach($expected as $path=>[$verb,$method,$permission]){
    $declaration="\$router->{$verb}('{$path}', [OfferController::class, '{$method}'], '{$permission}');";
    if(!str_contains($routes,$declaration)){throw new RuntimeException("route missing: {$path}");}
    if(!str_contains($controller,"public function {$method}(): void")){throw new RuntimeException("controller method missing: {$method}");}
}
foreach(['/admin/offers/blocks-finish-all','/admin/offers/contact-asset','/admin/offers/cooperation-delete','/admin/offers/cooperation-pdf','/admin/offers/customer-contact/create','/admin/offers/customer-internal-note','/admin/offers/price-requests/unlock'] as $path){
    if(str_contains($legacy,"if (\$path === '{$path}'")){throw new RuntimeException("legacy route remains: {$path}");}
}
echo "remaining direct offer routes test passed\n";
