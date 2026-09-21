<?php
declare(strict_types=1);
// Offline discovery only: never load bootstrap, instantiate handlers or dispatch.
require dirname(__DIR__,2).'/app/Http/Router.php';
$rows=[];
foreach (['main','signature-contact'] as $routeSurface) {
    $router=require dirname(__DIR__,2).'/app/Http/routes.php';
    $property=new ReflectionProperty($router,'routes');
    foreach ($property->getValue($router) as $verb=>$paths) {
        foreach ($paths as $path=>$route) {
            $rows[]=['surface'=>$routeSurface,'method'=>$verb,'path'=>$path,'controller'=>$route['handler'][0],'handler'=>$route['handler'][1],'access'=>(array)$route['access']];
        }
    }
}
echo json_encode($rows,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
