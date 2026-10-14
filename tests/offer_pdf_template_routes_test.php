<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$path='/system/settings/blocks/pdf-layout';
$r=$routes['POST'][$path]??null;
if(!$r||$r['access']!=='offers.blocks'||$r['handler']!==[App\Http\Controller\OfferPdfTemplateSettingsController::class,'save'])throw new RuntimeException('Protected block settings route missing');
if(isset($routes['GET'][$path]))throw new RuntimeException('GET may not mutate layout');
$routeSurface='signature-contact';
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
if(isset($routes['POST'][$path]))throw new RuntimeException('Admin route registered on signature surface');
echo "PASS: explicit block permission, POST only, no admin route on signature surface.\n";
