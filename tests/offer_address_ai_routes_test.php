<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$router=require __DIR__.'/../app/Http/routes.php';$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$path='/system/offers/address-ai/extract';$route=$routes['POST'][$path]??[];
if(($route['handler'][0]??'')!==App\Http\Controller\OfferAddressAiController::class||($route['access']??'')!=='offers.edit'||isset($routes['GET'][$path])||$route['tenantReady']!==true)throw new RuntimeException('Route authorization (Paket C-II-b1: open behind the service tenant check)');
$_ENV['CONTACT_SIGNATURE_AI_ENABLED']='0';$html=(new App\Views\ViewRenderer())->render('offers/spot/address-ai');
if(!str_contains($html,'data-address-ai-extract disabled')||!str_contains($html,'data-editorjs="on"')||!str_contains($html,'data-editor-variables='))throw new RuntimeException('Disabled/editor state');
echo "Address AI route: POST-only, explicit permission, tenant boundary, disabled state and standard editor passed.\n";
