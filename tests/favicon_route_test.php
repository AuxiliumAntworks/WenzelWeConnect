<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$source=file_get_contents($root.'/app/Http/routes.php');
$service=file_get_contents($root.'/app/Services/BrandAssetService.php');
$legacy=file_get_contents($root.'/public/index.php');

if (!is_string($source)||!is_string($service)||!str_contains($source,"get('/favicon.ico', [BrandAssetController::class, 'favicon'], Router::PUBLIC)")||!str_contains($service,"asset('site_favicon')")) {
    throw new RuntimeException('Die Standardroute /favicon.ico ist nicht an das konfigurierte Favicon angebunden.');
}
if(is_string($legacy)&&str_contains($legacy,"in_array(\$path, ['/asset/favicon', '/favicon.ico'], true)")){throw new RuntimeException('Favicon-Route liegt noch im Frontcontroller.');}

echo "favicon route test passed\n";
