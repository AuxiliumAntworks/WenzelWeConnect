<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router,'routes'))->getValue($router);
foreach (['GET'=>'index','POST'=>'compare'] as $method=>$action) {
    $r=$routes[$method]['/system/tools/excel-compare']??null;
    if (!$r || $r['access']!==App\Http\Router::LOGIN || $r['handler']!==[App\Http\Controller\ExcelComparisonController::class,$action]) { throw new RuntimeException('Explicit login route missing'); }
}
// Render actual common desktop/mobile navigation with the established synthetic user fixtures.
foreach (['', 'restricted=1', 'no_settings=1'] as $query) {
    $lines=[];$code=0;
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/submenu_navigation_page.php').' '.escapeshellarg($query),$lines,$code);
    if ($code!==0) throw new RuntimeException('Navigation fixture failed');
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.implode("\n",$lines));$xp=new DOMXPath($dom);
    $items=$xp->query('//a[@href="/system/tools/excel-compare"]');
    if ($items->length!==4) throw new RuntimeException('Desktop/mobile tool links including new-tab links expected');
}
echo "Excel routes and common desktop/mobile navigation passed.\n";
