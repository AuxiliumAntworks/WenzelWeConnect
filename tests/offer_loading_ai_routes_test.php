<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$router=require __DIR__.'/../app/Http/routes.php';$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$path='/system/offers/loading-import/extract';$route=$routes['POST'][$path]??[];
if(($route['handler'][0]??'')!==App\Http\Controller\OfferLoadingImportController::class || ($route['access']??'')!=='offers.edit' || isset($routes['GET'][$path]) || $route['tenantReady']!==false)throw new RuntimeException('Route access or tenant boundary changed (AI loading import stays closed for further tenants, decision C7)');
$_ENV['CONTACT_SIGNATURE_AI_ENABLED']='0';ob_start();require __DIR__.'/../app/Views/offers/spot/loading-import.php';$html=ob_get_clean();
if(!str_contains($html,'data-import-ai disabled') || !str_contains($html,'data-import-local'))throw new RuntimeException('Disabled state or local fallback missing');
echo "Loading AI route: POST, permission, existing tenant boundary and disabled UI passed.\n";
