<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\')){$p=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($p))require_once $p;}});
$router=new App\Http\Router();require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach([
 ['POST','/system/customers/tender-originals/upload',['customers.view','customers.edit']],
 ['POST','/system/customers/tender-originals/years',['customers.view','customers.edit']],
 ['GET','/system/customers/tender-originals/download','customers.view'],
 ['POST','/system/tenders/customer-originals',['tenders.view','tenders.edit','customers.view']],
] as [$method,$path,$access]) {
 $route=$routes[$method][$path]??[];
 if(($route['tenantReady']??false)!==true||($route['access']??null)!==$access)throw new RuntimeException('Missing scoped access/boundary: '.$path);
 if(!class_exists($route['handler'][0])||!method_exists($route['handler'][0],$route['handler'][1]))throw new RuntimeException('Missing handler: '.$path);
}
echo "PASS: actual route catalog, tenant-ready boundary, explicit access, existing handlers\n";
