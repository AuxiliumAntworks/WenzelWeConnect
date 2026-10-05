<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach([['GET','trash','index'],['POST','delete','delete'],['POST','restore','restore']] as [$verb,$path,$action]){
 $route=$routes[$verb]['/system/tenders/'.$path]??[];
 if(($route['handler']??null)!==[App\Http\Controller\TenantTenderDeleteController::class,$action]||($route['access']??null)!==App\Http\Router::LOGIN||empty($route['tenantReady']))throw new RuntimeException('Unsafe trash route: '.$path);
}
foreach(['delete','restore'] as $path)if(isset($routes['GET']['/system/tenders/'.$path]))throw new RuntimeException('GET mutation registered');
echo "Tender trash routes: explicit authenticated controller, tenant boundary and POST-only mutations passed.\n";
