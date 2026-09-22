<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=file_get_contents($root.'/app/Http/routes.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');
if(!is_string($routes)||!is_string($controller)||!is_string($legacy)){throw new RuntimeException('offer route sources unavailable');}
$expected=[
    '/system/offers/blocks-finish-all'=>['post','blocksFinishAll','offers.edit'],
    '/system/offers/contact-asset'=>['get','contactAsset','offers.view'],
    '/system/offers/cooperation-delete'=>['post','cooperationDelete','offers.edit'],
    '/system/offers/cooperation-pdf'=>['get','cooperationPdf','offers.view'],
    '/system/offers/customer-contact/create'=>['post','customerContactCreate','offers.edit'],
    '/system/offers/customer-internal-note'=>['get','customerInternalNote','customers.view'],
    '/system/offers/price-requests/unlock'=>['post','priceRequestUnlock','offers.edit'],
];
foreach($expected as $path=>[$verb,$method,$permission]){
    $declaration="\$router->{$verb}('{$path}', [OfferController::class, '{$method}'], '{$permission}');";
    if(!str_contains($routes,$declaration)){throw new RuntimeException("route missing: {$path}");}
    if(!str_contains($controller,"public function {$method}(): void")){throw new RuntimeException("controller method missing: {$method}");}
}
foreach(['/system/offers/blocks-finish-all','/system/offers/contact-asset','/system/offers/cooperation-delete','/system/offers/cooperation-pdf','/system/offers/customer-contact/create','/system/offers/customer-internal-note','/system/offers/price-requests/unlock'] as $path){
    if(str_contains($legacy,"if (\$path === '{$path}'")){throw new RuntimeException("legacy route remains: {$path}");}
}
echo "remaining direct offer routes test passed\n";
