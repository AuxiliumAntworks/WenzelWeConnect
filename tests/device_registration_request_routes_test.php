<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
$start=$routes['GET']['/system/login/device-request']??[];
if (($start['access']??null)!==App\Http\Router::PUBLIC || ($start['handler']??null)!==[App\Http\Controller\DeviceRegistrationRequestController::class,'start'])throw new RuntimeException('Login start must use the public, network-checked controller');
if (isset($routes['POST']['/system/login/device-request']))throw new RuntimeException('Login start must not accept request submissions');
foreach(['GET','POST'] as $method){
 foreach(['/system/device-requests/new'=>'create','/system/users/device-requests'=>'index'] as $path=>$action){
  $route=$routes[$method][$path]??[];
  if(($route['access']??null)!==App\Http\Router::LOGIN || ($route['handler']??null)!==[App\Http\Controller\DeviceRegistrationRequestController::class,$action])throw new RuntimeException('Incorrect protected device route: '.$method.' '.$path);
 }
}
echo "device registration request declarative routes passed\n";
