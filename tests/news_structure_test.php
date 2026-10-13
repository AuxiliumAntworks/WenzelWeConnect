<?php
declare(strict_types=1);
$root=dirname(__DIR__);
function newsAssert(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$routes=file_get_contents($root.'/app/Http/routes.php');
foreach(['index'=>'/system/news','manage'=>'/system/news/manage','edit'=>'/system/news/edit','show'=>'/system/news/show','image'=>'/system/news/image','save'=>'/system/news/save','upload'=>'/system/news/image-upload'] as $method=>$path){
 $verb=in_array($method,['save','upload'],true)?'post':'get';
 newsAssert(str_contains($routes,"\$router->$verb('$path', [\\App\\Http\\Controller\\NewsController::class, '$method'], Router::LOGIN);"),'Explicit authenticated route '.$path);
}
foreach(['form','manage','show','index','unavailable'] as $view)newsAssert(str_contains(file_get_contents($root.'/app/Views/news/'.$view.'.php'),'page_back_action('),'Header return '.$view);
newsAssert(!str_contains(file_get_contents($root.'/public/index.php'),'/system/news/image-upload'),'No frontcontroller business logic');
newsAssert(str_contains(file_get_contents($root.'/app/Views/news/form.php'),"hash_file('sha256'"),'Content-versioned assets');
echo "PASS: News routes, shared header return, asset hashes, no frontcontroller growth\n";
